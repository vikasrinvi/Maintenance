<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegisterEntry extends Model
{
    use BelongsToEntity;

    protected $table = 'pm_register_entries';
    protected $guarded = ['id'];
    protected $casts = ['entry_date' => 'date', 'readings' => 'array'];

    public function point(): BelongsTo
    {
        return $this->belongsTo(RegisterPoint::class, 'point_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'request_id');
    }

    public function entityThrough(): ?array
    {
        return ['point_id', 'pm_register_points'];
    }
}
