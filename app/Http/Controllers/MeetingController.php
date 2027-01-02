<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\Purchase;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\AttachmentService;
use App\Services\DocumentNumberService;
use App\Services\EntityContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Minutes of meetings (MOM), mostly about new machines and service contracts. */
class MeetingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $request->validate(['asset_id' => 'nullable|integer', 'department_id' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        return view('meetings.index', [
            'meetings' => Meeting::visibleTo($user)->with(['actions', 'assets', 'vendor', 'department'])->withCount('attachments')
                ->when($request->kind, fn ($q, $v) => $q->where('kind', $v))
                ->when($request->asset_id, fn ($q, $v) => $q->whereHas('assets', fn ($a) => $a->whereKey($v)))
                ->when($request->department_id, fn ($q, $v) => $q->where('department_id', $v))
                ->when($request->from, fn ($q, $v) => $q->whereDate('held_at', '>=', $v))->when($request->to, fn ($q, $v) => $q->whereDate('held_at', '<=', $v))
                ->when($request->q, fn ($q, $v) => $q->where(fn ($s) => $s->where('title', 'like', "%$v%")->orWhere('meeting_no', 'like', "%$v%")->orWhere('people', 'like', "%$v%")->orWhere('decision', 'like', "%$v%")
                    ->orWhereHas('assets', fn ($a) => $a->where('name', 'like', "%$v%")->orWhere('asset_code', 'like', "%$v%"))->orWhereHas('vendor', fn ($a) => $a->where('name', 'like', "%$v%"))))
                ->latest('held_at')->paginate(20)->withQueryString(),
            'machine' => $request->asset_id ? Asset::find($request->asset_id) : null,
            'next' => Meeting::visibleTo($user)->whereDate('next_on', '>=', today())->orderBy('next_on')->limit(5)->get(),
            'todo' => MeetingAction::with('meeting')->whereHas('meeting', fn ($q) => $q->visibleTo($user))->whereNull('done_at')->orderByRaw('due_date IS NULL')->orderBy('due_date')->limit(20)->get(),
        ]);
    }

    /** From the menu, or from a repair, contract, purchase, supplier or machine: then everything known is filled in. */
    public function create(Request $request)
    {
        $meeting = new Meeting(['kind' => isset(Meeting::KINDS[$request->kind]) ? $request->kind : 'repair', 'held_at' => now(), 'people' => auth()->user()->name, 'department_id' => $request->user()->departmentLimit() ?: null]);
        foreach (Meeting::FROM as $key => [$class, $kind]) {
            $from = $request->query($key) ? $class::find($request->query($key)) : null;
            if (!$from || (method_exists($from, 'isVisibleTo') && !$from->isVisibleTo($request->user()))) {
                continue;
            }
            $job = $from instanceof WorkOrder ? $from->request : ($from instanceof MaintenanceRequest ? $from : null);
            $meeting->fill([
                'kind' => $kind, $key => $key === 'asset_id' ? null : $from->id,
                'request_id' => $job?->id, 'entity_id' => $from->entity_id, 'department_id' => $from instanceof Vendor || $from instanceof AmcContract ? $meeting->department_id : $from->department_id,
                'vendor_id' => $from instanceof Vendor ? $from->id : $from->vendor_id,
                'title' => $from->title ?? ($from instanceof WorkOrder || $from instanceof MaintenanceRequest ? $from->asset->name . ': ' . str($job?->problem_description ?? $from->description)->limit(90) : $from->name),
            ]);
            unset($meeting->asset_id);
            $machines = match (true) {
                $from instanceof Asset       => [$from->id],
                $from instanceof AmcContract => $from->assets->modelKeys(),
                $from instanceof Purchase    => array_filter([$from->request?->asset_id ?? $from->workOrder?->asset_id]),
                default                      => array_filter([$from->asset_id]),
            };
            break;
        }
        return $this->form($meeting, $machines ?? []);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $meeting = DB::transaction(function () use ($data, $request) {
            $meeting = Meeting::create($data['meeting'] + ['meeting_no' => DocumentNumberService::next('meeting'), 'created_by' => auth()->id()]);
            $meeting->assets()->sync($data['machines']);
            $this->saveActions($meeting, $data['actions']);
            $meeting->logHistory('created', 'Meeting notes written');
            return $meeting;
        });
        AttachmentService::storeMany($meeting, $request->file('attachments'), $request->input('doc_type') ?: 'document');
        flash_toast('success', 'Meeting notes saved.');
        return redirect()->route('meetings.show', $meeting);
    }

    public function show(Meeting $meeting)
    {
        $this->mine($meeting);
        return view('meetings.show', ['m' => $meeting->load(['actions', 'purchase', 'amc', 'vendor', 'entity', 'creator', 'attachments.uploader', 'assets.department', 'department', 'request', 'workOrder', 'history.user'])]);
    }

    public function print(Meeting $meeting)
    {
        $this->mine($meeting);
        return view('meetings.print', ['m' => $meeting->load(['actions', 'purchase', 'amc', 'vendor', 'entity', 'creator', 'assets', 'department'])]);
    }

    public function edit(Meeting $meeting)
    {
        $this->mine($meeting);
        return $this->form($meeting->load('actions'), $meeting->assets->modelKeys());
    }

    public function update(Request $request, Meeting $meeting)
    {
        $this->mine($meeting);
        $data = $this->validated($request);
        DB::transaction(function () use ($meeting, $data) {
            $meeting->update($data['meeting']);
            $meeting->assets()->sync($data['machines']);
            // Finished points stay as they are; open ones are taken from the form
            $meeting->actions()->whereNull('done_at')->delete();
            $this->saveActions($meeting, $data['actions']);
            $meeting->logHistory('updated', 'Meeting notes changed');
        });
        AttachmentService::storeMany($meeting, $request->file('attachments'), 'document');
        flash_toast('success', 'Saved.');
        return redirect()->route('meetings.show', $meeting);
    }

    public function done(MeetingAction $action)
    {
        abort_unless($action->meeting, 404); // other company
        $this->mine($action->meeting);
        $action->update($action->done_at ? ['done_at' => null, 'done_by' => null] : ['done_at' => now(), 'done_by' => auth()->id()]);
        return back();
    }

    protected function mine(Meeting $meeting): void
    {
        abort_unless($meeting->isVisibleTo(auth()->user()), 403, 'These meeting notes belong to another department.');
    }

    protected function form(Meeting $meeting, array $machines = [])
    {
        $limit = auth()->user()->departmentLimit();
        return view('meetings.form', [
            'm' => $meeting, 'picked' => $machines, 'companies' => app(EntityContext::class)->options(), 'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'machines' => Asset::where(fn ($q) => $q->whereIn('id', $machines)->orWhere(fn ($w) => $w->where('status', '!=', 'decommissioned')->when($limit !== null, fn ($x) => $x->where('department_id', $limit))))->orderBy('name')->get(['id', 'asset_code', 'name']),
            'departments' => Department::forLists()->when($limit !== null, fn ($q) => $q->whereKey($limit))->get(['id', 'name']), 'locked' => $limit !== null,
            'purchases' => $limit === null ? Purchase::latest('id')->limit(100)->get(['id', 'purchase_no', 'title']) : collect(), 'contracts' => $limit === null ? AmcContract::orderBy('name')->get(['id', 'amc_no', 'name']) : collect(),
        ]);
    }

    protected function saveActions(Meeting $meeting, array $actions): void
    {
        foreach ($actions as $action) {
            if (trim((string) ($action['task'] ?? '')) !== '') {
                $meeting->actions()->create(['task' => $action['task'], 'person' => $action['person'] ?? null, 'due_date' => $action['due_date'] ?? null]);
            }
        }
    }

    protected function validated(Request $request): array
    {
        $companies = app(EntityContext::class)->options();
        $request->merge(['entity_id' => $request->entity_id ?: app(EntityContext::class)->default()]);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Meeting::KINDS))], 'title' => 'required|string|max:150', 'held_at' => 'required|date', 'place' => 'nullable|string|max:100', 'people' => 'required|string|max:2000',
            'discussion' => 'nullable|string|max:10000', 'decision' => 'nullable|string|max:5000', 'vendor_id' => 'nullable|exists:pm_vendors,id', 'next_on' => 'nullable|date', 'department_id' => 'nullable|exists:pm_departments,id',
            'machines' => 'nullable|array|max:100', 'machines.*' => 'integer', 'request_id' => 'nullable|integer', 'work_order_id' => 'nullable|integer',
            'purchase_id' => 'nullable|exists:pm_purchases,id', 'amc_id' => 'nullable|exists:pm_amc_contracts,id', 'entity_id' => ['nullable', Rule::in($companies->modelKeys())],
            'actions' => 'nullable|array|max:50', 'actions.*.task' => 'nullable|string|max:250', 'actions.*.person' => 'nullable|string|max:100', 'actions.*.due_date' => 'nullable|date',
        ] + AttachmentService::stepRules(), ['people.required' => 'Please write who was there.']);
        $user = $request->user();
        if (($limit = $user->departmentLimit()) !== null) {
            $data['department_id'] = $limit ?: null;
        }
        // Only link what this person may see
        foreach (['request_id' => MaintenanceRequest::class, 'work_order_id' => WorkOrder::class] as $key => $class) {
            $job = !empty($data[$key]) ? $class::find($data[$key]) : null;
            abort_if($job instanceof MaintenanceRequest && !$job->isVisibleTo($user), 403);
            if (array_key_exists($key, $data)) {
                $data[$key] = $job?->id;
            }
        }
        $actions = $data['actions'] ?? [];
        $machines = Asset::whereIn('id', $data['machines'] ?? [])->pluck('id')->all();
        unset($data['actions'], $data['attachments'], $data['doc_type'], $data['machines']);
        return ['meeting' => $data, 'actions' => $actions, 'machines' => $machines];
    }
}
