<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

class Attachment extends Model
{
    protected $table = 'pm_attachments';
    protected $guarded = ['id'];

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getUrlAttribute(): string
    {
        return route('attachments.view', $this);
    }

    public const TYPES = [
        'photo'     => 'Photo',
        'bill'      => 'Bill / Invoice',
        'quotation' => 'Quotation',
        'report'    => 'Report',
        'document'  => 'Document',
        'certificate' => 'Certificate',
        'manual'    => 'Machine manual',
        'drawing'   => 'Drawing',
        'contract'  => 'Contract',
    ];

    /**
     * Everything that can have papers, and who may see and add them: address name => [model, see, add].
     * Used by the "Papers and photos" box (partials/files) on every page.
     */
    public const OWNERS = [
        'machine'     => [Asset::class, 'pm.assets.view', 'pm.assets.edit|pm.workorders.execute|pm.production.manage'],
        'request'     => [MaintenanceRequest::class, 'pm.requests.view', 'pm.requests.view'],
        'repair'      => [WorkOrder::class, 'pm.workorders.view', 'pm.workorders.execute|pm.workorders.assign|pm.workorders.verify'],
        'spare'       => [Spare::class, 'pm.stock.view', 'pm.stock.manage|pm.stock.receive'],
        'tool'        => [Tool::class, 'pm.tools.view', 'pm.tools.manage'],
        'supplier'    => [Vendor::class, 'pm.amc.view', 'pm.vendors.manage|pm.amc.manage|pm.purchase.manage'],
        'contract'    => [AmcContract::class, 'pm.amc.view', 'pm.amc.manage'],
        'purchase'    => [Purchase::class, 'pm.purchase.view|pm.purchase.ask', 'pm.purchase.manage|pm.purchase.ask|pm.purchase.approve'],
        'meeting'     => [Meeting::class, 'pm.meetings.view', 'pm.meetings.manage'],
        'permit'      => [SafetyPermit::class, 'pm.safety.view', 'pm.safety.manage|pm.safety.approve'],
        'inspection'  => [Compliance::class, 'pm.compliance.view', 'pm.compliance.manage'],
        'calibration' => [Calibration::class, 'pm.compliance.view', 'pm.compliance.manage'],
        'service'     => [PmLog::class, 'pm.pm.view', 'pm.pm.execute|pm.pm.manage'],
        'plan'        => [PmPlan::class, 'pm.pm.view', 'pm.pm.manage|pm.pm.execute'],
        'register'    => [Register::class, 'pm.logs.view', 'pm.logs.manage'],
        'reading'     => [DailyLog::class, 'pm.logs.view', 'pm.logs.manage'],
    ];

    public static function ownerKey(Model|string $model): ?string
    {
        $class = is_string($model) ? $model : $model::class;
        foreach (self::OWNERS as $key => [$owner]) {
            if ($owner === $class) {
                return $key;
            }
        }
        return null;
    }

    /** May this person add papers here? */
    public static function mayAdd(Model $model, User $user): bool
    {
        $key = self::ownerKey($model);
        if (!$key || !$user->hasAnyPermission(explode('|', self::OWNERS[$key][2]))) {
            return false;
        }
        return !method_exists($model, 'isVisibleTo') || $model->isVisibleTo($user);
    }

    public function storage()
    {
        return Storage::disk($this->disk ?: 'public');
    }

    /** Can be shown inside the browser instead of downloaded. */
    public function getOpensInBrowserAttribute(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf']);
    }

    public function isVisibleTo(User $user): bool
    {
        if ($this->uploaded_by === $user->id) {
            return true;
        }
        $owner = $this->attachable;
        // Papers of a step belong to the page of the whole
        $owner = match (class_basename($this->attachable_type)) {
            'RequestInspection', 'TechnicalAssessment' => $owner?->request,
            'PurchaseQuote'     => $owner?->purchase,
            'ComplianceRecord'  => $owner?->compliance,
            'CalibrationRecord' => $owner?->calibration,
            default             => $owner,
        };
        if (!$owner) {
            return false; // gone, or of another company
        }
        if ($owner instanceof WorkOrder) {
            return $user->hasPermission('pm.workorders.view') || (bool) $owner->request?->isVisibleTo($user);
        }
        if ($owner instanceof Register && !Register::companyFits($this->stage)) {
            return false;
        }
        $key = self::ownerKey($owner);
        if (!$key || !$user->hasAnyPermission(explode('|', self::OWNERS[$key][1]))) {
            return $user->isSuperAdmin();
        }
        return !method_exists($owner, 'isVisibleTo') || $owner->isVisibleTo($user);
    }

    public function getIsImageAttribute(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function getHumanSizeAttribute(): string
    {
        $bytes = $this->file_size;
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        return round($bytes / 1024, 1) . ' KB';
    }
}
