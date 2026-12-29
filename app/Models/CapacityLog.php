<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One production run of a machine. Used by the Machine Capacity report:
 *   rated per hour  = rated_capacity / capacity_hours   (200 kg / 8 h = 25 kg/h)
 *   expected output = rated per hour * hours_run        (25 * 5 = 125 kg)
 *   actual per hour = output_quantity / hours_run       (100 / 5 = 20 kg/h)
 *   efficiency      = output_quantity / expected * 100  (100 / 125 = 80 %)
 */
class CapacityLog extends Model
{
    use BelongsToEntity;

    protected $table = 'pm_capacity_logs';
    protected $guarded = ['id'];
    protected $casts = ['log_date' => 'date', 'started_at' => 'datetime', 'stopped_at' => 'datetime', 'is_running' => 'boolean', 'paused_at' => 'datetime'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    /** Part of the run this copy stands for; see EfficiencyService::shareOut(). */
    public float $share = 1.0;

    /** Finished for good, or one of the reasons in MachineStop::REASONS. */
    public const STOP_REASONS = ['completed' => 'Batch completed'] + MachineStop::REASONS;


    /** Minutes the machine really ran until $until (now, or when it was stopped). */
    public function workedMinutes(?Carbon $until = null): int
    {
        $until ??= $this->stopped_at ?? now();
        $open = $this->paused_at && $this->paused_at->lt($until) ? $this->paused_at->diffInMinutes($until) : 0;
        return max(0, (int) ($this->started_at->diffInMinutes($until) - $this->paused_minutes - $open));
    }

    /** Capacity by the hour, minute or day has no batch that gets finished. */
    public function isBatch(): bool
    {
        return ($this->capacity_basis ?? 'batch') === 'batch';
    }

    /** How full the machine was: 1 = full. By the hour it is the same as efficiency. */
    public function filled(): float
    {
        if ($this->isBatch()) {
            return $this->num('output_quantity') / $this->num('rated_capacity');
        }
        $expected = $this->ratedPerHour() * $this->num('hours_run');
        return $expected > 0 ? $this->num('output_quantity') / $expected * $this->share : 0;
    }

    /** Output as it was typed: "12 dozen", not "144 pcs". */
    public function outputText(): string
    {
        [$n, $unit] = $this->entered_quantity !== null && $this->entered_unit !== $this->unit ? [(float) $this->entered_quantity, $this->entered_unit] : [(float) $this->output_quantity, $this->unit];
        return indian_number($n, floor($n) == $n ? 0 : 2) . ' ' . $unit;
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    /** Number of a column without Eloquent's casts: reports go through tens of thousands of runs. */
    public function num(string $key): float
    {
        return (float) ($this->attributes[$key] ?? 0);
    }

    /** Day of the run, "2026-12-30" */
    public function day(): string
    {
        return substr((string) ($this->attributes['log_date'] ?? ''), 0, 10);
    }

    /** The part of a long run that falls on one day. */
    public function part(float $share, string $day): static
    {
        $part = clone $this;
        $part->share = $share;
        $part->attributes['log_date'] = $day;
        $part->attributes['hours_run'] = $this->num('hours_run') * $share;
        $part->attributes['output_quantity'] = $this->num('output_quantity') * $share;
        return $part;
    }

    /** Rating on the day of the run; falls back to the machine when the run has none. */
    public function ratedPerHour(): ?float
    {
        $capacity = $this->num('rated_capacity');
        $hours = $this->num('capacity_hours');
        return $capacity > 0 && $hours > 0 ? $capacity / $hours : $this->asset?->ratedPerHour();
    }

    public function expectedOutput(): ?float
    {
        $perHour = $this->ratedPerHour();
        return $perHour === null ? null : round($perHour * $this->hours_run, 2);
    }

    public function actualPerHour(): float
    {
        return $this->hours_run > 0 ? round($this->output_quantity / $this->hours_run, 2) : 0;
    }

    public function efficiency(): ?float
    {
        $expected = $this->expectedOutput();
        if (!$expected) {
            return null;
        }
        return round($this->output_quantity / $expected * 100, 1);
    }

    public function entityThrough(): ?array
    {
        return ['asset_id', 'pm_assets'];
    }
}
