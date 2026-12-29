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
    ];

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
        return match (class_basename($this->attachable_type)) {
            'MaintenanceRequest'                       => (bool) $owner?->isVisibleTo($user),
            'RequestInspection', 'TechnicalAssessment' => (bool) $owner?->request?->isVisibleTo($user),
            'WorkOrder'       => $user->hasPermission('pm.workorders.view') || (bool) $owner?->request?->isVisibleTo($user),
            'Asset', 'Spare'  => $user->hasPermission('pm.assets.view'),
            'PmLog'           => $user->hasPermission('pm.pm.view'),
            'SafetyPermit'    => $user->hasPermission('pm.safety.view'),
            'DailyLog'        => $user->hasPermission('pm.logs.view'),
            'AmcContract'     => $user->hasPermission('pm.amc.view'),
            'Purchase', 'PurchaseQuote' => $user->hasPermission('pm.purchase.view') && $owner,
            'Meeting'         => $user->hasPermission('pm.meetings.view') && $owner,
            'Compliance', 'ComplianceRecord', 'Calibration', 'CalibrationRecord' => $user->hasPermission('pm.compliance.view'),
            default           => $user->isSuperAdmin(),
        };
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
