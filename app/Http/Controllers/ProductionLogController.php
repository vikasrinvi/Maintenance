<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\Department;
use App\Models\MachineStop;
use App\Models\Process;
use App\Models\User;
use App\Services\EfficiencyService;
use App\Services\ProductionLogService;
use App\Support\Units;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Machine running log: start, stop and output of every run, with efficiency. */
class ProductionLogController extends Controller
{
    public function __construct(protected ProductionLogService $service)
    {
    }

    /** Board: what runs now, and every machine that can be started. */
    public function index(Request $request)
    {
        $request->validate(['department_id' => 'nullable|integer', 'process_id' => 'nullable|integer', 'q' => 'nullable|string|max:60']);
        $limit = $request->user()->departmentLimit();
        $department = $limit ?? ($request->integer('department_id') ?: null);
        $own = fn ($q) => $q->when($department !== null, fn ($a) => $a->where('department_id', $department));
        $process = $request->integer('process_id') ?: null;

        $running = CapacityLog::with(['asset.department', 'asset.entity', 'process', 'operator'])->where('is_running', true)->whereHas('asset', $own)->when($process, fn ($q, $v) => $q->where('process_id', $v))->get()
            // The ones that should be finished first
            ->sortByDesc(fn ($r) => $r->isBatch() && $r->capacity_hours > 0 ? $r->workedMinutes() / $r->capacity_hours : 0)->values();
        // Standing with a reason, waiting to go on. A paused run is in the list above
        $standing = MachineStop::with(['asset.department', 'asset.entity', 'process'])->whereNull('ended_at')->whereHas('asset', $own)->when($process, fn ($q, $v) => $q->where('process_id', $v))
            ->whereNotIn('asset_id', CapacityLog::where('is_running', true)->select('asset_id'))->orderByDesc('started_at')->get();
        $last = CapacityLog::whereIn('asset_id', $standing->pluck('asset_id'))->where('is_running', false)->latest('stopped_at')->get()->unique('asset_id')->keyBy('asset_id');
        $busy = CapacityLog::where('is_running', true)->pluck('asset_id')->merge($standing->pluck('asset_id'));
        $repair = ['breakdown', 'under_maintenance'];
        // Machines with a list of processes by that list, the others by their department
        $does = fn ($q) => $q->when($process, fn ($a) => $a->where(fn ($w) => $w->whereHas('processes', fn ($p) => $p->where('pm_processes.id', $process))->orWhere(fn ($o) => $o->whereDoesntHave('processes')->where('department_id', Process::whereKey($process)->value('department_id')))));
        $machines = fn () => Asset::query()->tap($own)->tap($does)->whereIn('status', ['active', 'idle', ...$repair]);

        $list = $machines()->with(['department', 'entity', 'processes'])->whereNotIn('id', $busy)
            ->when($request->q, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('asset_code', 'like', "%{$v}%")->orWhereHas('processes', fn ($p) => $p->where('pm_processes.name', 'like', "%{$v}%"))))
            ->withMax('capacityLogs as last_run', 'log_date')
            // Machines in daily use on top, the ones in repair at the end
            ->orderByRaw("status IN ('breakdown', 'under_maintenance')")->orderByDesc('last_run')->orderBy('asset_code')->paginate(24)->withQueryString();

