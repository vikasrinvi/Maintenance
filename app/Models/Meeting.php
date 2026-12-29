<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Minutes of a meeting (MOM). */
class Meeting extends Model
{
    use BelongsToEntity, HasAttachments, HasHistory;

    protected $table = 'pm_meetings';
    protected $guarded = ['id'];
    protected $casts = ['held_at' => 'datetime'];

    public const KINDS = ['machine' => 'New machine purchase', 'amc' => 'AMC / service contract', 'other' => 'Other'];

    public function actions(): HasMany
    {
        return $this->hasMany(MeetingAction::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function amc(): BelongsTo
    {
        return $this->belongsTo(AmcContract::class, 'amc_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
