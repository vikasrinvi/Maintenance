<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Department;
use App\Models\MachineStop;
use App\Models\Process;
use App\Services\MachineSheetService;
use App\Services\ProductionLogService;
use App\Services\ReportExportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Monthly sheet of the machines, and writing down why a machine stood still. */
class MachineSheetController extends Controller
{
    public function index(Request $request, MachineSheetService $sheet)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m', 'department_id' => 'nullable|integer', 'process_id' => 'nullable|integer', 'asset_id' => 'nullable|integer', 'export' => 'nullable|in:csv']);
        $limit = $request->user()->departmentLimit();
        $month = Carbon::parse(($request->query('month') ?: now()->format('Y-m')) . '-01');
        $process = $request->integer('process_id') ?: null;
        $asset = $request->integer('asset_id') ? Asset::with(['department', 'processes', 'entity'])->findOrFail($request->integer('asset_id')) : null;
        if ($asset) {
            $this->allow($request, $asset);
        }
        $departments = Department::whereHas('assets')->when($limit !== null, fn ($q) => $q->where('id', $limit))->orderBy('name')->get();
        $department = $limit ?? ($request->integer('department_id') ?: $asset?->department_id);

        $days = $asset ? $sheet->days($asset, $month, $process) : null;
        $rows = $asset ? null : $sheet->overview($month, $department, $process);
        if ($request->query('export') === 'csv') {
            return $asset ? $this->exportDays($asset, $month, $days) : $this->exportOverview($month, $rows);
        }