        return view('production.index', [
            'running'     => $running,
            'standing'    => $standing,
            'last'        => $last,
            'process'     => $process,
            'processes'   => Process::where('is_active', true)->when($department !== null, fn ($q) => $q->where('department_id', $department))->orderBy('name')->get(),
            'machines'    => $list,
            'counts'      => ['running' => $running->whereNull('paused_at')->count(), 'paused' => $running->whereNotNull('paused_at')->count() + $standing->count(),
                              'ready' => $machines()->whereNotIn('status', $repair)->whereNotIn('id', $busy)->count(), 'repair' => $machines()->whereIn('status', $repair)->count()],
            'choices'     => $this->choices($list->getCollection()),
            'departments' => Department::whereHas('assets')->orderBy('name')->get(),
            'department'  => $department,
            'locked'      => $limit !== null,
            'users'       => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** What the Start window needs for each machine: its processes, each with the capacity there. */
    protected function choices($machines): array
    {
        $byDepartment = Process::where('is_active', true)->whereIn('department_id', $machines->pluck('department_id')->filter()->unique())->orderBy('name')->get()->groupBy('department_id');
        return $machines->mapWithKeys(function ($a) use ($byDepartment) {
            // Without a list of its own, a machine gets the processes of its department
            $processes = $a->processes->where('is_active', true);
            $processes = $processes->isNotEmpty() ? $processes : $byDepartment->get($a->department_id, collect());
            return [$a->id => ['department' => $a->department?->name, 'name' => $a->name, 'code' => $a->asset_code, 'capacity' => $a->capacityText(), 'processes' => $processes->values()->map(function ($p) use ($a) {
                $c = ProductionLogService::capacity($a, $p);
                return ['id' => $p->id, 'name' => $p->name, 'labour' => $p->standard_labour, 'capacity' => Units::text($c['capacity'], $c['unit'], $c['basis'], $c['hours'])];
            })->all()]];
        })->all();
    }

    /** Finished runs, and entering one afterwards. */
    public function runs(Request $request, EfficiencyService $efficiency)
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $limit = $request->user()->departmentLimit();
        $f = [
            'from'          => $request->input('from') ?: now()->subDays(6)->toDateString(),
            'to'            => $request->input('to') ?: now()->toDateString(),
            'department_id' => $limit ?? $request->input('department_id'),
            'asset_id'      => $request->input('asset_id'),
            'process_id'    => $request->input('process_id'),
        ];
        // A department head without a department sees nothing rather than everything
        if ($limit === 0) {
            $f['asset_id'] = -1;
        }
        $all = $efficiency->logs($f);

        return view('production.runs', [
            'logs'        => app(PageTools::class)->list(CapacityLog::with(['asset.department', 'process', 'operator'])->whereIn('id', $all->pluck('id')->unique())->latest('log_date')->latest('id'), 'runs', 30, ['period' => [$f['from'], $f['to']]]),
            'summary'     => $efficiency->measure($all, (float) $efficiency->downtime($f)->sum('downtime_hours')),
            'f'           => $f,
            'locked'      => $limit !== null,
            'log'         => new CapacityLog(['log_date' => today()]),
            'departments' => Department::forLists()->get(),
        ] + $this->formData($request));
    }

    public function pause(Request $request, CapacityLog $run)
    {
        $this->checkDepartment($request, $run->asset);
        $data = $request->validate([
            'reason' => 'required|in:' . implode(',', array_keys(MachineStop::REASONS)), 'output_quantity' => 'nullable|numeric|min:0', 'output_unit' => 'nullable|string|max:20',
            'hours_run' => 'nullable|numeric|min:0.01|max:9999', 'labour_count' => 'nullable|integer|min:0|max:500', 'stopped_at' => 'nullable|date|before_or_equal:now', 'remarks' => 'nullable|string|max:255',
        ]);
        // With an amount, this period is closed and the next one starts after the stop. Without, the batch just waits
        if (isset($data['output_quantity'])) {
            return $this->stopped($request, $run, $this->service->stop($run, ['stop_reason' => $data['reason'], 'goes_on' => true] + $data));
        }
        if (isset($data['hours_run'])) {
            throw ValidationException::withMessages(['output_quantity' => 'Please also write how much was made in these hours.']);
        }
        $this->service->pause($run, $data['reason'], $data['stopped_at'] ?? null, $data['remarks'] ?? null);
        if ($data['reason'] === 'breakdown' && $request->user()->hasPermission('pm.requests.create')) {
            return redirect()->route('requests.create', ['asset_id' => $run->asset_id]);
        }
        flash_toast('success', $run->asset->name . ' paused.');
        return back();
    }

    public function resume(Request $request, CapacityLog $run)
    {
        $this->checkDepartment($request, $run->asset);
        $this->service->resume($run);
        flash_toast('success', $run->asset->name . ' is running again.');
        return back();
    }

    public function store(Request $request)
    {
        $data = $request->validate(['asset_id' => 'required|exists:pm_assets,id'] + ProductionLogService::rules());
        $asset = Asset::findOrFail($data['asset_id']);
        $this->checkDepartment($request, $asset);
        $log = $this->service->save($asset, $data);
        flash_toast('success', $asset->name . ': ' . ($log->hours_run + 0) . ' h recorded' . ($log->efficiency() !== null ? ', efficiency ' . $log->efficiency() . '%.' : '. Set the rated capacity on the machine to see efficiency.'));
        return back();
    }

    /** Start a process now (or a little earlier today). */
    public function start(Request $request)
    {
        $data = $request->validate(['asset_id' => 'required|exists:pm_assets,id', 'started_at' => 'nullable|date|before_or_equal:now'] + ProductionLogService::jobRules());
        $asset = Asset::findOrFail($data['asset_id']);
        $this->checkDepartment($request, $asset);
        $this->service->start($asset, $data);
        flash_toast('success', $asset->name . ' started.');
        return back();
    }

    public function stop(Request $request, CapacityLog $run)
    {
        $this->checkDepartment($request, $run->asset);
        $data = $request->validate([
            'output_quantity' => 'required|numeric|min:0',
            'output_unit'     => 'nullable|string|max:20',
            'hours_run'       => 'nullable|numeric|min:0.01|max:9999',
            'stopped_at'      => 'nullable|date|before_or_equal:now',
            'stop_reason'     => 'required|in:' . implode(',', array_keys(CapacityLog::STOP_REASONS)),
            'labour_count'    => 'nullable|integer|min:0|max:500',
            'remarks'         => 'nullable|string|max:255',
        ]);
        $log = $this->service->stop($run, $data);
        return $this->stopped($request, $run, $log);
    }

    /** What it made in this time, and on to a repair request when the machine is broken. */
    protected function stopped(Request $request, CapacityLog $run, CapacityLog $log)
    {
        flash_toast('success', $run->asset->name . ' stopped. ' . ($log->hours_run + 0) . ' h, ' . $log->outputText() . ($log->efficiency() !== null ? ', efficiency ' . $log->efficiency() . '%.' : '.'));
        if ($log->stop_reason === 'breakdown' && $request->user()->hasPermission('pm.requests.create')) {
            return redirect()->route('requests.create', ['asset_id' => $run->asset_id]);
        }
        return back();
    }

    public function edit(Request $request, CapacityLog $run)
    {
        abort_if($run->is_running, 404);
        $this->checkDepartment($request, $run->asset);
        return view('production.edit', ['log' => $run] + $this->formData($request));
    }

    public function update(Request $request, CapacityLog $run)
    {
        abort_if($run->is_running, 404);
        $this->checkDepartment($request, $run->asset);
        $data = $request->validate(['asset_id' => 'required|exists:pm_assets,id'] + ProductionLogService::rules());
        $asset = Asset::findOrFail($data['asset_id']);
        $this->checkDepartment($request, $asset);
        $this->service->save($asset, $data, $run);
        flash_toast('success', 'Run corrected.');
        return redirect()->route('production.runs');
    }

    public function destroy(Request $request, CapacityLog $run)
    {
        $this->checkDepartment($request, $run->asset);
        $run->asset->logHistory('run_deleted', 'Running log of ' . show_date($run->log_date) . ' deleted: '
            . ($run->hours_run + 0) . ' h, output ' . ($run->output_quantity + 0) . ' ' . $run->unit);
        $run->delete();
        flash_toast('success', 'Run deleted.');
        return back();
    }

    protected function checkDepartment(Request $request, Asset $asset): void
    {
        $limit = $request->user()->departmentLimit();
        abort_if($limit !== null && $asset->department_id !== $limit, 403, 'This machine belongs to another department.');
    }

    protected function formData(Request $request): array
    {
        $limit = $request->user()->departmentLimit();
        return [
            'assets' => Asset::with('department')->where('status', '!=', 'decommissioned')->when($limit !== null, fn ($q) => $q->where('department_id', $limit))->orderBy('asset_code')->get(),
            'processes' => Process::with('department')->where('is_active', true)->when($limit !== null, fn ($q) => $q->where('department_id', $limit))->orderBy('name')->get(),
            'users'  => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
