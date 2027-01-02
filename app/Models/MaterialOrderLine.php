<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialOrderLine extends Model
{
    public $timestamps = false;
    protected $table = 'pm_material_order_lines';
    protected $guarded = ['id'];
    protected $casts = ['quantity' => 'float', 'rate' => 'float', 'amount' => 'float'];
}
