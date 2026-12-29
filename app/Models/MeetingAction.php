<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingAction extends Model
{
    protected $table = 'pm_meeting_actions';
    protected $guarded = ['id'];
    protected $casts = ['due_date' => 'date', 'done_at' => 'datetime'];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }
}
