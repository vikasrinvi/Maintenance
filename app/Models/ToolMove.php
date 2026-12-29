<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in the tool book: added, given to somebody, returned, or gone (lost, broken ...). */
class ToolMove extends Model
{
    protected $table = 'pm_tool_moves';
    protected $guarded = ['id'];
    protected $casts = ['due_date' => 'date'];

    public const TYPES = ['add' => 'Added', 'give' => 'Given', 'return' => 'Returned', 'gone' => 'Gone'];

    public const REASONS = ['lost' => 'Lost', 'broken' => 'Broken', 'worn' => 'Worn out', 'not_returned' => 'Not returned', 'taken' => 'Taken to another department', 'count' => 'Not found when counting', 'other' => 'Other reason'];

    protected static function booted(): void
    {
        // Same company limit as the tool itself
        static::addGlobalScope('entity', fn (Builder $q) => $q->whereIn('pm_tool_moves.tool_id', Tool::query()->select('pm_tools.id')));
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeWithPeople($query)
    {
        return $query->where('type', 'give')->where('open_qty', '>', 0);
    }

    public function isLate(): bool
    {
        return $this->open_qty > 0 && $this->due_date && $this->due_date->lt(today());
    }
}
