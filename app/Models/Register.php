<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Daily register, such as AC / AHU or CCTV. A point is one line in it: one AC, one camera. */
class Register extends Model
{
    protected $table = 'pm_registers';
    protected $guarded = ['id'];
    protected $casts = ['fields' => 'array', 'per_shift' => 'boolean', 'is_active' => 'boolean'];

    public const STATUSES = ['ok' => 'Working', 'off' => 'Off', 'problem' => 'Problem'];

    public function points(): HasMany
    {
        return $this->hasMany(RegisterPoint::class)->orderBy('entity_id')->orderBy('id');
    }
}
