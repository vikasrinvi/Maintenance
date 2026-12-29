<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegisterPoint extends Model
{
    use BelongsToEntity;

    protected $table = 'pm_register_points';
    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RegisterEntry::class, 'point_id');
    }
}
