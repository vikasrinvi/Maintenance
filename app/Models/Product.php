<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the factory makes, copied from the ERP. */
class Product extends Model
{
    protected $table = 'pm_products';
    protected $guarded = ['id'];
}
