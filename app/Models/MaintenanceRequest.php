<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasHistory;
use App\Models\Concerns\BelongsToEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaintenanceRequest extends Model
{
    use BelongsToEntity, SoftDeletes, HasAttachments, HasHistory;

    protected $table = 'pm_requests';
    protected $guarded = ['id'];
    protected $attributes = ['subject_type' => 'machine'];
    protected $casts = [
        'request_date'          => 'datetime',
        'machine_stopped'       => 'boolean',
        'production_affected'   => 'boolean',
        'is_emergency'          => 'boolean',
        'stage_changed_at'      => 'datetime',
        'emergency_reviewed'    => 'boolean',
        'emergency_approved_at' => 'datetime',
        'closed_at'             => 'datetime',
    ];

    public const TYPES = [
        'breakdown'   => 'Breakdown',
        'corrective'  => 'Corrective Maintenance',
        'preventive'  => 'Preventive Maintenance',
        'improvement' => 'Improvement',
        'inspection'  => 'Inspection',
        'replacement' => 'Replacement',
        'electrical'  => 'Electrical',
        'mechanical'  => 'Mechanical',
        'utility'     => 'Utility Maintenance',
    ];

    /** What the request is for. Everything except "machine" needs a subject instead of a machine. */
    public const SUBJECTS = [
        'machine'    => 'Machine',
        'building'   => 'Building / Civil',
        'electrical' => 'Electrical / Lighting',
        'plumbing'   => 'Plumbing / Water',
        'it'         => 'Computer / Network',
        'vehicle'    => 'Vehicle',
        'furniture'  => 'Furniture / Carpentry',
        'safety'     => 'Safety / Fire',
        'other'      => 'Other',
    ];

    public const PRIORITIES = [
        'critical' => 'Critical',
        'high'     => 'High',
        'medium'   => 'Medium',
        'low'      => 'Low',
    ];

    public const STATUSES = [
        'draft'              => 'Draft',
        'submitted'          => 'Submitted',
        'inspection_pending' => 'Inspection Pending',
        'assessment_pending' => 'Technical Assessment Pending',
        'approval_pending'   => 'Budget Approval Pending',
        'sent_back'          => 'Sent Back for Clarification',
        'approved'           => 'Approved',
        'rejected'           => 'Rejected',
        'work_order_created' => 'Work Order Created',
        'in_progress'        => 'In Progress',
        'verification_pending' => 'Verification Pending',
        'closed'             => 'Closed',
        'cancelled'          => 'Cancelled',
    ];

    /** Any one of these permissions shows requests of all departments. */
    public const SEE_ALL = ['pm.requests.view_all', 'pm.requests.manage', 'pm.requests.inspect', 'pm.requests.assess', 'pm.requests.approve', 'pm.workorders.view', 'pm.reports.view'];

    protected static function booted(): void
    {
        static::saving(function (self $request) {
            if ($request->isDirty('status')) {
                $request->stage_changed_at = now();
            }
        });
    }

    // ---------------------------------------------------------------- Who may see it

    public function scopeVisibleTo($query, User $user)
    {
        if ($user->seesAllRequests()) {
            return $query;
        }
        return $query->where(function ($q) use ($user) {
            $q->where('requested_by', $user->id);
            if ($user->departmentLimit()) {
                $q->orWhere('department_id', $user->department_id);
            }
        });
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->seesAllRequests()
            || $this->requested_by === $user->id
            || ($user->departmentLimit() && $this->department_id === $user->department_id);
    }

    /** Files of the request itself plus those of its inspections, assessments and work orders. */
    public function allAttachments(): \Illuminate\Support\Collection
    {
        $this->loadMissing(['attachments.uploader', 'inspections.attachments.uploader', 'assessments.attachments.uploader', 'workOrders.attachments.uploader']);
        $withStage = fn ($files, $stage) => $files->each(fn ($f) => $f->stage ??= $stage);

        return $withStage($this->attachments, 'raised')->toBase()
            ->concat($this->inspections->flatMap(fn ($i) => $withStage($i->attachments, 'inspection')))
            ->concat($this->assessments->flatMap(fn ($a) => $withStage($a->attachments, 'assessment')))
            ->concat($this->workOrders->flatMap(fn ($w) => $withStage($w->attachments, 'repair')))
            ->sortBy('id')->values();
    }

    // ---------------------------------------------------------------- Relations

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'request_id')->latest('held_at');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withDefault(function ($asset, $record) {
            // Work that is not for a machine still has a name, so lists and reports need no special case
            $asset->forceFill([
                'name'       => $record->subject ?: 'General work',
                'asset_code' => MaintenanceRequest::SUBJECTS[$record->subject_type] ?? 'Other',
                'location'   => $record->location,
            ]);
        });
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'component_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function problemCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'problem_category_id');
    }

    public function emergencyApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emergency_approved_by');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(RequestInspection::class, 'request_id')->latest('id');
    }

    public function latestInspection(): HasOne
    {
        return $this->hasOne(RequestInspection::class, 'request_id')->latestOfMany();
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(TechnicalAssessment::class, 'request_id')->latest('id');
    }

    public function latestAssessment(): HasOne
    {
        return $this->hasOne(TechnicalAssessment::class, 'request_id')->latestOfMany();
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'request_id')->latest('id');
    }

    public function workOrder(): HasOne
    {
        return $this->hasOne(WorkOrder::class, 'request_id')->latestOfMany();
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'request_id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'request_id');
    }

    // ---------------------------------------------------------------- Helpers

    public function isOpen(): bool
    {
        return !in_array($this->status, ['closed', 'cancelled', 'rejected']);
    }

    public function canBeResubmittedBy(User $user): bool
    {
        return $this->status === 'sent_back'
            && ($this->requested_by === $user->id || $user->hasAnyPermission(['pm.requests.assess', 'pm.requests.manage']));
    }

    public function canBeEditedBy(User $user): bool
    {
        return in_array($this->status, ['draft', 'submitted', 'sent_back'])
            && ($this->requested_by === $user->id || $user->hasPermission('pm.requests.manage'));
    }
}
