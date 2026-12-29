<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A production process of a department, e.g. Grinding, Mixing, Drying, Fermentation. */
class Process extends Model
{
    protected $table = 'pm_processes';
    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
