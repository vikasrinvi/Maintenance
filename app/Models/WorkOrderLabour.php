<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderLabour extends Model
{
    protected $table = 'pm_work_order_labour';
    protected $guarded = ['id'];
    protected $casts = ['work_date' => 'date'];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** Who worked: a person with a login, or helpers by name */
    public function getWhoAttribute(): string
    {
        return $this->name ?: ($this->user?->name ?? '-');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
