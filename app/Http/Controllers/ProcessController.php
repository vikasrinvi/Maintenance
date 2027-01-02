<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Process;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Processes of each department and the normal time of one full batch. */
class ProcessController extends Controller
{
    public function index(Request $request)
    {
        return $this->page($request, new Process(['is_active' => true]));
    }

    public function edit(Request $request, Process $process)
    {
        $this->check($request, $process->department_id);
        return $this->page($request, $process);
    }

    public function store(Request $request)
    {
        Process::create($this->validated($request));
        flash_toast('success', 'Process added.');
        return back();
    }

    public function update(Request $request, Process $process)
    {
        $this->check($request, $process->department_id);
        $process->update($this->validated($request, $process));
        flash_toast('success', 'Process saved. The new standard time counts for runs started from now on.');
        return redirect()->route('processes.index');
    }

    /** Takes the planned time of the ERP as standard time, only where there is none yet. */
    public function takeErpTimes(Request $request)
    {
        $limit = $request->user()->departmentLimit();
        $n = Process::whereNull('standard_hours')->whereNotNull('erp_hours')->when($limit !== null, fn ($q) => $q->where('department_id', $limit))->update(['standard_hours' => \DB::raw('erp_hours'), 'updated_at' => now()]);
        flash_toast('success', "{$n} standard times taken from the ERP.");
        return back();
    }

    protected function page(Request $request, Process $process)
    {
        $limit = $request->user()->departmentLimit();
        [$from, $to] = app(PageTools::class)->period(today()->subYear()->addDay());
        return view('production.processes', [
            'process'     => $process->exists ? $process->load(['machines.department']) : $process,
            'processes'   => app(PageTools::class)->all(Process::with('department')->withCount(['machines', 'batches' => fn ($q) => $q->whereBetween('started_at', [$from . ' 00:00:00', $to . ' 23:59:59'])])->when($limit !== null, fn ($q) => $q->where('department_id', $limit))->get()->sortBy([fn ($a, $b) => ($a->department?->name ?? 'zzz') <=> ($b->department?->name ?? 'zzz'), ['name', 'asc']])->values(), 'processes', ['period' => [$from, $to]]),
            'departments' => Department::forLists()->when($limit !== null, fn ($q) => $q->where('id', $limit))->get(),
        ]);
    }

    protected function validated(Request $request, ?Process $process = null): array
    {
        $data = $request->validate([
            'department_id'  => 'required|exists:pm_departments,id',
            'name'           => ['required', 'string', 'max:150', Rule::unique('pm_processes')->where('department_id', $request->department_id)->ignore($process?->id)],
            'standard_hours' => 'nullable|numeric|min:0.01|max:9999',
            'standard_labour' => 'nullable|integer|min:0|max:500',
        ], ['name.unique' => 'This department already has a process with this name.']);
        $this->check($request, (int) $data['department_id']);
        return $data + ['is_active' => $request->boolean('is_active')];
    }

    protected function check(Request $request, ?int $departmentId): void
    {
        $limit = $request->user()->departmentLimit();
        abort_if($limit !== null && $departmentId !== $limit, 403, 'This process belongs to another department.');
    }
}
