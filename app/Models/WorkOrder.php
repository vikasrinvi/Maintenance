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

class WorkOrder extends Model
{
    use BelongsToEntity, SoftDeletes, HasAttachments, HasHistory;

    protected $table = 'pm_work_orders';
    protected $guarded = ['id'];
    protected $attributes = ['subject_type' => 'machine'];
    protected $casts = [
        'planned_start'   => 'date',
        'planned_end'     => 'date',
        'actual_start'    => 'datetime',
        'actual_end'      => 'datetime',
        'verified_at'     => 'datetime',
        'closed_at'       => 'datetime',
        'permit_required' => 'boolean',
    ];

    public const STATUSES = [
        'open'                 => 'Open',
        'assigned'             => 'Assigned',
        'in_progress'          => 'In Progress',
        'on_hold'              => 'On Hold',
        'completed'            => 'Completed',
        'verification_pending' => 'Verification Pending',
        'closed'               => 'Closed',
        'cancelled'            => 'Cancelled',
    ];

    /** Step of the request a file belongs to when it is added now. */
    public function fileStage(): string
    {
        return match ($this->status) {
            'open', 'assigned'                  => 'assignment',
            'verification_pending', 'completed' => 'verification',
            'closed'                            => 'closed',
            default                             => 'repair',
        };
    }

    // ---------------------------------------------------------------- Relations

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'request_id');
    }

    public function holds(): HasMany
    {
        return $this->hasMany(WorkOrderHold::class)->latest('started_at');
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class)->latest('held_at');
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

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(WorkOrderTask::class);
    }

    public function labour(): HasMany
    {
        return $this->hasMany(WorkOrderLabour::class)->latest('work_date');
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(WorkOrderVerification::class)->latest('id');
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class)->latest('id');
    }

    public function permits(): HasMany
    {
        return $this->hasMany(SafetyPermit::class);
    }

    public function pmSchedule(): HasOne
    {
        return $this->hasOne(PmSchedule::class);
    }

    public function pmLog(): HasOne
    {
        return $this->hasOne(PmLog::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function vendorServices(): HasMany
    {
        return $this->hasMany(VendorService::class);
    }

    // ---------------------------------------------------------------- Helpers

    public function isOpen(): bool
    {
        return !in_array($this->status, ['closed', 'cancelled']);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->planned_end && $this->planned_end->isPast();
    }

    /** Cost of spares consumed = issued - returned, valued at unit cost. */
    public function partsCost(): float
    {
        $issued   = $this->stockTransactions->where('type', 'issue')->sum(fn ($t) => $t->quantity * $t->unit_cost);
        $returned = $this->stockTransactions->where('type', 'return')->sum(fn ($t) => $t->quantity * $t->unit_cost);
        return round($issued - $returned, 2);
    }

    public function labourCost(): float
    {
        return round($this->labour->sum(fn ($l) => $l->hours * $l->people * $l->rate), 2);
    }

    /** Permit is required and at least one permit is not yet closed/cancelled. */
    public function hasOpenPermit(): bool
    {
        return $this->permits->whereIn('status', ['draft', 'issued', 'active'])->isNotEmpty();
    }
}
