<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** asked -> (quotes) -> approved -> ordered -> received. Or rejected. */
class Purchase extends Model
{
    use BelongsToEntity, HasAttachments, HasHistory;

    protected $table = 'pm_purchases';
    protected $guarded = ['id'];
    protected $casts = ['needed_by' => 'date', 'approved_at' => 'datetime', 'order_date' => 'date', 'expected_date' => 'date', 'received_at' => 'datetime'];
    protected $attributes = ['status' => 'asked', 'kind' => 'other'];

    public const KINDS = ['tool' => 'Tools', 'spare' => 'Spare parts', 'machine' => 'New machine', 'service' => 'Service or repair', 'other' => 'Other'];

    public const STATUSES = ['asked' => 'Asked', 'quotes' => 'Quotations received', 'approved' => 'Approved', 'ordered' => 'Ordered', 'received' => 'Received', 'rejected' => 'Rejected'];

    /** The steps shown as a line on the page. */
    public const STEPS = ['asked' => 'Asked', 'quotes' => 'Quotations', 'approved' => 'Approved', 'ordered' => 'Ordered', 'received' => 'Received'];

    /** People of one department see their own purchases and the ones they asked for. */
    public function scopeVisibleTo($query, User $user)
    {
        $limit = $user->departmentLimit();
        return $limit === null && $user->hasPermission('pm.purchase.view') ? $query : $query->where(fn ($q) => $q->where('asked_by', $user->id)->when($limit, fn ($w) => $w->orWhere('department_id', $limit)));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function isVisibleTo(User $user): bool
    {
        $limit = $user->departmentLimit();
        if ($this->asked_by === $user->id || ($limit && $this->department_id === $limit)) {
            return true;
        }
        return $limit === null && $user->hasPermission('pm.purchase.view');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(PurchaseQuote::class)->orderBy('amount');
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class)->latest('held_at');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'request_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function isOpen(): bool
    {
        return !in_array($this->status, ['received', 'rejected']);
    }

    /** What has to happen next, in plain words. */
    public function nextStep(): ?string
    {
        return ['asked' => 'Get quotations or approve', 'quotes' => 'Choose a quotation and approve', 'approved' => 'Place the order', 'ordered' => 'Wait for delivery, then receive'][$this->status] ?? null;
    }
}
