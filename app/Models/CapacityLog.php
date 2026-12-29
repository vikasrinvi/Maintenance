<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEntity;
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
    protected $casts = ['log_date' => 'date', 'started_at' => 'datetime', 'stopped_at' => 'datetime', 'is_running' => 'boolean'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    /** Part of the run this copy stands for; see EfficiencyService::shareOut(). */
    public float $share = 1.0;

    public const STOP_REASONS = [
        'completed'    => 'Batch completed',
        'shift_end'    => 'Shift ended',
        'breakdown'    => 'Machine breakdown',
        'power_cut'    => 'Power cut',
        'no_material'  => 'Material not available',
        'cleaning'     => 'Cleaning',
        'other'        => 'Other',
    ];

    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    /** Rating on the day of the run; falls back to the machine when the run has none. */
    public function ratedPerHour(): ?float
    {
        if ($this->rated_capacity > 0 && $this->capacity_hours > 0) {
            return $this->rated_capacity / $this->capacity_hours;
        }
        return $this->asset?->ratedPerHour();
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
