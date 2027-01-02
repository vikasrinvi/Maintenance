<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssessmentRequest;
use App\Http\Requests\InspectionRequest;
use App\Http\Requests\MaintenanceRequestFormRequest;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Spare;
use App\Models\Vendor;
use App\Services\ApprovalWorkflowService;
use App\Services\AttachmentService;
use App\Services\MaintenanceRequestService;
use App\Services\FactoryWorkService;
use App\Services\RequestTrackingService;
use App\Services\WorkOrderService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class MaintenanceRequestController extends Controller
{
    public function __construct(
        protected MaintenanceRequestService $requests,
        protected ApprovalWorkflowService $workflow
    ) {
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $query = MaintenanceRequest::with(['asset', 'requester', 'department', 'workOrder.technician'])
            ->when($request->q, fn ($q, $v) => $q->where(fn ($s) => $s->where('request_no', 'like', "%$v%")->orWhere('problem_description', 'like', "%$v%")->orWhere('subject', 'like', "%$v%")))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->subject_type, fn ($q, $v) => $v === 'general' ? $q->where('subject_type', '!=', 'machine') : $q->where('subject_type', $v))
            ->when($request->stage, fn ($q, $v) => $q->whereIn('status', explode(',', $v)))
            ->when($request->open, fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled', 'rejected']))
            ->when($request->priority, fn ($q, $v) => $q->where('priority', $v))
            ->when($request->request_type, fn ($q, $v) => $q->where('request_type', $v))
            ->when($request->department_id, fn ($q, $v) => $q->where('department_id', $v))
            ->when($request->asset_id, fn ($q, $v) => $q->where('asset_id', $v))
            ->when($request->from, fn ($q, $v) => $q->whereDate('request_date', '>=', $v))
            ->when($request->to, fn ($q, $v) => $q->whereDate('request_date', '<=', $v))
            ->when($request->mine, fn ($q) => $q->where('requested_by', $user->id));

        // Employees see their own requests, department heads their department, the maintenance team everything
        $query->visibleTo($user);

        $requests = $query->orderByRaw("status IN ('closed','cancelled','rejected')")->orderByRaw("FIELD(priority,'critical','high','medium','low')")->latest('request_date')->paginate(20)->withQueryString();

        return view('requests.index', [
            'requests'    => $requests,
            'departments' => Department::forLists()->get(),
        ]);
    }

    public function create(Request $request)
    {
        return view('requests.form', [
            'maintenanceRequest' => new MaintenanceRequest(['subject_type' => isset(MaintenanceRequest::SUBJECTS[$request->subject_type]) ? $request->subject_type : 'machine', 'asset_id' => $request->asset_id,
                'subject' => str((string) $request->query('subject'))->limit(150, ''), 'location' => str((string) $request->query('location'))->limit(150, ''), 'problem_description' => $request->query('problem'), 'entity_id' => $request->query('entity_id'), 'priority' => 'medium', 'request_type' => 'breakdown']),
        ] + $this->formData());
    }

    public function store(MaintenanceRequestFormRequest $request)
    {
        $mr = $this->requests->create(Arr::except($request->validated(), ['attachments', 'doc_type']), $request->file('attachments'), $request->input('doc_type'));
        flash_toast('success', 'Request ' . $mr->request_no . ' submitted. Inspector has been notified.');
        return redirect()->route('requests.show', $mr);
    }

    public function show(MaintenanceRequest $maintenanceRequest)
    {
        abort_unless($maintenanceRequest->isVisibleTo(auth()->user()), 403, 'You do not have permission to view this request.');

        $maintenanceRequest->load(['asset', 'component', 'department', 'requester', 'problemCategory', 'emergencyApprover',
            'inspections.inspector', 'inspections.attachments', 'assessments.assessor', 'assessments.vendor', 'assessments.spares.spare', 'assessments.attachments',
            'approvals.approver', 'workOrders.technician', 'attachments.uploader', 'history.user', 'purchases', 'meetings']);

        return view('requests.show', [
            'r'       => $maintenanceRequest,
            'stages'  => RequestTrackingService::stages($maintenanceRequest),
            'work'    => $maintenanceRequest->isOpen() && $maintenanceRequest->asset?->exists ? app(FactoryWorkService::class)->machine($maintenanceRequest->asset) : null,
            'files'   => $maintenanceRequest->allAttachments(),
            'spares'  => Spare::where('is_active', true)->orderBy('name')->get(),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function edit(MaintenanceRequest $maintenanceRequest)
    {
        abort_unless($maintenanceRequest->canBeEditedBy(auth()->user()), 403, 'This request can no longer be edited.');
        return view('requests.form', ['maintenanceRequest' => $maintenanceRequest] + $this->formData());
    }

    public function update(MaintenanceRequestFormRequest $request, MaintenanceRequest $maintenanceRequest)
    {
        abort_unless($maintenanceRequest->canBeEditedBy(auth()->user()), 403, 'This request can no longer be edited.');
        $this->requests->update($maintenanceRequest, Arr::except($request->validated(), ['attachments', 'doc_type']), $request->file('attachments'), $request->input('doc_type'));
        flash_toast('success', 'Request updated.');
        return redirect()->route('requests.show', $maintenanceRequest);
    }

    // ------------------------------------------------------------ Workflow actions

    public function storeInspection(InspectionRequest $request, MaintenanceRequest $maintenanceRequest)
    {
        $this->workflow->recordInspection($maintenanceRequest, Arr::except($request->validated(), ['attachments', 'doc_type']), $request->file('attachments'), $request->input('doc_type'));
        flash_toast('success', $request->recommendation === 'reject' ? 'Request rejected at inspection.' : 'Inspection recorded. Sent for technical assessment.');
        return redirect()->route('requests.show', $maintenanceRequest);
    }

    public function storeAssessment(AssessmentRequest $request, MaintenanceRequest $maintenanceRequest)
    {
        $data = Arr::except($request->validated(), ['attachments', 'doc_type']);
        $spares = $data['spares'] ?? [];
        unset($data['spares']);

        $this->workflow->recordAssessment($maintenanceRequest, $data, $spares, $request->file('attachments'), $request->input('doc_type'));
        flash_toast('success', 'Technical assessment saved. Sent for budget approval.');
        return redirect()->route('requests.show', $maintenanceRequest);
    }

    public function storeApproval(Request $request, MaintenanceRequest $maintenanceRequest)
    {
        $data = $request->validate([
            'action'        => 'required|in:approved,rejected,sent_back',
            'approved_cost' => 'nullable|numeric|min:0',
            'remarks'       => 'required|string|min:3|max:2000',
        ] + AttachmentService::stepRules());

        DB::transaction(function () use ($request, $maintenanceRequest, $data) {
            $this->workflow->decide($maintenanceRequest, $data['action'], $data['remarks'], isset($data['approved_cost']) ? (float) $data['approved_cost'] : null);
            AttachmentService::storeStep($maintenanceRequest, $request, 'approval');
        });

        flash_toast('success', match ($data['action']) {
            'approved'  => 'Request approved and work order generated.',
            'rejected'  => 'Request rejected.',
            'sent_back' => 'Request sent back for clarification.',
        });
        return redirect()->route('requests.show', $maintenanceRequest);
    }

    public function emergency(Request $request, MaintenanceRequest $maintenanceRequest)
    {
        $data = $request->validate(['emergency_reason' => 'required|string|min:10|max:2000'] + AttachmentService::stepRules());
        $this->workflow->emergencyApprove($maintenanceRequest, $data['emergency_reason']);
        AttachmentService::storeStep($maintenanceRequest, $request, 'approval');
        flash_toast('warning', 'Emergency work order generated. A retrospective review is required.');
        return redirect()->route('requests.show', $maintenanceRequest);
    }

    public function emergencyReview(Request $request, MaintenanceRequest $maintenanceRequest)
    {
        $data = $request->validate(['remarks' => 'required|string|min:3|max:2000'] + AttachmentService::stepRules());
        $this->workflow->emergencyReview($maintenanceRequest, $data['remarks']);
        AttachmentService::storeStep($maintenanceRequest, $request, 'approval');
        flash_toast('success', 'Emergency review recorded.');
        return back();
    }

    public function resubmit(Request $request, MaintenanceRequest $maintenanceRequest)
    {
        abort_unless($maintenanceRequest->canBeResubmittedBy($request->user()), 403, 'Only the requester or the technical expert can re-submit this request.');
        $data = $request->validate(['remarks' => 'required|string|min:3|max:2000'] + AttachmentService::stepRules());
        $this->requests->resubmit($maintenanceRequest, $data['remarks']);
        AttachmentService::storeStep($maintenanceRequest, $request, 'approval');
        flash_toast('success', 'Request re-submitted for approval.');
        return back();
    }

    public function cancel(Request $request, MaintenanceRequest $maintenanceRequest)
    {
        $user = $request->user();
        abort_unless($maintenanceRequest->isOpen() && ($maintenanceRequest->requested_by === $user->id || $user->hasPermission('pm.requests.manage')), 403);
        if ($maintenanceRequest->workOrders()->whereNotIn('status', ['cancelled'])->exists()) {
            flash_toast('error', 'Cancel the work order first.');
            return back();
        }
        $data = $request->validate(['reason' => 'required|string|min:3|max:1000'] + AttachmentService::stepRules());
        $stage = RequestTrackingService::stageFor($maintenanceRequest->status);
        $this->requests->cancel($maintenanceRequest, $data['reason']);
        AttachmentService::storeStep($maintenanceRequest, $request, $stage);
        flash_toast('success', 'Request cancelled.');
        return back();
    }

    /** Anyone who can see the request may add a remark or a file at any step, also after it is closed (late bills). */
    public function storeNote(Request $request, MaintenanceRequest $maintenanceRequest)
    {
        abort_unless($maintenanceRequest->isVisibleTo($request->user()), 403);
        $data = $request->validate(['note' => 'nullable|required_without:attachments|string|max:2000'] + AttachmentService::stepRules());
        $count = count($request->file('attachments', []));

        AttachmentService::storeStep($maintenanceRequest, $request, RequestTrackingService::stageFor($maintenanceRequest->status));
        $maintenanceRequest->logHistory('note', trim(($data['note'] ?? '') . ($count ? ' [' . $count . ' file(s) added]' : '')));
        if ($maintenanceRequest->requested_by !== $request->user()->id) {
            \App\Services\NotificationService::notifyUser($maintenanceRequest->requested_by, 'request_note',
                'New remark on ' . $maintenanceRequest->request_no, \Illuminate\Support\Str::limit($data['note'] ?? 'File added', 150), route('requests.show', $maintenanceRequest));
        }
        flash_toast('success', 'Added to the request.');
        return back();
    }

    /** New work order for an approved request whose earlier work order was cancelled. */
    public function recreateWorkOrder(MaintenanceRequest $maintenanceRequest, WorkOrderService $workOrders)
    {
        $workOrder = DB::transaction(function () use ($maintenanceRequest, $workOrders) {
            $locked = MaintenanceRequest::whereKey($maintenanceRequest->id)->lockForUpdate()->first();
            abort_unless($locked->status === 'approved' && $locked->workOrders()->where('status', '!=', 'cancelled')->doesntExist(), 422, 'This request already has a work order.');
            return $workOrders->createFromRequest($locked, $locked->is_emergency ? 'emergency' : 'request');
        });
        flash_toast('success', 'Work order ' . $workOrder->wo_no . ' created.');
        return back();
    }

    protected function formData(): array
    {
        return [
            'assets'      => Asset::whereNotIn('status', ['decommissioned'])->orderBy('asset_code')->get(['id', 'asset_code', 'name', 'department_id', 'parent_id']),
            'companies'   => app(\App\Services\EntityContext::class)->options(),
            'departments' => Department::forLists()->get(),
            'problems'    => Category::ofType('problem')->get(),
        ];
    }
}
