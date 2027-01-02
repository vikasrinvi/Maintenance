<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\MaintenanceRequest;
use App\Models\Register;
use App\Models\WorkOrder;
use App\Services\AttachmentService;
use App\Services\EntityContext;
use App\Services\RequestTrackingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttachmentController extends Controller
{
    public function download(Attachment $attachment)
    {
        $this->check($attachment);
        return $attachment->storage()->download($attachment->file_path, $attachment->file_name);
    }

    /** Opens photos and PDFs in the browser; anything else is downloaded. */
    public function view(Attachment $attachment)
    {
        $this->check($attachment);
        if (!$attachment->opens_in_browser) {
            return $this->download($attachment);
        }
        return $attachment->storage()->response($attachment->file_path, $attachment->file_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Papers can be added to every record at any time, see Attachment::OWNERS. */
    public function store(Request $request, string $owner, int $id)
    {
        abort_unless(isset(Attachment::OWNERS[$owner]), 404);
        $model = (Attachment::OWNERS[$owner][0])::findOrFail($id); // company limit included
        abort_unless(Attachment::mayAdd($model, $request->user()), 403);
        $data = $request->validate(['attachments' => 'required|array|min:1|max:' . AttachmentService::MAX_FILES, 'attachments.*' => AttachmentService::rule(), 'stage' => 'nullable|string|max:40'],
            ['attachments.required' => 'Please choose a file first.']);
        $stage = match (true) {
            $model instanceof MaintenanceRequest => RequestTrackingService::stageFor($model->status),
            $model instanceof WorkOrder          => $model->fileStage(),
            $model instanceof Register           => Register::fileStage(Carbon::parse($request->validate(['stage' => 'required|date'])['stage']), app(EntityContext::class)->default()),
            default                              => null,
        };
        AttachmentService::storeMany($model, $request->file('attachments'), 'document', $stage);
        $count = count($request->file('attachments'));
        if (method_exists($model, 'logHistory')) {
            $model->logHistory('files_added', $count === 1 ? '1 file added' : "{$count} files added");
        }
        flash_toast('success', $count === 1 ? 'File saved.' : "{$count} files saved.");
        return back();
    }

    /** Change the name or the kind. */
    public function update(Request $request, Attachment $attachment)
    {
        $this->mayChange($attachment);
        $attachment->update($request->validate(['title' => 'required|string|max:150', 'category' => ['nullable', Rule::in(array_merge(array_keys(Attachment::TYPES), [$attachment->category]))]], ['title.required' => 'Please write a name.']));
        flash_toast('success', 'Saved.');
        return back();
    }

    protected function check(Attachment $attachment): void
    {
        abort_unless($attachment->isVisibleTo(auth()->user()), 403, 'You do not have permission to open this file.');
        abort_unless($attachment->storage()->exists($attachment->file_path), 404, 'File not found.');
    }

    public function destroy(Attachment $attachment)
    {
        $this->mayChange($attachment);
        AttachmentService::delete($attachment);
        flash_toast('success', 'File removed.');
        return back();
    }

    /** Only the person who added it, or somebody who manages this kind of record. */
    protected function mayChange(Attachment $attachment): void
    {
        $user = auth()->user();
        $own = $attachment->uploaded_by === $user->id;
        abort_unless($own || ($attachment->isVisibleTo($user) && $user->hasPermission($this->permissionFor($attachment->attachable_type))), 403, 'You cannot change this file.');
    }

    protected function permissionFor(string $modelClass): string
    {
        return match (class_basename($modelClass)) {
            'Asset'                                               => 'pm.assets.edit',
            'MaintenanceRequest', 'RequestInspection', 'TechnicalAssessment' => 'pm.requests.manage',
            'WorkOrder'                                           => 'pm.workorders.verify',
            'PmLog', 'PmPlan'                                     => 'pm.pm.manage',
            'Spare'                                               => 'pm.stock.manage',
            'Tool'                                                => 'pm.tools.manage',
            'Vendor'                                              => 'pm.vendors.manage',
            'Register'                                            => 'pm.logs.manage',
            'SafetyPermit'                                        => 'pm.safety.approve',
            'DailyLog'                                            => 'pm.logs.manage',
            'AmcContract'                                         => 'pm.amc.manage',
            'Purchase', 'PurchaseQuote'                           => 'pm.purchase.manage',
            'Meeting'                                             => 'pm.meetings.manage',
            'Compliance', 'ComplianceRecord', 'Calibration', 'CalibrationRecord' => 'pm.compliance.manage',
            default                                               => 'pm.settings.manage',
        };
    }
}
