<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\Purchase;
use App\Models\Vendor;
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
        return view('meetings.index', [
            'meetings' => Meeting::with(['actions', 'purchase', 'amc', 'vendor'])->when($request->kind, fn ($q, $v) => $q->where('kind', $v))
                ->when($request->q, fn ($q, $v) => $q->where(fn ($s) => $s->where('title', 'like', "%$v%")->orWhere('meeting_no', 'like', "%$v%")))->latest('held_at')->paginate(20)->withQueryString(),
            'todo' => MeetingAction::with('meeting')->whereHas('meeting')->whereNull('done_at')->orderByRaw('due_date IS NULL')->orderBy('due_date')->limit(20)->get(),
        ]);
    }

    public function create(Request $request)
    {
        $purchase = $request->purchase_id ? Purchase::find($request->purchase_id) : null;
        $amc = $request->amc_id ? AmcContract::find($request->amc_id) : null;
        return $this->form(new Meeting([
            'kind' => $purchase ? 'machine' : ($amc ? 'amc' : (isset(Meeting::KINDS[$request->kind]) ? $request->kind : 'machine')), 'held_at' => now(), 'purchase_id' => $purchase?->id, 'amc_id' => $amc?->id, 'vendor_id' => $amc?->vendor_id ?? $purchase?->vendor_id,
            'title' => $purchase?->title ?? $amc?->name, 'people' => auth()->user()->name, 'entity_id' => $purchase?->entity_id,
        ]));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $meeting = DB::transaction(function () use ($data, $request) {
            $meeting = Meeting::create($data['meeting'] + ['meeting_no' => DocumentNumberService::next('meeting'), 'created_by' => auth()->id()]);
            $this->saveActions($meeting, $data['actions']);
            $meeting->logHistory('created', 'Meeting notes written');
            return $meeting;
        });
        AttachmentService::storeMany($meeting, $request->file('attachments'), 'document');
        flash_toast('success', 'Meeting notes saved.');
        return redirect()->route('meetings.show', $meeting);
    }

    public function show(Meeting $meeting)
    {
        return view('meetings.show', ['m' => $meeting->load(['actions', 'purchase', 'amc', 'vendor', 'entity', 'creator', 'attachments'])]);
    }

    public function print(Meeting $meeting)
    {
        return view('meetings.print', ['m' => $meeting->load(['actions', 'purchase', 'amc', 'vendor', 'entity', 'creator'])]);
    }

    public function edit(Meeting $meeting)
    {
        return $this->form($meeting->load('actions'));
    }

    public function update(Request $request, Meeting $meeting)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($meeting, $data) {
            $meeting->update($data['meeting']);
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
        $action->update($action->done_at ? ['done_at' => null, 'done_by' => null] : ['done_at' => now(), 'done_by' => auth()->id()]);
        return back();
    }

    protected function form(Meeting $meeting)
    {
        return view('meetings.form', [
            'm' => $meeting, 'companies' => app(EntityContext::class)->options(), 'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'purchases' => Purchase::latest('id')->limit(100)->get(['id', 'purchase_no', 'title']), 'contracts' => AmcContract::orderBy('name')->get(['id', 'amc_no', 'name']),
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
            'discussion' => 'nullable|string|max:10000', 'decision' => 'nullable|string|max:5000', 'vendor_id' => 'nullable|exists:pm_vendors,id',
            'purchase_id' => 'nullable|exists:pm_purchases,id', 'amc_id' => 'nullable|exists:pm_amc_contracts,id', 'entity_id' => ['nullable', Rule::in($companies->modelKeys())],
            'actions' => 'nullable|array|max:50', 'actions.*.task' => 'nullable|string|max:250', 'actions.*.person' => 'nullable|string|max:100', 'actions.*.due_date' => 'nullable|date',
        ] + AttachmentService::stepRules(), ['people.required' => 'Please write who was there.']);
        $actions = $data['actions'] ?? [];
        unset($data['actions'], $data['attachments'], $data['doc_type']);
        return ['meeting' => $data, 'actions' => $actions];
    }
}
