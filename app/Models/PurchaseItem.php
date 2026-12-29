<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    protected $table = 'pm_purchase_items';
    protected $guarded = ['id'];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function spare(): BelongsTo
    {
        return $this->belongsTo(Spare::class);
    }

    public function getLeftAttribute(): float
    {
        return max(0, (float) $this->quantity - (float) $this->received_qty);
    }
}
