<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A production process of a department, e.g. Grinding, Mixing, Drying, Fermentation. */
class Process extends Model
{
    protected $table = 'pm_processes';
    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function machines(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'pm_asset_process')->withPivot(['capacity', 'unit', 'basis', 'hours']);
    }

    public function batches(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
