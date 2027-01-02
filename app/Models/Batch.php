<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One process of one job from the ERP, with its input and output.
 * In the ERP most entries are started and finished in the same minute, so the times are the
 * moment of writing. Never work out running hours or efficiency from them.
 */
class Batch extends Model
{
    use BelongsToEntity;

    public $timestamps = false;
    protected $table = 'pm_batches';
    protected $guarded = ['id'];
    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime', 'machines' => 'array', 'input' => 'float', 'output' => 'float'];

    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
