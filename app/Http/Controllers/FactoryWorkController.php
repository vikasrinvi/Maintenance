<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Department;
use App\Services\FactoryWorkService;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;

/** "Work of the factory": what the production entries of the ERP mean for the machines. */
class FactoryWorkController extends Controller
{
    public function index(Request $request, FactoryWorkService $work)
    {
        $request->validate(['department_id' => 'nullable|integer']);
        $limit = $request->user()->departmentLimit();
        $d = $limit ?? ($request->integer('department_id') ?: null);
        if (!$work->hasData()) {
            return view('factory-work', ['empty' => true]);
        }
        [$from, $to] = app(PageTools::class)->period(today()->subYear()->addDay());
        $work->period($from, $to);
        $only = $work->onlyOnes($d);
        $busy = $work->busiest($d);
        $loss = $work->losses($d);
        app(PageTools::class)->tables('factory-work', 'Work of the factory', fn () => [
                ['title' => 'Machines nothing can replace', 'columns' => ['m' => 'Machine', 'p' => 'Only machine for', 'batches' => 'Entries', 'breakdowns' => 'Breakdowns', 's' => 'Service plan'], 'rows' => $only->map(fn ($r) => ['m' => $r['asset']->asset_code . ' ' . $r['asset']->name, 'p' => implode(', ', $r['processes']), 's' => $r['service'] ? 'Yes' : 'No'] + $r)->all(), 'none' => 'None'],
                ['title' => 'Work of every machine', 'columns' => ['m' => 'Machine', 'batches' => 'Entries (about)', 'kg' => 'kg', 'litre' => 'litre'], 'rows' => $busy->map(fn ($r) => ['m' => $r['asset']->asset_code . ' ' . $r['asset']->name, 'batches' => $r['batches'], 'kg' => round($r['amount']['kg'] ?? 0), 'litre' => round($r['amount']['litre'] ?? 0)])->all(), 'none' => 'None'],
                ['title' => 'In and out of every process', 'columns' => ['p' => 'Process', 'unit' => 'Unit', 'entries' => 'Entries', 'in' => 'In', 'out' => 'Out', 'usual' => 'Usual %', 'extra' => 'Lost more than usual'], 'rows' => $loss['rows']->map(fn ($r) => ['p' => $r['process']->name, 'in' => round($r['in']), 'out' => round($r['out']), 'extra' => round($r['extra'])] + $r)->all(), 'none' => 'None'],
                ['title' => 'Steps to do now', 'columns' => ['p' => 'Process', 'd' => 'Department', 'jobs' => 'Jobs', 'machines' => 'Machines', 'free' => 'Free now'], 'rows' => $work->waiting($d)->map(fn ($r) => ['p' => $r['process']->name, 'd' => $r['process']->department?->name] + $r)->all(), 'none' => 'None'],
            ], ['dates' => true, 'label' => 'Work of', 'from' => $from, 'to' => $to]);
        return view('factory-work', [
            'empty' => false, 'only' => $only, 'busy' => $busy, 'loss' => $loss, 'waiting' => $work->waiting($d), 'months' => $work->months($d), 'products' => $work->products($d), 'quality' => $work->quality(), 'delays' => $work->delays($d),
            'locked' => $limit !== null, 'department' => $d, 'departments' => $limit === null ? Department::forLists()->get(['id', 'name']) : collect(),
        ]);
    }

    /** Machines without a replacement become "high", so their repairs are seen first. Only raises, never lowers. */
    public function important(Request $request, FactoryWorkService $work)
    {
        $ids = $request->validate(['machines' => 'required|array', 'machines.*' => 'integer'], ['machines.required' => 'Please tick at least one machine.'])['machines'];
        $n = 0;
        foreach ($work->onlyOnes()->filter(fn ($r) => !$r['high'] && in_array($r['asset']->id, $ids)) as $r) {
            $old = $r['asset']->criticality;
            Asset::whereKey($r['asset']->id)->update(['criticality' => 'high', 'updated_at' => now()]);
            $r['asset']->logHistory('updated', 'Marked as important: no other machine can do its work', null, null, ['criticality' => ['old' => $old, 'new' => 'high']]);
            $n++;
        }
        flash_toast('success', "{$n} machines marked as important.");
        return back();
    }
}
