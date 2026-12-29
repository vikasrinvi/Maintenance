<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomReport extends Model
{
    protected $table = 'pm_custom_reports';
    protected $guarded = ['id'];
    protected $casts = ['definition' => 'array', 'is_shared' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisibleTo($query, User $user)
    {
        return $query->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $user->id));
    }
}
