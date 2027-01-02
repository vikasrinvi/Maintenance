<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Department;
use App\Models\Tool;
use App\Services\DepartmentService;
use App\Services\EfficiencyService;
use App\Services\Export\PageTools;
use App\Services\FactoryWorkService;
use Illuminate\Http\Request;

/** Machines, tools and labour, department by department. */
class DepartmentPageController extends Controller
{
    public function index(Request $request, DepartmentService $service, PageTools $tools)
    {
        [$from, $to] = $tools->period(today()->subDays(29));
        $rows = $service->rows($from, $to, $request->user()->departmentLimit());
        $sum = ['name' => 'TOTAL'] + collect(['machines', 'stopped', 'dirty', 'hours', 'entries', 'breakdowns', 'kinds', 'needed', 'have', 'short', 'out', 'labour_hours', 'repair_hours'])->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 1)])->all();
        $tools->table('by-department', 'Machines, tools and labour by department', ['name' => 'Department', 'machines' => 'Machines', 'stopped' => 'Stopped or in repair', 'dirty' => 'To clean (ERP)', 'hours' => 'Hours run', 'efficiency' => 'Efficiency %', 'entries' => 'Entries (ERP)', 'breakdowns' => 'Breakdowns',
            'kinds' => 'Kinds of tools', 'needed' => 'Tools needed', 'have' => 'Tools we have', 'short' => 'Tools missing', 'out' => 'With people', 'labour' => 'Labour (usual)', 'labour_hours' => 'Labour hours', 'repair_hours' => 'Labour hours in repair'], $rows->all(), ['totals' => [$sum], 'dates' => true, 'label' => 'Work of', 'from' => $from, 'to' => $to]);
        return view('departments.index', compact('rows', 'sum'));
    }

    public function show(Request $request, Department $department, DepartmentService $service, PageTools $tools, EfficiencyService $efficiency, FactoryWorkService $work)
    {
        $limit = $request->user()->departmentLimit();
        abort_if($limit !== null && $limit !== $department->id, 403, 'This is another department.');
        [$from, $to] = $tools->period(today()->subDays(29));
        $span = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $entries = $work->period($from, $to)->entries();
        $done = $efficiency->byMachine(['from' => $from, 'to' => $to, 'department_id' => $department->id])->keyBy(fn ($r) => $r['asset']->id);
        $machines = Asset::with('category')->where('department_id', $department->id)->where('status', '!=', 'decommissioned')->withCount(['requests as breakdowns' => fn ($q) => $q->where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled', 'draft'])->whereBetween('request_date', $span)])->orderBy('asset_code')->get()
            ->map(fn ($a) => ['asset' => $a, 'hours' => $done[$a->id]['hours'] ?? 0, 'efficiency' => $done[$a->id]['efficiency'] ?? null, 'entries' => (int) ($entries[$a->id] ?? 0), 'breakdowns' => $a->breakdowns]);
        $stock = Tool::visibleTo($request->user())->where('is_active', true)->where('department_id', $department->id)->orderBy('name')->get();
        $labour = $service->labour($department->id, $from, $to);
        $tools->tables('department', $department->name, fn () => [
            ['title' => 'Machines', 'columns' => ['code' => 'Code', 'name' => 'Machine', 'kind' => 'Kind', 'capacity' => 'Capacity', 'status' => 'Status', 'hours' => 'Hours run', 'efficiency' => 'Efficiency %', 'entries' => 'Entries (ERP)', 'breakdowns' => 'Breakdowns'],
             'rows' => $machines->map(fn ($r) => ['code' => $r['asset']->asset_code, 'name' => $r['asset']->name, 'kind' => $r['asset']->category?->name, 'capacity' => $r['asset']->capacityText(), 'status' => Asset::STATUSES[$r['asset']->status] ?? $r['asset']->status] + $r)->all()],
            ['title' => 'Tools', 'columns' => ['name' => 'Tool', 'place' => 'Place', 'needed' => 'Needed', 'have' => 'We have', 'short' => 'Missing', 'out' => 'With people'], 'rows' => $stock->map(fn ($t) => ['name' => $t->label, 'place' => $t->place, 'needed' => $t->needed_qty, 'have' => $t->owned_qty, 'short' => $t->short, 'out' => $t->out_qty])->all(), 'none' => 'No own tools'],
            ['title' => 'Labour', 'columns' => ['process' => 'Process', 'runs' => 'Runs', 'labour' => 'Labour (usual)', 'hours' => 'Labour hours', 'made' => 'Made', 'unit' => 'Unit', 'each' => 'Made per labour hour'], 'rows' => $labour->all(), 'none' => 'No labour written'],
        ], ['dates' => true, 'label' => 'Work of', 'from' => $from, 'to' => $to]);
        return view('departments.show', compact('department', 'machines', 'stock', 'labour'));
    }
}
