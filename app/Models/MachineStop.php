<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A time in which a machine stood still, and why. Without an end it stands still now. */
class MachineStop extends Model
{
    use BelongsToEntity;

    protected $table = 'pm_machine_stops';
    protected $guarded = ['id'];
    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public const REASONS = [
        'breakdown' => 'Machine breakdown', 'repair' => 'Small repair', 'power_cut' => 'Power cut', 'no_material' => 'Material not available', 'no_worker' => 'No worker',
        'cleaning' => 'Cleaning', 'lunch' => 'Lunch or tea', 'day_end' => 'Work time over', 'other' => 'Other',
    ];

    /** The night between two working days is shown, but it is no lost time. */
    public function isLost(): bool
    {
        return $this->reason !== 'day_end';
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Hours inside $from - $to. Typed hours are shared out like the clock time. */
    public function hoursBetween(Carbon $from, Carbon $to): float
    {
        $end = $this->ended_at ?? now();
        $a = $this->started_at->copy()->max($from);
        $b = $end->copy()->min($to);
        if ($b->lte($a)) {
            return $this->hours !== null && $this->started_at->betweenIncluded($from, $to) && $end->lte($this->started_at) ? (float) $this->hours : 0;
        }
        $clock = max(1, $this->started_at->diffInMinutes($end));
        $part = $a->diffInMinutes($b);
        return round($this->hours !== null ? $this->hours * $part / $clock : $part / 60, 2);
    }

    public function totalHours(): float
    {
        return $this->hours !== null ? (float) $this->hours : round($this->started_at->diffInMinutes($this->ended_at ?? now()) / 60, 2);
    }

    public function entityThrough(): ?array
    {
        return ['asset_id', 'pm_assets'];
    }
}
