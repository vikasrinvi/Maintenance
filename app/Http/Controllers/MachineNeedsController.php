<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Department;
use App\Services\MachineNeedsService;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class MachineNeedsController extends Controller
{
    public function __invoke(Request $request, MachineNeedsService $service)
    {
        $limit = $request->user()->departmentLimit();
        $department = $limit ?? ($request->integer('department_id') ?: null);
        [$from, $to] = app(PageTools::class)->period(today()->subDays(89));
        $all = $limit === 0 ? collect() : $service->all($department, $from, $to);
        app(PageTools::class)->table('machine-needs', 'What machines need', ['name' => 'Machine', 'code' => 'Code', 'department' => 'Department', 'efficiency' => 'Efficiency %', 'breakdowns' => 'Breakdowns', 'needs' => 'What it needs'],
            $all->map(fn ($r) => ['name' => $r['asset']->name, 'code' => $r['asset']->asset_code, 'department' => $r['asset']->department?->name, 'needs' => implode(' ', array_column($r['needs'], 1))] + $r)->all(), ['dates' => true, 'label' => 'Efficiency and breakdowns of', 'from' => $from, 'to' => $to]);
        $page = max(1, $request->integer('page'));

        return view('machine-needs', [
            'rows' => new LengthAwarePaginator($all->forPage($page, 15), $all->count(), 15, $page, ['path' => route('machine-needs'), 'query' => $request->except('page')]),
            'urgent' => $all->filter(fn ($r) => collect($r['needs'])->contains(fn ($n) => $n[0] === 'bad'))->count(),
            'total' => Asset::when($department, fn ($q, $v) => $q->where('department_id', $v))->count(),
            'department' => $department, 'locked' => $limit !== null,
            'departments' => Department::whereIn('id', Asset::whereNotNull('department_id')->distinct()->pluck('department_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
