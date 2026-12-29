<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\AttachmentService;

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

    protected function check(Attachment $attachment): void
    {
        abort_unless($attachment->isVisibleTo(auth()->user()), 403, 'You do not have permission to open this file.');
        abort_unless($attachment->storage()->exists($attachment->file_path), 404, 'File not found.');
    }

    /**
     * Only the uploader, or a user with the module's manage permission, may delete.
     * Permission is derived from the owning model's class name.
     */
    public function destroy(Attachment $attachment)
    {
        $user = auth()->user();
        $permission = $this->permissionFor($attachment->attachable_type);

        if ($attachment->uploaded_by !== $user->id && !$user->hasPermission($permission)) {
            abort(403, 'You cannot delete this file.');
        }

        AttachmentService::delete($attachment);
        flash_toast('success', 'Attachment removed.');
        return back();
    }

    protected function permissionFor(string $modelClass): string
    {
        return match (class_basename($modelClass)) {
            'Asset'                                               => 'pm.assets.edit',
            'MaintenanceRequest', 'RequestInspection', 'TechnicalAssessment' => 'pm.requests.manage',
            'WorkOrder'                                           => 'pm.workorders.verify',
            'PmLog'                                               => 'pm.pm.manage',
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
