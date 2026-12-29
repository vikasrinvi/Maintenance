<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A company of the organisation, e.g. BP and JH. Comes from entity_mast in the ERP. */
class Entity extends Model
{
    protected $table = 'pm_entities';
    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function getLabelAttribute(): string
    {
        return $this->short_name ?: $this->name;
    }
}
