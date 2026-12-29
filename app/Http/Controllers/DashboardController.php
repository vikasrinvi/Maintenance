<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\Calibration;
use App\Models\CapacityLog;
use App\Models\Compliance;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Plant;
use App\Models\PmLog;
use App\Models\PmPlan;
use App\Models\Spare;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use App\Services\EfficiencyService;
use App\Services\RequestTrackingService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, EfficiencyService $efficiency)
    {
        // Employees, operators and technicians get their own work instead of plant figures
        if (!$request->user()->hasPermission('pm.dashboard.analytics')) {
            return $this->personal($request);
        }

        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $limit = $request->user()->departmentLimit(); // department heads: own department only
        $from = $request->input('from') ?: now()->subMonths(5)->startOfMonth()->toDateString();
        $to   = $request->input('to') ?: now()->toDateString();
        $departmentId = $limit ?? $request->input('department_id');
        $plantId      = $request->input('plant_id');
        $scoped = $limit !== null || $departmentId || $plantId;

        $assetFilter = function ($q) use ($departmentId, $plantId, $limit) {
            if ($departmentId || $limit !== null) {
                $q->where('department_id', $departmentId);
            }
            if ($plantId) {
                $q->where('plant_id', $plantId);
            }
        };
        $assetIds = Asset::where($assetFilter)->pluck('id');
        $byAsset  = function ($q) use ($scoped, $assetIds, $departmentId, $plantId, $limit) {
            // Requests and work orders have their own department, so the ones without a machine count too
            if (($departmentId || $limit !== null) && !$plantId && in_array($q->getModel()::class, [MaintenanceRequest::class, WorkOrder::class])) {
                return $q->where($q->getModel()->qualifyColumn('department_id'), $departmentId);
            }
            return $scoped ? $q->whereIn('asset_id', $assetIds) : $q;
        };
        $range    = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $dueSoon  = (int) setting('pm.due_soon_days', 30);

        $cards = [
            'total_assets'       => $assetIds->count(),
            'breakdown_assets'   => Asset::where($assetFilter)->where('status', 'breakdown')->count(),
            'open_requests'      => $byAsset(MaintenanceRequest::query())->whereNotIn('status', ['closed', 'cancelled', 'rejected'])->count(),
            'open_work_orders'   => $byAsset(WorkOrder::query())->whereNotIn('status', ['closed', 'cancelled'])->count(),
            'overdue_work_orders'=> $byAsset(WorkOrder::query())->whereNotIn('status', ['closed', 'cancelled'])->whereDate('planned_end', '<', today())->count(),
            'pm_due'             => $byAsset(PmPlan::query())->where('is_active', true)->whereBetween('next_due_date', [today(), today()->addDays(7)])->count(),
            'pm_overdue'         => $byAsset(PmPlan::query())->where('is_active', true)->whereDate('next_due_date', '<', today())->count(),
            'low_stock'          => Spare::where('is_active', true)->whereColumn('current_stock', '<=', 'reorder_level')->count(),
            'amc_expiring'       => AmcContract::where('status', 'active')->whereBetween('end_date', [today(), today()->addDays($dueSoon)])->count(),
            'compliance_due'     => $byAsset(Compliance::query())->whereIn('status', ['due_soon', 'overdue'])->count(),
            'calibration_overdue'=> $byAsset(Calibration::query())->where('status', 'overdue')->count(),
        ];

        // ---------------- Machine performance
        $f = ['from' => $from, 'to' => $to, 'department_id' => $departmentId, 'plant_id' => $plantId];
        if ($limit === 0) {
            $f['asset_id'] = -1;
        }
        $logs    = $efficiency->logs($f);
        $overall = $efficiency->measure($logs, (float) $efficiency->downtime($f)->sum('downtime_hours'));
        $target  = (float) setting('pm.efficiency_target', 85);

        $reliability = $efficiency->reliability($f);
        $failures = $reliability->sum('breakdowns');
        $repairs  = $reliability->sum('repairs');

        $closed = $byAsset(MaintenanceRequest::query())->where('status', 'closed')->whereBetween('closed_at', $range)->get(['created_at', 'closed_at']);
        $pmLogs = $byAsset(PmLog::query())->with('schedule')->whereBetween('completed_date', [$from, $to])->get()->filter(fn ($l) => $l->schedule?->due_date);
        $onTime = $pmLogs->filter(fn ($l) => $l->completed_date->lte($l->schedule->due_date->copy()->addDays(3)))->count();

        $kpi = [
            'efficiency'   => $overall['efficiency'],
            'hours'        => $overall['hours'],
            'downtime'     => $overall['downtime'],
            'availability' => $overall['availability'],
            'mtbf'         => $failures ? round($reliability->sum('hours') / $failures, 1) : null,
            'mttr'         => $repairs ? round($reliability->sum('repair_hours') / $repairs, 1) : null,
            'turnaround'   => $closed->isNotEmpty() ? (int) $closed->avg(fn ($r) => $r->created_at->diffInMinutes($r->closed_at, true)) : null,
            'pm_on_time'   => $pmLogs->isNotEmpty() ? round($onTime / $pmLogs->count() * 100, 1) : null,
        ];

        $running = CapacityLog::with(['asset', 'process'])->where('is_running', true)->when($scoped, fn ($q) => $q->whereIn('asset_id', $assetIds))->orderBy('started_at')->get();
        $kpi['capacity_used'] = $overall['capacity_used'];

        // Short periods are shown by day or week so the trend stays readable
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to));
        $group = $days <= 31 ? 'day' : ($days <= 120 ? 'week' : 'month');
        // Machines without a standard time are compared by capacity used instead
        $table = $efficiency->byMachine($f);
        $measure = $table->contains(fn ($r) => $r['efficiency'] !== null) ? 'efficiency' : 'capacity_used';
        $trend = $logs->groupBy(fn ($l) => $efficiency->period($l->log_date, $group))->sortKeys()
            ->map(fn ($g, $p) => ['label' => $efficiency->periodLabel($p, $group), 'value' => $efficiency->measure($g)[$measure]])->values();
        $machines = $table->filter(fn ($r) => $r[$measure] !== null)->sortBy($measure)->take(10)->values()
            ->map(fn ($r) => ['name' => \Illuminate\Support\Str::limit($r['asset']->name, 28), 'value' => $r[$measure], 'hours' => $r['hours'], 'id' => $r['asset']->id]);
        $byDepartment = $efficiency->byDepartment($f)->sortByDesc('hours')->values();

        // ---------------- Requests waiting at each step
        $waiting = $byAsset(MaintenanceRequest::query())->whereNotIn('status', ['closed', 'cancelled', 'rejected', 'draft'])->get(['id', 'status', 'stage_changed_at'])
            ->groupBy(fn ($r) => RequestTrackingService::stageFor($r->status));
        $pipeline = collect(['inspection', 'assessment', 'approval', 'assignment', 'repair', 'verification'])->map(fn ($k) => [
            'label'  => RequestTrackingService::STAGES[$k][0],
            'count'  => $waiting->get($k)?->count() ?? 0,
            'oldest' => ($oldest = $waiting->get($k)?->min('stage_changed_at')) ? RequestTrackingService::human((int) $oldest->diffInMinutes(now())) : null,
            'statuses' => implode(',', array_keys(RequestTrackingService::STATUS_STAGE, $k)),
        ]);

        // ---------------- Monthly charts
        $months = collect();
        for ($m = Carbon::parse($from)->startOfMonth(); $m->lte(Carbon::parse($to)); $m->addMonth()) {
            $months->push($m->format('Y-m'));
        }
        $breakdowns = $byAsset(MaintenanceRequest::query())->where('request_type', 'breakdown')->whereBetween('request_date', $range)
            ->selectRaw("DATE_FORMAT(request_date, '%Y-%m') as ym, COUNT(*) as total")->groupBy('ym')->pluck('total', 'ym');
        $costs = $byAsset(WorkOrder::query())->where('status', 'closed')->whereBetween('closed_at', $range)
            ->selectRaw("DATE_FORMAT(closed_at, '%Y-%m') as ym, SUM(actual_cost) as total")->groupBy('ym')->pluck('total', 'ym');
        $monthly = [
            'labels'     => $months->map(fn ($m) => Carbon::parse($m . '-01')->format('M y'))->values(),
            'breakdowns' => $months->map(fn ($m) => (int) ($breakdowns[$m] ?? 0))->values(),
            'costs'      => $months->map(fn ($m) => (float) ($costs[$m] ?? 0))->values(),
        ];

        $downtime = $byAsset(WorkOrder::query())->join('pm_assets', 'pm_assets.id', '=', 'pm_work_orders.asset_id')
            ->where('pm_work_orders.status', 'closed')->where('downtime_hours', '>', 0)->whereBetween('closed_at', $range)
            ->selectRaw('pm_assets.name as name, SUM(downtime_hours) as total')->groupBy('pm_assets.name')->orderByDesc('total')->limit(8)->pluck('total', 'name')->map(fn ($v) => (float) $v);

        $problems = $byAsset(MaintenanceRequest::query())->leftJoin('pm_categories', 'pm_categories.id', '=', 'pm_requests.problem_category_id')
            ->whereBetween('request_date', $range)->selectRaw("COALESCE(pm_categories.name, 'Not specified') as name, COUNT(*) as total")
            ->groupBy('name')->orderByDesc('total')->limit(8)->pluck('total', 'name');

        $spares = $scoped ? collect() : StockTransaction::join('pm_spares', 'pm_spares.id', '=', 'pm_stock_transactions.spare_id')
            ->where('type', 'issue')->whereBetween('transaction_date', [$from, $to])
            ->selectRaw('pm_spares.name as name, SUM(quantity) as total')->groupBy('pm_spares.name')->orderByDesc('total')->limit(8)->pluck('total', 'name')->map(fn ($v) => (float) $v);

        // ---------------- Lists
        $lists = [
            'critical'   => $byAsset(MaintenanceRequest::query())->with(['asset', 'workOrder.technician'])->where('priority', 'critical')
                ->whereNotIn('status', ['closed', 'cancelled', 'rejected'])->orderBy('stage_changed_at')->limit(6)->get(),
            'overdue'    => $byAsset(WorkOrder::query())->with(['asset', 'technician'])->whereNotIn('status', ['closed', 'cancelled'])
                ->whereDate('planned_end', '<', today())->orderBy('planned_end')->limit(6)->get(),
            'pm'         => $byAsset(PmPlan::query())->with('asset')->where('is_active', true)->whereNotNull('next_due_date')->orderBy('next_due_date')->limit(6)->get(),
            'compliance' => $byAsset(Compliance::query())->with('asset')->whereIn('status', ['overdue', 'due_soon'])->orderBy('next_due_date')->limit(6)->get(),
        ];

        return view('dashboard', compact('cards', 'kpi', 'running', 'target', 'trend', 'group', 'machines', 'measure', 'byDepartment', 'pipeline', 'monthly',
            'downtime', 'problems', 'spares', 'lists', 'from', 'to', 'departmentId', 'plantId') + [
            'locked'      => $limit !== null,
            'departments' => Department::orderBy('name')->get(),
            'plants'      => Plant::orderBy('name')->get(),
        ]);
    }

    /** My requests and the work orders assigned to me. */
    protected function personal(Request $request)
    {
        $user = $request->user();
        $mine = fn () => MaintenanceRequest::where('requested_by', $user->id);

        return view('dashboard-personal', [
            'open'     => $mine()->whereNotIn('status', ['closed', 'cancelled', 'rejected'])->count(),
            'waiting'  => $mine()->where('status', 'sent_back')->count(),
            'closed'   => $mine()->where('status', 'closed')->count(),
            'requests' => $mine()->with(['asset', 'workOrder.technician'])->latest('request_date')->limit(10)->get(),
            'jobs'     => $user->hasPermission('pm.workorders.execute')
                ? WorkOrder::with('asset')->where('assigned_to', $user->id)->whereNotIn('status', ['closed', 'cancelled'])->orderBy('planned_end')->limit(15)->get()
                : null,
        ]);
    }
}
