<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A time in which a repair had to wait, and for what. Without an end it is waiting now. */
class WorkOrderHold extends Model
{
    protected $table = 'pm_work_order_holds';
    protected $guarded = ['id'];
    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public const REASONS = ['part' => 'Spare part', 'supplier' => 'Supplier', 'people' => 'Technician', 'permit' => 'Work permit', 'production' => 'Machine is needed for production', 'other' => 'Something else'];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function spare(): BelongsTo
    {
        return $this->belongsTo(Spare::class);
    }

    public function hours(): float
    {
        return round($this->started_at->diffInMinutes($this->ended_at ?? now()) / 60, 1);
    }
}
