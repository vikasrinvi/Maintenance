<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Minutes of a meeting (MOM). */
class Meeting extends Model
{
    use BelongsToEntity, HasAttachments, HasHistory;

    protected $table = 'pm_meetings';
    protected $guarded = ['id'];
    protected $casts = ['held_at' => 'datetime', 'next_on' => 'date'];

    public const KINDS = ['repair' => 'Repair or breakdown', 'amc' => 'AMC / service contract', 'supplier' => 'Meeting with a party or supplier', 'machine' => 'New machine purchase', 'department' => 'Department meeting', 'other' => 'Other'];

    /** Where a meeting can be written from: word in the address => [model, kind] */
    public const FROM = ['request_id' => [MaintenanceRequest::class, 'repair'], 'work_order_id' => [WorkOrder::class, 'repair'], 'amc_id' => [AmcContract::class, 'amc'], 'purchase_id' => [Purchase::class, 'machine'], 'vendor_id' => [Vendor::class, 'supplier'], 'asset_id' => [Asset::class, 'repair']];

    /** People of one department see the meetings of their department, of its machines, and the ones they wrote. */
    public function scopeVisibleTo($query, User $user)
    {
        $limit = $user->departmentLimit();
        return $limit === null ? $query : $query->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('department_id', $limit)
            ->orWhereHas('assets', fn ($a) => $a->where('department_id', $limit)));
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->departmentLimit() === null || static::whereKey($this->id)->visibleTo($user)->exists();
    }

    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'pm_meeting_assets')->orderBy('name');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'request_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(MeetingAction::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function amc(): BelongsTo
    {
        return $this->belongsTo(AmcContract::class, 'amc_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
