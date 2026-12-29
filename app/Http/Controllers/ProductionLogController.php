<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\Department;
use App\Models\Process;
use App\Models\Shift;
use App\Models\User;
use App\Services\EfficiencyService;
use App\Services\ProductionLogService;
use Illuminate\Http\Request;

/** Machine running log: start, stop and output of every run, with efficiency. */
class ProductionLogController extends Controller
{
    public function __construct(protected ProductionLogService $service)
    {
    }

    public function index(Request $request, EfficiencyService $efficiency)
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $limit = $request->user()->departmentLimit();
        $f = [
            'from'          => $request->input('from') ?: now()->startOfMonth()->toDateString(),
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
        $page = CapacityLog::with(['asset.department', 'process', 'shift', 'operator'])->whereIn('id', $all->pluck('id')->unique())
            ->when($request->shift_id, fn ($q, $v) => $q->where('shift_id', $v))
            ->latest('log_date')->latest('id')->paginate(30)->withQueryString();

        return view('production.index', [
            'running'     => CapacityLog::with(['asset.department', 'process', 'operator'])->where('is_running', true)
                ->when($limit !== null, fn ($q) => $q->whereHas('asset', fn ($a) => $a->where('department_id', $limit)))
                ->when($f['department_id'], fn ($q, $v) => $q->whereHas('asset', fn ($a) => $a->where('department_id', $v)))->orderBy('started_at')->get()
                // The ones that should be finished first
                ->sortByDesc(fn ($r) => $r->capacity_hours > 0 ? $r->started_at->diffInMinutes(now()) / $r->capacity_hours : 0)->values(),
            'logs'        => $page,
            'summary'     => $efficiency->measure($all, (float) $efficiency->downtime($f)->sum('downtime_hours')),
            'f'           => $f,
            'locked'      => $limit !== null,
            'log'         => new CapacityLog(['log_date' => today()]),
            'departments' => Department::orderBy('name')->get(),
        ] + $this->formData($request));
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
            'stopped_at'      => 'nullable|date|before_or_equal:now',
            'stop_reason'     => 'required|in:' . implode(',', array_keys(CapacityLog::STOP_REASONS)),
            'remarks'         => 'nullable|string|max:255',
        ]);
        $log = $this->service->stop($run, $data);
        flash_toast('success', $run->asset->name . ' stopped after ' . ($log->hours_run + 0) . ' h.' . ($log->efficiency() !== null ? ' Efficiency ' . $log->efficiency() . '%.' : ''));

        if ($data['stop_reason'] === 'breakdown' && $request->user()->hasPermission('pm.requests.create')) {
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
        return redirect()->route('production.index');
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
            'shifts' => Shift::where('is_active', true)->get(),
            'users'  => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
