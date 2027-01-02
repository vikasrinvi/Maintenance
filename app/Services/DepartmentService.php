<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Batch;
use App\Models\MaintenanceRequest;
use App\Models\Process;
use App\Models\WorkOrderLabour;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Machines, tools and labour of every department side by side. */
class DepartmentService
{
    public const STOPPED = ['breakdown', 'under_maintenance'];

    public function __construct(protected EfficiencyService $efficiency, protected ToolService $tools)
    {
    }

    /** @param ?int $limit only this department (0 = none) @return Collection<int, array> */
    public function rows(string $from, string $to, ?int $limit = null): Collection
    {
        $f = ['from' => $from, 'to' => $to, 'department_id' => $limit, 'none' => $limit === 0];
        $own = fn ($q) => $q->when($limit !== null, fn ($w) => $w->where('department_id', $limit));
        $span = [$from . ' 00:00:00', $to . ' 23:59:59'];

        $machines = Asset::with('department')->whereNotNull('department_id')->where('status', '!=', 'decommissioned')->tap($own)->get(['id', 'department_id', 'status', 'erp_clean'])->groupBy('department_id');
        $logs = $this->efficiency->logs($f)->filter(fn ($l) => $l->asset)->groupBy(fn ($l) => (int) $l->asset->department_id);
        $breaks = MaintenanceRequest::where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled', 'draft'])->whereBetween('request_date', $span)->tap($own)->selectRaw('department_id, COUNT(*) as n')->groupBy('department_id')->pluck('n', 'department_id');
        $repair = WorkOrderLabour::join('pm_work_orders as w', 'w.id', '=', 'pm_work_order_labour.work_order_id')->whereIn('pm_work_order_labour.work_order_id', \App\Models\WorkOrder::query()->tap($own)->select('id'))->whereBetween('work_date', [$from, $to])->selectRaw('w.department_id, SUM(pm_work_order_labour.hours * people) as n')->groupBy('w.department_id')->pluck('n', 'department_id');
        $entries = Batch::join('pm_processes as p', 'p.id', '=', 'pm_batches.process_id')->whereBetween('started_at', $span)->selectRaw('p.department_id, COUNT(*) as n')->groupBy('p.department_id')->pluck('n', 'department_id');
        $tools = $this->tools->byDepartment()->keyBy('id');
        $names = DB::table('pm_departments')->whereIn('id', $machines->keys()->merge($tools->keys()))->pluck('name', 'id');

        return $machines->keys()->merge($limit === null ? $tools->keys() : $tools->keys()->intersect([$limit]))->unique()->map(function ($id) use ($machines, $logs, $breaks, $repair, $entries, $tools, $names) {
            $m = $machines->get($id, collect());
            $l = $logs->get($id, collect());
            $with = $l->filter(fn ($x) => $x->labour_count);
            $t = $tools->get($id);
            return ['id' => (int) $id, 'name' => $names[$id] ?? 'Common store', 'machines' => $m->count(), 'stopped' => $m->whereIn('status', self::STOPPED)->count(), 'dirty' => $m->where('erp_clean', false)->whereNotNull('erp_clean')->count(),
                'hours' => round($l->sum(fn ($x) => $x->num('hours_run')), 1), 'efficiency' => $l->isNotEmpty() ? $this->efficiency->measure($l)['efficiency'] : null, 'entries' => (int) ($entries[$id] ?? 0), 'breakdowns' => (int) ($breaks[$id] ?? 0),
                'kinds' => $t['kinds'] ?? 0, 'needed' => $t['needed'] ?? 0, 'have' => $t['have'] ?? 0, 'short' => $t['short'] ?? 0, 'out' => $t['out'] ?? 0,
                'labour' => $with->isNotEmpty() ? round($with->avg('labour_count'), 1) : null, 'labour_hours' => round($with->sum(fn ($x) => $x->labour_count * $x->num('hours_run')), 1), 'repair_hours' => round((float) ($repair[$id] ?? 0), 1)];
        })->sortBy(fn ($r) => $r['id'] ? $r['name'] : 'zzz')->values();
    }

    /** Labour of one department by process. */
    public function labour(int $departmentId, string $from, string $to): Collection
    {
        $usual = Process::pluck('standard_labour', 'id');
        return $this->efficiency->logs(['from' => $from, 'to' => $to, 'department_id' => $departmentId])->filter(fn ($l) => $l->asset && $l->labour_count)->groupBy('process_id')->map(function ($g, $id) use ($usual) {
            $hours = $g->sum(fn ($l) => $l->labour_count * $l->num('hours_run'));
            $unit = $g->unique('unit')->count() === 1 ? $g->first()->unit : null;
            $made = $unit ? $g->sum(fn ($l) => $l->num('output_quantity')) : null;
            return ['process' => $g->first()->process?->name ?? '-', 'runs' => $g->unique('id')->count(), 'labour' => round($g->avg('labour_count'), 1), 'standard' => $usual[$id] ?? null, 'hours' => round($hours, 1), 'made' => $made !== null ? round($made) : null, 'unit' => $unit, 'each' => $made !== null && $hours > 0 ? round($made / $hours, 1) : null];
        })->sortByDesc('hours')->values();
    }
}