        return view('production.sheet', [
            'month' => $month, 'asset' => $asset, 'days' => $days, 'rows' => $rows, 'department' => $department, 'process' => $process, 'locked' => $limit !== null, 'departments' => $departments,
            'total' => $asset ? $sheet->totals($days->flatMap(fn ($d) => $d['lines']->where('type', 'run')->pluck('record'))) + ['stopped' => round($days->sum('stopped'), 1)] : null,
            'reasons' => $asset ? $days->flatMap(fn ($d) => $d['lines']->where('type', 'stop')->filter(fn ($l) => $l['record']->isLost()))->groupBy(fn ($l) => $l['record']->reason)->map(fn ($g) => round($g->sum('hours'), 1))->sortDesc() : null,
            'processes' => Process::where('is_active', true)->when($department !== null, fn ($q) => $q->where('department_id', $department))->orderBy('name')->get(),
            'machines' => Asset::when($department !== null, fn ($q) => $q->where('department_id', $department))->when($process, fn ($q, $v) => $q->where(fn ($w) => $w->whereHas('processes', fn ($p) => $p->where('pm_processes.id', $v))->orWhereHas('capacityLogs', fn ($l) => $l->where('process_id', $v))))->where('status', '!=', 'decommissioned')->orderBy('asset_code')->get(['id', 'asset_code', 'name']),
        ]);
    }

    protected function exportDays(Asset $asset, Carbon $month, $days)
    {
        $time = fn ($l, $k, $edge) => $l[$k] ? ($l[$edge] ? '' : $l[$k]->format('h:i A')) : '';
        $rows = $days->sortKeys()->flatMap(function ($d) use ($time) {
            $out = $d['lines']->map(function ($l) use ($d, $time) {
                $r = $l['record'];
                $stop = $l['type'] === 'stop';
                return ['date' => $d['date']->format('d-m-Y'), 'process' => $r->process?->name, 'what' => ['run' => 'Ran', 'running' => 'Running', 'stop' => 'Stopped'][$l['type']], 'from' => $time($l, 'from', 'before'), 'to' => $l['type'] === 'running' ? '' : $time($l, 'to', 'after'), 'hours' => $l['hours'],
                    'output' => $l['type'] === 'run' ? round($r->output_quantity, 2) : '', 'unit' => $l['type'] === 'run' ? $r->unit : '', 'expected' => $l['type'] === 'run' ? $r->expectedOutput() : '', 'efficiency' => $l['type'] === 'run' && $r->efficiency() !== null ? $r->efficiency() . '%' : '',
                    'reason' => $stop ? MachineStop::REASONS[$r->reason] ?? $r->reason : '', 'remarks' => $r->remarks];
            });
            return $out->push(['date' => $d['date']->format('d-m-Y'), 'what' => 'DAY TOTAL', 'hours' => $d['hours'], 'output' => $d['output'], 'unit' => $d['unit'], 'expected' => $d['expected'], 'efficiency' => $d['efficiency'] !== null ? $d['efficiency'] . '%' : '', 'reason' => $d['stopped'] ? 'Stopped ' . $d['stopped'] . ' h' : '']);
        })->all();
        return ReportExportService::csvSections('Machine sheet ' . $asset->asset_code . ' ' . $month->format('Y-m'), [$asset->entity?->name ?? '', $asset->name . ' (' . $asset->asset_code . '), ' . ($asset->department?->name ?? ''), $month->format('F Y')], [
            ['title' => 'Every run and stop', 'columns' => ['date' => 'Date', 'process' => 'Process', 'what' => 'What', 'from' => 'From', 'to' => 'To', 'hours' => 'Hours', 'output' => 'Made', 'unit' => 'Unit', 'expected' => 'Should make', 'efficiency' => 'Efficiency', 'reason' => 'Reason', 'remarks' => 'Remarks'], 'rows' => $rows]]);
    }

    protected function exportOverview(Carbon $month, $rows)
    {
        return ReportExportService::csvSections('Machine sheet ' . $month->format('Y-m'), [app(\App\Services\EntityContext::class)->label(), $month->format('F Y')], [
            ['title' => 'All machines', 'columns' => ['department' => 'Department', 'process_name' => 'Process', 'code' => 'Code', 'name' => 'Machine', 'days' => 'Days', 'hours' => 'Hours run', 'output' => 'Made', 'unit' => 'Unit', 'expected' => 'Should make', 'eff' => 'Efficiency', 'stops' => 'Stops', 'stopped' => 'Hours stopped'],
             'rows' => $rows->map(fn ($r) => ['process_name' => $r['process']?->name, 'code' => $r['asset']->asset_code, 'name' => $r['asset']->name, 'eff' => $r['efficiency'] !== null ? $r['efficiency'] . '%' : ''] + $r)->all()]]);
    }

    // ------------------------------------------------------------ Stops

    public function store(Request $request)
    {
        $data = $this->validated($request) + $request->validate(['asset_id' => 'required|exists:pm_assets,id', 'process_id' => 'nullable|exists:pm_processes,id']);
        $this->allow($request, Asset::findOrFail($data['asset_id']));
        MachineStop::create($data + ['created_by' => auth()->id()]);
        flash_toast('success', 'Stop saved.');
        return back();
    }

    public function update(Request $request, MachineStop $stop)
    {
        $this->allow($request, $stop->asset);
        if (!$stop->ended_at) {
            throw ValidationException::withMessages(['started_at' => 'The machine still stands. Start it first, then correct the time.']);
        }
        $stop->update($this->validated($request));
        flash_toast('success', 'Stop saved.');
        return back();
    }

    public function destroy(Request $request, MachineStop $stop)
    {
        $this->allow($request, $stop->asset);
        abort_if(!$stop->ended_at, 422, 'The machine still stands.');
        $stop->asset->logHistory('stop_deleted', 'Stop of ' . show_datetime($stop->started_at) . ' deleted');
        $stop->delete();
        flash_toast('success', 'Stop deleted.');
        return back();
    }

    /** The machine works again: the same job goes on in a new period. */
    public function again(Request $request, MachineStop $stop, ProductionLogService $service)
    {
        $this->allow($request, $stop->asset);
        $data = $request->validate(['started_at' => 'nullable|date|before_or_equal:now']);
        $service->again($stop, $data['started_at'] ?? null);
        flash_toast('success', $stop->asset->name . ' is running again.');
        return back();
    }

    protected function validated(Request $request): array
    {
        return $request->validate(['started_at' => 'required|date|before_or_equal:now', 'ended_at' => 'required|date|after:started_at|before_or_equal:now', 'hours' => 'nullable|numeric|min:0.01|max:9999',
            'reason' => ['required', Rule::in(array_keys(MachineStop::REASONS))], 'remarks' => 'nullable|string|max:255'], ['ended_at.after' => 'The end must be after the start.']) + ['hours' => null, 'remarks' => null];
    }

    protected function allow(Request $request, Asset $asset): void
    {
        $limit = $request->user()->departmentLimit();
        abort_if($limit !== null && $asset->department_id !== $limit, 403, 'This machine belongs to another department.');
    }
}
