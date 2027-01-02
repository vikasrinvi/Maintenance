<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Purchase order for material, from the ERP. Only read here; our own purchases are in Purchase. */
class MaterialOrder extends Model
{
    use BelongsToEntity;

    public $timestamps = false;
    protected $table = 'pm_material_orders';
    protected $guarded = ['id'];
    protected $casts = ['order_date' => 'date', 'delivery_date' => 'date', 'amount' => 'float'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MaterialOrderLine::class);
    }
}
