<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\Calibration;
use App\Models\CapacityLog;
use App\Models\Compliance;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\PmLog;
use App\Models\PmPlan;
use App\Models\Spare;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use App\Services\EfficiencyService;
use App\Services\RequestTrackingService;
use Carbon\Carbon;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Charts, in three short pages (overview, efficiency, maintenance), each compared with the period before.
 */
class DashboardController extends Controller
{
    public const VIEWS = ['overview' => 'Overview', 'efficiency' => 'Machine efficiency', 'maintenance' => 'Maintenance'];

    public const PERIODS = ['30d' => 'Last 30 days', '3m' => 'Last 3 months', '6m' => 'Last 6 months', '12m' => 'Last 12 months'];

    protected EfficiencyService $efficiency;
    protected ?int $limit;
    protected ?int $departmentId;
    protected ?Collection $assetIds = null;

    public function __invoke(Request $request, EfficiencyService $efficiency)
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'department_id' => 'nullable|integer']);

        $this->efficiency   = $efficiency->remember();
        $this->limit        = $request->user()->departmentLimit(); // department heads: own department only
        $this->departmentId = $this->limit ?? ($request->integer('department_id') ?: null);

        // ---------------- Period, and the one of the same length before it
        $period = $request->input('from') || $request->input('to') ? 'custom' : (isset(self::PERIODS[$request->period]) ? $request->period : '3m');
        $to   = Carbon::parse($period === 'custom' && $request->input('to') ? $request->input('to') : today());
        $from = match ($period) {
            '30d'    => today()->subDays(29),
            '3m'     => today()->subMonthsNoOverflow(3)->addDay(),
            '6m'     => today()->subMonthsNoOverflow(6)->addDay(),
            '12m'    => today()->subMonthsNoOverflow(12)->addDay(),
            'custom' => Carbon::parse($request->input('from') ?: $to->copy()->subMonthsNoOverflow(3)),
        };
        $days = $from->diffInDays($to) + 1;
        $f = $this->filter($from, $to);
        $before = $this->filter($from->copy()->subDays($days), $from->copy()->subDay());
        $group = $days <= 31 ? 'day' : ($days <= 130 ? 'week' : 'month');

        $view = isset(self::VIEWS[$request->view]) ? $request->view : 'overview';
        $data = match ($view) {
            'overview'    => $this->overview($f, $before, $group),
            'efficiency'  => $this->machines($f, $before),
            'maintenance' => $this->maintenance($f, $before, $group),
        };

        app(PageTools::class)->tables('analytics', 'Charts and figures', function () use ($f) {
            $figures = ['hours' => 'Hours run', 'efficiency' => 'Efficiency %', 'lost' => 'Hours lost', 'availability' => 'Availability %'];
            $breaks = $this->breakdowns($f)->get(['id', 'asset_id'])->countBy('asset_id');
            $cost = $this->closedOrders($f)->get(['id', 'asset_id', 'actual_cost', 'downtime_hours'])->groupBy('asset_id');
            return [
                ['title' => 'Departments', 'columns' => ['name' => 'Department'] + $figures, 'rows' => $this->efficiency->byDepartment($f)->values()->map(fn ($r) => ['name' => is_object($r['department'] ?? null) ? $r['department']->name : ($r['name'] ?? '')] + $r)->all()],
                ['title' => 'Machines', 'columns' => ['name' => 'Machine', 'code' => 'Code', 'd' => 'Department'] + $figures + ['breaks' => 'Breakdowns', 'cost' => 'Repair cost'], 'rows' => $this->efficiency->byMachine($f)->values()->map(fn ($r) => ['name' => $r['asset']->name, 'code' => $r['asset']->asset_code, 'd' => $r['asset']->department?->name, 'breaks' => $breaks[$r['asset']->id] ?? 0, 'cost' => round($cost->get($r['asset']->id)?->sum('actual_cost') ?? 0, 2)] + $r)->all()],
                ['title' => 'Processes', 'columns' => ['name' => 'Process'] + $figures, 'rows' => $this->efficiency->byProcess($f)->values()->map(fn ($r) => ['name' => is_object($r['process'] ?? null) ? $r['process']->name : ($r['name'] ?? '')] + $r)->all()],
            ];
        }, ['from' => $f['from'], 'to' => $f['to']]);

        return view('dashboard.' . $view, $data + [
            'view' => $view, 'period' => $period, 'from' => $f['from'], 'to' => $f['to'], 'group' => $group,
            'departmentId' => $this->departmentId, 'locked' => $this->limit !== null, 'target' => $this->target(),
            // Only departments that have machines; an ERP can have dozens of others
            'departments' => Department::whereIn('id', Asset::whereNotNull('department_id')->distinct()->pluck('department_id'))->orWhere('id', $this->departmentId)->orderBy('name')->get(),
        ]);
    }

    /** The same figures for the start page: the last three months. */
    public function forHome(Request $request, EfficiencyService $efficiency): array
    {
        $this->efficiency   = $efficiency->remember();
        $this->limit        = $request->user()->departmentLimit();
        $this->departmentId = $this->limit;
        $from = today()->subMonthsNoOverflow(3)->addDay();
        $days = $from->diffInDays(today()) + 1;
        $f = $this->filter($from, today());
        $before = $this->filter($from->copy()->subDays($days), $from->copy()->subDay());
        $data = $this->overview($f, $before, 'week');

        $months = $this->buckets($wide = $this->filter(today()->startOfMonth()->subMonthsNoOverflow(5), today()), 'month');
        $status = Asset::whereIn('id', $this->assetIds())->where('status', '!=', 'decommissioned')->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $repair = (int) ($status['breakdown'] ?? 0) + (int) ($status['under_maintenance'] ?? 0);
        $running = $data['running']->pluck('asset_id')->unique()->count();
        return $data + [
            'from' => $f['from'], 'to' => $f['to'], 'departmentId' => $this->departmentId, 'target' => $this->target(),
            'months' => array_values($months),
            'monthBreakdowns' => $this->perBucket($this->breakdowns($wide)->get(['id', 'request_date']), 'request_date', $months, 'month'),
            'monthServices'   => $this->perBucket($this->pmLogs($wide), 'completed_date', $months, 'month'),
            'machines' => ['running' => $running, 'ready' => max(0, $status->sum() - $repair - $running), 'repair' => $repair, 'total' => (int) $status->sum()],
        ];
    }

    // ------------------------------------------------------------------ Overview

    protected function overview(array $f, array $before, string $group): array
    {
        $now = $this->figures($f);
        $old = $this->earlier($before, $this->figures($before));
        $buckets = $this->buckets($f, $group);
        $logs = $this->efficiency->logs($f);
        $measure = $this->measureKey($logs);
        $byBucket = $logs->groupBy(fn ($l) => $this->efficiency->period($l->day(), $group))->map(fn ($g) => $this->efficiency->measure($g));

        // Same position in the period before, for the dashed line
        $oldBuckets = array_keys($this->buckets($before, $group));
        $oldByBucket = $this->efficiency->logs($before)->groupBy(fn ($l) => $this->efficiency->period($l->day(), $group))->map(fn ($g) => $this->efficiency->measure($g)[$measure]);
        $offset = count($oldBuckets) - count($buckets);

        $series = [
            'efficiency' => array_map(fn ($k) => $byBucket[$k][$measure] ?? null, array_keys($buckets)),
            'lost'       => array_map(fn ($k) => $byBucket[$k]['lost'] ?? null, array_keys($buckets)),
            'breakdowns' => $this->perBucket($this->breakdowns($f)->get(['id', 'request_date']), 'request_date', $buckets, $group),
            'downtime'   => $this->perBucket($this->closedOrders($f)->get(['id', 'closed_at', 'downtime_hours']), 'closed_at', $buckets, $group, 'downtime_hours'),
            'cost'       => $this->perBucket($this->closedOrders($f)->get(['id', 'closed_at', 'actual_cost']), 'closed_at', $buckets, $group, 'actual_cost'),
        ];

        $compare = $this->efficiency->compare($f);
        $departments = $this->efficiency->byDepartment($f)->filter(fn ($d) => $d[$measure] !== null)->sortByDesc($measure)->values();
        $running = $this->running();

        return [
            'now' => $now, 'old' => $old, 'measure' => $measure, 'series' => $series,
            'trend' => ['labels' => array_values($buckets), 'now' => $series['efficiency'], 'before' => array_map(fn ($i) => $oldByBucket[$oldBuckets[$i + $offset] ?? ''] ?? null, array_keys(array_values($buckets)))],
            'departmentRows' => $departments,
            'running'  => $running,
            'pipeline' => $this->pipeline(),
            'insights' => $this->insights($now, $old, $compare, $departments, $running, $measure, $f),
        ];
    }

    /** The headline numbers of one period. */
    protected function figures(array $f): array
    {
        $logs = $this->efficiency->logs($f);
        $m = $this->efficiency->measure($logs, (float) $this->efficiency->downtime($f)->sum('downtime_hours'));
        $pm = $this->pmOnTime($f);
        return $m + ['breakdowns' => $this->breakdowns($f)->count(), 'cost' => (float) $this->closedOrders($f)->sum('actual_cost'), 'pm_on_time' => $pm['percent'], 'pm_done' => $pm['done']];
    }

    /** What a manager should look at, in plain words, most important first. */
    protected function insights(array $now, array $old, Collection $compare, Collection $departments, Collection $running, string $measure, array $f): array
    {
        $user = auth()->user();
        $out = [];
        $label = $measure === 'efficiency' ? 'Efficiency' : 'Capacity used';
        $report = fn (string $name, array $more = []) => $user->hasPermission('pm.reports.view') ? route('reports.show', ['report' => $name, 'from' => $f['from'], 'to' => $f['to']] + $more) : null;

        if ($now[$measure] !== null && $old[$measure] !== null && abs($d = round($now[$measure] - $old[$measure], 1)) >= 0.5) {
            $out[] = [$d > 0 ? 'good' : 'bad', "{$label} went " . ($d > 0 ? 'up' : 'down') . ' ' . abs($d) . " points to {$now[$measure]}%.", $report('efficiency-comparison')];
        }
        $worse = $compare->filter(fn ($r) => $r['change'] !== null && $r['change'] <= -8);
        if ($worse->isNotEmpty()) {
            $w = $worse->first();
            $more = $worse->count() - 1;
            $out[] = ['bad', $w['asset']->name . ' is ' . abs($w['change']) . ' points lower than before' . ($more ? ", and {$more} other machine" . ($more > 1 ? 's are' : ' is') . ' falling too.' : '.'), $report('efficiency-comparison')];
        }
        $repeat = $this->breakdowns($f)->whereNotNull('asset_id')->selectRaw('asset_id, COUNT(*) as n')->groupBy('asset_id')->orderByDesc('n')->first();
        if ($repeat && $repeat->n >= 2 && ($asset = Asset::find($repeat->asset_id))) {
            $out[] = ['bad', "{$asset->name} broke down {$repeat->n} times. Check it before it stops again.", $user->hasPermission('pm.assets.view') ? route('assets.show', $asset) : null];
        }
        $waiting = $this->scoped(MaintenanceRequest::query())->where('status', 'approval_pending');
        if ($n = (clone $waiting)->count()) {
            $oldest = Carbon::parse((clone $waiting)->min('stage_changed_at'));
            $out[] = ['warn', $n . ' request' . ($n > 1 ? 's wait' : ' waits') . ' for budget approval, the oldest for ' . RequestTrackingService::human((int) $oldest->diffInMinutes(now())) . '.', $user->hasPermission('pm.requests.view') ? route('requests.index', ['stage' => 'approval_pending']) : null];
        }
        if ($n = $this->plans()->whereDate('next_due_date', '<', today())->count()) {
            $out[] = ['warn', $n . ' planned service' . ($n > 1 ? 's are' : ' is') . ' overdue.', $user->hasPermission('pm.pm.view') ? route('pm.plans.index', ['due' => 'overdue']) : null];
        }
        $late = $running->filter(fn ($r) => $r->capacity_hours > 0 && $r->started_at->diffInMinutes(now()) > $r->capacity_hours * 60);
        if ($late->isNotEmpty()) {
            $out[] = ['warn', $late->count() . ' running batch' . ($late->count() > 1 ? 'es have' : ' has') . ' passed the standard time.', $user->hasPermission('pm.production.view') ? route('production.index') : null];
        }
        if ($user->hasPermission('pm.stock.view') && ($n = Spare::where('is_active', true)->whereColumn('current_stock', '<=', 'reorder_level')->count())) {
            $out[] = ['warn', $n . ' spare part' . ($n > 1 ? 's are' : ' is') . ' low in stock.', route('spares.index', ['low' => 1])];
        }
        $last = $departments->count() > 1 ? $departments->last() : null;
        if ($last && $measure === 'efficiency' && $last['efficiency'] < $this->target()) {
            $out[] = ['warn', "{$last['department']} has the lowest efficiency, {$last['efficiency']}%.", $report('department-efficiency')];
        }
        return array_slice($out, 0, 6);
    }

    // ------------------------------------------------------------------ Efficiency

    protected function machines(array $f, array $before): array
    {
        $logs = $this->efficiency->logs($f);
        $measure = $this->measureKey($logs);
        $months = $this->buckets($f, 'month');
        $heat = $logs->filter(fn ($l) => $l->asset)->groupBy(fn ($l) => $l->asset->department?->name ?? 'No department')->sortKeys()
            ->map(fn ($g) => $g->groupBy(fn ($l) => substr($l->day(), 0, 7))->map(fn ($m) => $this->efficiency->measure($m)[$measure]));

        $compare = $this->efficiency->compare($f)->filter(fn ($r) => ($r['now'][$measure] ?? null) !== null);
        $ranked = $compare->sortByDesc(fn ($r) => $r['now'][$measure])->values();
        $reasons = $logs->unique('id')->filter(fn ($l) => $l->stop_reason && !in_array($l->stop_reason, ['completed', 'day_end']))->countBy('stop_reason')->sortDesc();

        return [
            'now' => $this->efficiency->measure($logs, (float) $this->efficiency->downtime($f)->sum('downtime_hours')),
            'old' => $this->earlier($before, $this->efficiency->measure($this->efficiency->logs($before), (float) $this->efficiency->downtime($before)->sum('downtime_hours'))),
            'measure' => $measure, 'months' => $months, 'heat' => $heat,
            'best'  => $ranked->take(6), 'worst' => $ranked->reverse()->take(6)->values(), 'machineCount' => $ranked->count(),
            'lost'  => $compare->sortByDesc(fn ($r) => $r['now']['lost'])->filter(fn ($r) => $r['now']['lost'] > 0)->take(8)->mapWithKeys(fn ($r) => [$r['asset']->asset_code . ' ' . str($r['asset']->name)->limit(24) => $r['now']['lost']]),
            'processes' => $this->efficiency->byProcess($f)->sortByDesc('hours')->take(12),
            'reasons'   => $reasons->mapWithKeys(fn ($n, $k) => [CapacityLog::STOP_REASONS[$k] ?? $k => $n]),
        ];
    }

    // ------------------------------------------------------------------ Maintenance

    protected function maintenance(array $f, array $before, string $group): array
    {
        $group = $group === 'day' ? 'week' : $group;
        $buckets = $this->buckets($f, $group);
        $service = function (array $f) {
            $r = $this->efficiency->reliability($f);
            $closed = $this->scoped(MaintenanceRequest::query())->where('status', 'closed')->whereBetween('closed_at', $this->range($f))->get(['created_at', 'closed_at']);
            return [
                'mtbf' => $r->sum('breakdowns') ? round($r->sum('hours') / $r->sum('breakdowns'), 0) : null,
                'mttr' => $r->sum('repairs') ? round($r->sum('repair_hours') / $r->sum('repairs'), 1) : null,
                'closing' => $closed->isNotEmpty() ? round($closed->avg(fn ($c) => $c->created_at->diffInMinutes($c->closed_at)) / 60, 1) : null,
                'pm' => $this->pmOnTime($f)['percent'],
            ];
        };
        $top = fn ($query, string $select) => $query->selectRaw($select)->groupBy('name')->orderByDesc('total')->limit(8)->pluck('total', 'name')->map(fn ($v) => (float) $v);
        $counts = fn () => $this->scoped(WorkOrder::query())->whereNotIn('status', ['closed', 'cancelled']);
        $soon = (int) setting('pm.due_soon_days', 30);

        return [
            'now' => $service($f), 'old' => $this->earlier($before, $service($before)),
            'labels'     => array_values($buckets),
            'breakdowns' => $this->perBucket($this->breakdowns($f)->get(['id', 'request_date']), 'request_date', $buckets, $group),
            'planned'    => $this->perBucket($this->pmLogs($f), 'completed_date', $buckets, $group),
            'costs'      => $this->perBucket($this->closedOrders($f)->get(['id', 'closed_at', 'actual_cost']), 'closed_at', $buckets, $group, 'actual_cost'),
            'downtime'   => $top($this->closedOrders($f)->join('pm_assets', 'pm_assets.id', '=', 'pm_work_orders.asset_id')->where('downtime_hours', '>', 0), 'pm_assets.name as name, SUM(downtime_hours) as total'),
            'problems'   => $top($this->scoped(MaintenanceRequest::query())->leftJoin('pm_categories', 'pm_categories.id', '=', 'pm_requests.problem_category_id')->whereBetween('request_date', $this->range($f)), "COALESCE(pm_categories.name, 'Not specified') as name, COUNT(*) as total"),
            // The store is shared by all departments
            'spares'     => $this->departmentId || $this->limit !== null ? null : $top(StockTransaction::join('pm_spares', 'pm_spares.id', '=', 'pm_stock_transactions.spare_id')->where('type', 'issue')->whereBetween('transaction_date', [$f['from'], $f['to']]), 'pm_spares.name as name, SUM(quantity) as total'),
            'pipeline'   => $this->pipeline(),
            'cards'      => [
                ['Machines stopped', Asset::whereIn('id', $this->assetIds())->where('status', 'breakdown')->count(), 'pm.assets.view', route('assets.index', ['status' => 'breakdown'])],
                ['Open work orders', $counts()->count(), 'pm.workorders.view', route('work-orders.index', ['open' => 1])],
                ['Late work orders', $counts()->whereDate('planned_end', '<', today())->count(), 'pm.workorders.view', route('work-orders.index', ['overdue' => 1])],
                ['Services overdue', $this->plans()->whereDate('next_due_date', '<', today())->count(), 'pm.pm.view', route('pm.plans.index', ['due' => 'overdue'])],
                ['Services due in 7 days', $this->plans()->whereBetween('next_due_date', [today(), today()->addDays(7)])->count(), 'pm.pm.view', route('pm.plans.index', ['due' => 'upcoming'])],
                ['Low stock', Spare::where('is_active', true)->whereColumn('current_stock', '<=', 'reorder_level')->count(), 'pm.stock.view', route('spares.index', ['low' => 1])],
                ['Contracts ending', AmcContract::where('status', 'active')->whereBetween('end_date', [today(), today()->addDays($soon)])->count(), 'pm.amc.view', route('amc.index', ['expiring' => 1])],
                ['Inspections due', $this->scoped(Compliance::query())->whereIn('status', ['due_soon', 'overdue'])->count(), 'pm.compliance.view', route('compliances.index', ['due' => 1])],
                ['Calibration overdue', $this->scoped(Calibration::query())->where('status', 'overdue')->count(), 'pm.compliance.view', route('calibrations.index', ['status' => 'overdue'])],
            ],
            'critical' => $this->scoped(MaintenanceRequest::query())->with(['asset', 'workOrder.technician'])->whereIn('priority', ['critical', 'high'])->whereNotIn('status', ['closed', 'cancelled', 'rejected'])
                ->orderByRaw("priority = 'critical' DESC")->orderBy('stage_changed_at')->limit(6)->get(),
            'due' => $this->plans()->with('asset')->whereNotNull('next_due_date')->orderBy('next_due_date')->limit(6)->get(),
        ];
    }

    // ------------------------------------------------------------------ Shared pieces

    /** Work that began in the middle of the earlier period would make every total look worse now, so it is not compared. */
    protected function earlier(array $before, array $figures): array
    {
        $first = collect([CapacityLog::min('log_date'), MaintenanceRequest::min('request_date')])->filter()->min();
        $full = $first && Carbon::parse($first)->lte(Carbon::parse($before['from'])->addDays(7));
        return $full ? $figures : array_fill_keys(array_keys($figures), null);
    }

    protected function filter(Carbon $from, Carbon $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'department_id' => $this->departmentId] + ($this->limit === 0 ? ['asset_id' => -1] : []);
    }

    protected function target(): float
    {
        return (float) setting('pm.efficiency_target', 85);
    }

    /** Efficiency needs a standard time. Without any, capacity used is shown instead. */
    protected function measureKey(Collection $logs): string
    {
        return $logs->isEmpty() || $logs->contains(fn ($l) => $l->ratedPerHour()) ? 'efficiency' : 'capacity_used';
    }

    protected function assetIds(): Collection
    {
        return $this->assetIds ??= Asset::when($this->departmentId || $this->limit !== null, fn ($q) => $q->where('department_id', $this->departmentId))->pluck('id');
    }

    /** Requests and work orders carry their own department, so the ones without a machine count too. */
    protected function scoped($query)
    {
        if (!$this->departmentId && $this->limit === null) {
            return $query;
        }
        return in_array($query->getModel()::class, [MaintenanceRequest::class, WorkOrder::class])
            ? $query->where($query->getModel()->qualifyColumn('department_id'), $this->departmentId)
            : $query->whereIn('asset_id', $this->assetIds());
    }

    protected function range(array $f): array
    {
        return [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'];
    }

    protected function breakdowns(array $f)
    {
        return $this->scoped(MaintenanceRequest::query())->where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled'])->whereBetween('request_date', $this->range($f));
    }

    protected function closedOrders(array $f)
    {
        return $this->scoped(WorkOrder::query())->where('pm_work_orders.status', 'closed')->whereBetween('closed_at', $this->range($f));
    }

    protected function plans()
    {
        return $this->scoped(PmPlan::query())->where('is_active', true);
    }

    protected function pmLogs(array $f): Collection
    {
        return $this->scoped(PmLog::query())->with('schedule')->whereBetween('completed_date', [$f['from'], $f['to']])->get();
    }

    protected function pmOnTime(array $f): array
    {
        $logs = $this->pmLogs($f)->filter(fn ($l) => $l->schedule?->due_date);
        $good = $logs->filter(fn ($l) => $l->completed_date->lte($l->schedule->due_date->copy()->addDays(3)))->count();
        return ['done' => $logs->count(), 'percent' => $logs->isNotEmpty() ? round($good / $logs->count() * 100) : null];
    }

    protected function running(): Collection
    {
        return CapacityLog::with(['asset', 'process'])->where('is_running', true)
            ->when($this->departmentId || $this->limit !== null, fn ($q) => $q->whereIn('asset_id', $this->assetIds()))->orderBy('started_at')->get();
    }

    protected function pipeline(): Collection
    {
        $waiting = $this->scoped(MaintenanceRequest::query())->whereNotIn('status', ['closed', 'cancelled', 'rejected', 'draft'])->get(['id', 'status', 'stage_changed_at'])
            ->groupBy(fn ($r) => RequestTrackingService::stageFor($r->status));
        return collect(['inspection', 'assessment', 'approval', 'assignment', 'repair', 'verification'])->map(fn ($k) => [
            'label'    => RequestTrackingService::STAGES[$k][0],
            'count'    => $waiting->get($k)?->count() ?? 0,
            'oldest'   => ($oldest = $waiting->get($k)?->min('stage_changed_at')) ? RequestTrackingService::human((int) $oldest->diffInMinutes(now())) : null,
            'statuses' => implode(',', array_keys(RequestTrackingService::STATUS_STAGE, $k)),
        ]);
    }

    /** Every day, week or month of the period, also the empty ones: key => label. */
    protected function buckets(array $f, string $group): array
    {
        $out = [];
        for ($day = Carbon::parse($f['from']), $end = Carbon::parse($f['to']); $day->lte($end); $day = $day->copy()->addDay()) {
            $key = $this->efficiency->period($day, $group);
            $out[$key] ??= match ($group) {
                'month' => $day->format('M Y'),
                default => $day->format('d M'),
            };
        }
        return $out;
    }

    protected function perBucket(Collection $rows, string $date, array $buckets, string $group, ?string $sum = null): array
    {
        $found = $rows->groupBy(fn ($r) => $this->efficiency->period($r->{$date}, $group))->map(fn ($g) => $sum ? round((float) $g->sum($sum), 1) : $g->count());
        return array_map(fn ($k) => $found[$k] ?? 0, array_keys($buckets));
    }
}
