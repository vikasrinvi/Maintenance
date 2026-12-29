<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\MaintenanceRequest;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Machine running time and efficiency.
 *
 *   rated per hour = rated capacity / rated hours           200 kg / 8 h = 25 kg/h
 *   standard hours = output / rated per hour                100 kg / 25  = 4 h
 *   efficiency     = standard hours / hours run             4 / 5        = 80 %
 *   availability   = hours run / (hours run + downtime)
 *
 * Working in "standard hours" gives the same answer as actual / expected output for one machine,
 * and it can be added up for a department whose machines produce in different units (kg, pcs, litre).
 */
class EfficiencyService
{
    protected ?array $remembered = null;

    public const GROUPS = ['total' => 'Whole period', 'day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'shift' => 'Shift'];

    /**
     * Finished runs of the period. A run counts on its start day, except long ones (fermentation
     * can take weeks): those are shared out over the days they really ran, output included.
     */
    public function logs(array $f): Collection
    {
        $key = json_encode($f);
        if ($this->remembered !== null && isset($this->remembered[$key])) {
            return $this->remembered[$key];
        }
        $logs = $this->load($f);
        if ($this->remembered !== null) {
            $this->remembered[$key] = $logs;
        }
        return $logs;
    }

    /** Pages that need the same period several times read it only once. */
    public function remember(): static
    {
        $this->remembered ??= [];
        return $this;
    }

    protected function load(array $f): Collection
    {
        $from = Carbon::parse($f['from'])->startOfDay();
        $to   = Carbon::parse($f['to'])->endOfDay();

        return CapacityLog::with(['asset.department', 'asset.entity', 'process.department', 'shift', 'operator'])
            ->where('is_running', false)
            ->where(fn ($q) => $q
                ->where(fn ($s) => $s->where('hours_run', '<=', 24)->whereBetween('log_date', [$f['from'], $f['to']]))
                ->orWhere(fn ($l) => $l->where('hours_run', '>', 24)->where('started_at', '<=', $to)->where('stopped_at', '>', $from)))
            ->when($f['asset_id'] ?? null, fn ($q, $v) => $q->where('asset_id', $v))
            ->when($f['process_id'] ?? null, fn ($q, $v) => $q->where('process_id', $v))
            ->when($f['department_id'] ?? null, fn ($q, $v) => $q->whereHas('asset', fn ($a) => $a->where('department_id', $v)))
            ->when($f['plant_id'] ?? null, fn ($q, $v) => $q->whereHas('asset', fn ($a) => $a->where('plant_id', $v)))
            ->orderBy('log_date')->orderBy('started_at')->get()
            ->flatMap(fn ($log) => $log->hours_run > 24 ? $this->shareOut($log, $from, $to) : [$log])
            ->sortBy(fn ($log) => $log->log_date->format('Y-m-d'))->values()->toBase();
    }

    /** One part per calendar day, inside the period only. */
    protected function shareOut(CapacityLog $log, Carbon $from, Carbon $to): array
    {
        $parts = [];
        $total = $log->started_at->diffInMinutes($log->stopped_at) ?: 1;
        for ($day = $log->started_at->copy()->startOfDay()->max($from); $day->lt($log->stopped_at) && $day->lte($to); $day = $day->copy()->addDay()) {
            $minutes = $log->started_at->copy()->max($day)->diffInMinutes($log->stopped_at->copy()->min($day->copy()->addDay()));
            if ($minutes <= 0) {
                continue;
            }
            $part = clone $log;
            $part->share = $minutes / $total;
            $part->setAttribute('log_date', $day->toDateString());
            $part->setAttribute('hours_run', $log->hours_run * $part->share);
            $part->setAttribute('output_quantity', $log->output_quantity * $part->share);
            $parts[] = $part;
        }
        return $parts;
    }

    /** Closed work orders with downtime, dated by when the work order was closed (same as the downtime reports). */
    public function downtime(array $f): Collection
    {
        return WorkOrder::with(['asset.department', 'asset.entity'])->whereNotNull('asset_id')->where('status', 'closed')->where('downtime_hours', '>', 0)
            ->whereBetween('closed_at', [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'])
            ->when($f['asset_id'] ?? null, fn ($q, $v) => $q->where('asset_id', $v))
            ->when($f['department_id'] ?? null, fn ($q, $v) => $q->whereHas('asset', fn ($a) => $a->where('department_id', $v)))
            ->when($f['plant_id'] ?? null, fn ($q, $v) => $q->whereHas('asset', fn ($a) => $a->where('plant_id', $v)))
            ->get();
    }

    public function measure(Collection $logs, float $downtime = 0): array
    {
        $rated = $logs->filter(fn ($l) => $l->ratedPerHour());
        $hours = (float) $logs->sum('hours_run');
        $ratedHours = (float) $rated->sum('hours_run');
        $standard = (float) $rated->sum(fn ($l) => $l->output_quantity / $l->ratedPerHour());

        // How full the machine was, averaged over the runs, so kg and litres can stand side by side.
        // Needs no standard time, so it also works for vats and tanks
        $sized = $logs->filter(fn ($l) => $l->rated_capacity > 0);
        $size  = (float) $sized->sum('share');

        return [
            'runs'         => $logs->unique('id')->count(),
            'capacity_used'=> $size > 0 ? round($sized->sum(fn ($l) => $l->output_quantity / $l->rated_capacity) / $size * 100, 1) : null,
            'hours'        => round($hours, 2),
            'standard'     => round($standard, 2),
            // Hours a machine ran longer than the standard time for what it made
            'lost'         => round(max(0, $ratedHours - $standard), 1),
            'efficiency'   => $ratedHours > 0 ? round($standard / $ratedHours * 100, 1) : null,
            'downtime'     => round($downtime, 2),
            'availability' => $hours > 0 ? round($hours / ($hours + $downtime) * 100, 1) : null,
        ];
    }

    /** One row per period and machine. $group is a key of GROUPS. */
    public function byMachine(array $f, string $group = 'total'): Collection
    {
        return $this->table($f, $group, fn ($asset) => $asset->id);
    }

    /** One row per period and department. */
    public function byDepartment(array $f, string $group = 'total'): Collection
    {
        return $this->table($f, $group, fn ($asset) => (int) $asset->department_id);
    }

    /** One row per period and company. */
    public function byCompany(array $f, string $group = 'total'): Collection
    {
        return $this->table($f, $group, fn ($asset) => (int) $asset->entity_id);
    }

    /** One row per period and process. Downtime belongs to machines, so it is not shown here. */
    public function byProcess(array $f, string $group = 'total'): Collection
    {
        return $this->logs($f)->filter(fn ($l) => $l->process_id)
            ->groupBy(fn ($l) => $this->period($l->log_date, $group, $l) . '|' . $l->process_id)->sortKeys()
            ->map(function ($l, $key) use ($group) {
                $process = $l->first()->process;
                return ['label' => $this->periodLabel(explode('|', $key)[0], $group), 'process' => $process->name, 'department' => $process->department?->name,
                        'standard_hours' => $process->standard_hours, 'machines' => $l->unique('asset_id')->count(), 'output' => round((float) $l->sum('output_quantity'), 2),
                        'unit' => $l->unique('unit')->count() === 1 ? $l->first()->unit : 'mixed'] + $this->measure($l);
            })->values();
    }

    /** This period next to the period of the same length just before it. */
    public function compare(array $f): Collection
    {
        $days = Carbon::parse($f['from'])->startOfDay()->diffInDays(Carbon::parse($f['to'])->startOfDay()) + 1;
        $before = ['from' => Carbon::parse($f['from'])->subDays($days)->toDateString(), 'to' => Carbon::parse($f['from'])->subDay()->toDateString()] + $f;
        $now = $this->byMachine($f)->keyBy(fn ($r) => $r['asset']->id);
        $old = $this->byMachine($before)->keyBy(fn ($r) => $r['asset']->id);

        // Efficiency is compared where both periods have it, otherwise capacity used
        $change = function ($id) use ($now, $old) {
            foreach (['efficiency', 'capacity_used'] as $key) {
                if (isset($now[$id][$key], $old[$id][$key])) {
                    return ['change' => round($now[$id][$key] - $old[$id][$key], 1), 'by' => $key];
                }
            }
            return ['change' => null, 'by' => null];
        };

        return $now->keys()->merge($old->keys())->unique()->map(fn ($id) => $change($id) + [
            'asset' => ($now[$id] ?? $old[$id])['asset'], 'department' => ($now[$id] ?? $old[$id])['department'], 'now' => $now[$id] ?? null, 'before' => $old[$id] ?? null,
        ])->sortBy(fn ($r) => $r['change'] ?? 999)->values();
    }

    protected function table(array $f, string $group, callable $entity): Collection
    {
        $logs = $this->logs($f)->filter(fn ($l) => $l->asset);
        // Downtime has no shift, so it is left out of shift-wise rows
        $down = $group === 'shift' ? collect() : $this->downtime($f)->filter(fn ($w) => $w->asset);

        $logGroups  = $logs->groupBy(fn ($l) => $this->period($l->log_date, $group, $l) . '|' . $entity($l->asset));
        $downGroups = $down->groupBy(fn ($w) => $this->period($w->closed_at, $group) . '|' . $entity($w->asset));

        return $logGroups->keys()->merge($downGroups->keys())->unique()->sort()->map(function ($key) use ($logGroups, $downGroups, $group) {
            $l = $logGroups->get($key, collect());
            $d = $downGroups->get($key, collect());
            $asset = ($l->first() ?? $d->first())->asset;
            $period = explode('|', $key)[0];

            return [
                'period'     => $period,
                'label'      => $this->periodLabel($period, $group),
                'asset'      => $asset,
                'department' => $asset->department?->name ?? 'No department',
                'company'    => $asset->entity?->name ?? 'Not set',
                'machines'   => $l->pluck('asset_id')->merge($d->pluck('asset_id'))->unique()->count(),
                'output'     => round((float) $l->sum('output_quantity'), 2),
                'expected'   => round((float) $l->sum(fn ($x) => $x->expectedOutput() ?? 0), 2),
            ] + $this->measure($l, (float) $d->sum('downtime_hours'));
        })->values();
    }

    public function period($date, string $group, ?CapacityLog $log = null): string
    {
        $date = Carbon::parse($date);
        return match ($group) {
            'day'   => $date->format('Y-m-d'),
            'week'  => $date->copy()->startOfWeek()->format('Y-m-d'),
            'month' => $date->format('Y-m'),
            'shift' => $log?->shift?->name ?? 'No shift',
            default => 'all',
        };
    }

    public function periodLabel(string $period, string $group): string
    {
        return match ($group) {
            'day'   => Carbon::parse($period)->format('d M Y'),
            'week'  => Carbon::parse($period)->format('d M') . ' - ' . Carbon::parse($period)->addDays(6)->format('d M Y'),
            'month' => Carbon::parse($period . '-01')->format('M Y'),
            'shift' => $period,
            default => 'Whole period',
        };
    }

    /**
     * MTBF = operating hours / breakdowns, MTTR = repair downtime / completed breakdown repairs.
     * Operating hours come from the running log. A machine without a running log uses
     * calendar hours minus downtime, and the row says so.
     */
    public function reliability(array $f): Collection
    {
        $run = $this->logs($f)->groupBy('asset_id')->map->sum('hours_run');
        $down = $this->downtime($f)->groupBy('asset_id')->map->sum('downtime_hours');
        $range = [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'];

        $failures = MaintenanceRequest::whereNotNull('asset_id')->where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled'])
            ->whereBetween('request_date', $range)->selectRaw('asset_id, COUNT(*) as n')->groupBy('asset_id')->pluck('n', 'asset_id');
        $repairs = WorkOrder::whereNotNull('asset_id')->where('status', 'closed')->where('work_type', 'breakdown')->whereBetween('closed_at', $range)
            ->selectRaw('asset_id, COUNT(*) as n, SUM(downtime_hours) as h')->groupBy('asset_id')->get()->keyBy('asset_id');

        $end = Carbon::parse($range[1])->min(now());
        $calendar = max(0, Carbon::parse($range[0])->diffInMinutes($end, false) / 60);

        return Asset::with('department')
            ->whereIn('id', $run->keys()->merge($failures->keys())->merge($repairs->keys())->unique())
            ->when($f['asset_id'] ?? null, fn ($q, $v) => $q->where('id', $v))
            ->when($f['department_id'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($f['plant_id'] ?? null, fn ($q, $v) => $q->where('plant_id', $v))
            ->orderBy('asset_code')->get()
            ->map(function ($a) use ($run, $down, $failures, $repairs, $calendar) {
                $logged = isset($run[$a->id]);
                $hours = $logged ? (float) $run[$a->id] : max(0, $calendar - (float) ($down[$a->id] ?? 0));
                $n = (int) ($failures[$a->id] ?? 0);
                $r = $repairs->get($a->id);
                return [
                    'asset'      => $a,
                    'hours'      => round($hours, 1),
                    'basis'      => $logged ? 'Running log' : 'Calendar hours',
                    'breakdowns' => $n,
                    'repairs'    => (int) ($r->n ?? 0),
                    'repair_hours' => round((float) ($r->h ?? 0), 2),
                    'mtbf'       => $n ? round($hours / $n, 1) : null,
                    'mttr'       => $r && $r->n ? round($r->h / $r->n, 2) : null,
                ];
            });
    }
}
