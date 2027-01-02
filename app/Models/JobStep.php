<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A step of a production job from the ERP, done or still to do. */
class JobStep extends Model
{
    use BelongsToEntity;

    public $timestamps = false;
    protected $table = 'pm_job_steps';
    protected $guarded = ['id'];
    protected $casts = ['job_date' => 'date', 'machines' => 'array', 'is_done' => 'boolean'];

    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }
}
