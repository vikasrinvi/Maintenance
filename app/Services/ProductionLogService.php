<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\MachineStop;
use App\Models\Process;
use App\Support\Units;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Machine runs: started and stopped live, or entered afterwards.
 * Used by the running log, the machine page and the Excel import.
 */
class ProductionLogService
{
    /** What is being made. Shared by live start and later entry. */
    public static function jobRules(): array
    {
        return [
            'process_id'  => 'nullable|exists:pm_processes,id',
            'job_no'      => 'nullable|string|max:30',
            'batch_no'    => 'nullable|string|max:30',
            'item_name'   => 'nullable|string|max:150',
            'operator_id' => 'nullable|exists:users,id',
            'labour_count' => 'nullable|integer|min:0|max:500',
            'remarks'     => 'nullable|string|max:255',
        ];
    }

    public static function rules(): array
    {
        return self::jobRules() + [
            'log_date'        => 'required|date|before_or_equal:today',
            'start_time'      => 'nullable|date_format:H:i|required_with:stop_time',
            'stop_time'       => 'nullable|date_format:H:i|required_with:start_time',
            'stop_date'       => 'nullable|date|after_or_equal:log_date|before_or_equal:today',
            'hours_run'       => ['nullable', 'numeric', 'min:0.01', 'required_without:start_time', request()->filled('start_time') ? 'max:9999' : 'max:24'],
            'output_quantity' => 'required|numeric|min:0',
            'output_unit'     => 'nullable|string|max:20',
        ];
    }

    // ------------------------------------------------------------ Live

    public function start(Asset $asset, array $data): CapacityLog
    {
        $start = !empty($data['started_at']) ? Carbon::parse($data['started_at']) : now();

        return DB::transaction(function () use ($asset, $data, $start) {
            Asset::whereKey($asset->id)->lockForUpdate()->first(); // two people pressing Start together
            $this->refuseClash($asset, $start, null, null);
            $this->standsNoMore($asset, $start);

            return CapacityLog::create($this->job($data) + $this->rating($asset, $data['process_id'] ?? null) + [
                'asset_id'   => $asset->id,
                'log_date'   => $start->toDateString(),
                'started_at' => $start,
                'is_running' => true,
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function stop(CapacityLog $log, array $data): CapacityLog
    {
        return DB::transaction(function () use ($log, $data) {
            $log = CapacityLog::whereKey($log->id)->lockForUpdate()->firstOrFail();
            if (!$log->is_running) {
                throw ValidationException::withMessages(['stopped_at' => 'This run is already stopped.']);
            }
            $stop = !empty($data['stopped_at']) ? Carbon::parse($data['stopped_at']) : now();
            if ($stop->lte($log->started_at)) {
                throw ValidationException::withMessages(['stopped_at' => 'Stop time must be after the start time (' . show_datetime($log->started_at) . ').']);
            }
            if ($log->paused_at) { // stopped while it was paused
                if ($stop->gt($log->paused_at)) {
                    $log->paused_minutes += (int) $log->paused_at->diffInMinutes($stop);
                }
                $this->standsNoMore($log->asset, $stop);
                $log->paused_at = null;
            }
            $minutes = $log->workedMinutes($stop);
            if ($log->paused_minutes && $minutes < 1) {
                throw ValidationException::withMessages(['stopped_at' => 'The pauses are longer than this run. Please check the stop time.']);
            }
            $clock = max(0.01, round($minutes / 60, 2));
            $typed = $this->typedHours($log->asset, $data['hours_run'] ?? null, $clock, $log->log_date, $log);
            $reason = $data['stop_reason'] ?? 'completed';
            // Stopped for some time (goes on later), or for a reason that has to be followed up
            if (!empty($data['goes_on']) || !in_array($reason, ['completed', 'day_end'])) {
                $this->stands($log, $stop, $reason, $data['remarks'] ?? null);
            }
            $log->update($this->output($data, $log->unit) + [
                'stopped_at'      => $stop,
                'hours_run'       => $typed ?? $clock,
                'clock_hours'     => $typed !== null ? $clock : null,
                'stop_reason'     => $reason,
                'labour_count'    => $data['labour_count'] ?? $log->labour_count,
                'remarks'         => $data['remarks'] ?? $log->remarks,
                'is_running'      => false,
            ]);
            return $log;
        });
    }

    /** Lunch, power cut ...: the time does not count as running time. */
    public function pause(CapacityLog $log, string $reason, ?string $at = null, ?string $remarks = null): void
    {
        DB::transaction(function () use ($log, $reason, $at, $remarks) {
            $log = CapacityLog::whereKey($log->id)->lockForUpdate()->firstOrFail();
            if (!$log->is_running || $log->paused_at) {
                throw ValidationException::withMessages(['run' => 'This machine is not running.']);
            }
            $at = $at ? Carbon::parse($at) : now();
            $last = MachineStop::where('asset_id', $log->asset_id)->max('ended_at');
            if ($at->lt($log->started_at) || ($last && $at->lt($last))) {
                throw ValidationException::withMessages(['stopped_at' => 'Stop time must be after the start time (' . show_datetime($last ? Carbon::parse($last)->max($log->started_at) : $log->started_at) . ').']);
            }
            $log->update(['paused_at' => $at, 'pause_reason' => $reason]);
            $this->stands($log, $at, $reason, $remarks);
        });
    }

    public function resume(CapacityLog $log): void
    {
        DB::transaction(function () use ($log) {
            $log = CapacityLog::whereKey($log->id)->lockForUpdate()->firstOrFail();
            if (!$log->is_running || !$log->paused_at) {
                throw ValidationException::withMessages(['run' => 'This machine is not paused.']);
            }
            $log->update(['paused_minutes' => $log->paused_minutes + (int) $log->paused_at->diffInMinutes(now()), 'paused_at' => null]);
            $this->standsNoMore($log->asset, now());
        });
    }

    /** After a stop with a reason: go on with the same job, as a new period with its own output. */
    public function again(MachineStop $stop, ?string $at = null): CapacityLog
    {
        if ($stop->ended_at) {
            throw ValidationException::withMessages(['run' => 'This stop is already over.']);
        }
        $running = CapacityLog::where('asset_id', $stop->asset_id)->where('is_running', true)->first();
        if ($running) {
            $this->resume($running);
            return $running->fresh();
        }
        $last = CapacityLog::where('asset_id', $stop->asset_id)->where('stopped_at', '<=', $stop->started_at)->latest('stopped_at')->first();
        $job = $last ? $last->only(['process_id', 'job_no', 'batch_no', 'item_name', 'operator_id', 'labour_count']) : ['process_id' => $stop->process_id];
        return $this->start($stop->asset, $job + ['started_at' => $at]);
    }

    protected function stands(CapacityLog $log, Carbon $from, string $reason, ?string $remarks): void
    {
        MachineStop::create(['asset_id' => $log->asset_id, 'process_id' => $log->process_id, 'started_at' => $from, 'reason' => $reason, 'remarks' => $remarks, 'created_by' => auth()->id()]);
    }

    /** Ends an open stop. One that would end before it began was never a stop. */
    protected function standsNoMore(Asset $asset, Carbon $at): void
    {
        foreach (MachineStop::where('asset_id', $asset->id)->whereNull('ended_at')->get() as $stop) {
            $at->gt($stop->started_at) ? $stop->update(['ended_at' => $at]) : $stop->delete();
        }
    }

    /**
     * Hours somebody typed instead of the clock time, or null when the clock counts.
     * The machine cannot run more than 24 hours a day, whatever is typed.
     */
    protected function typedHours(Asset $asset, $typed, float $clock, $day, ?CapacityLog $self): ?float
    {
        if ($typed === null || $typed === '' || abs((float) $typed - $clock) < 0.01) {
            return null;
        }
        $typed = (float) $typed;
        $days = $clock > 24 ? (int) ceil($clock / 24) + 1 : 1;
        $same = $days > 1 ? 0 : $this->hoursOn($asset, $day, $self);
        if ($typed + $same > $days * 24) {
            throw ValidationException::withMessages(['hours_run' => $asset->name . ' would have more than 24 running hours on ' . show_date($day) . ($same ? ' (' . $same . ' already recorded)' : '') . '.']);
        }
        return $typed;
    }

    protected function hoursOn(Asset $asset, $day, ?CapacityLog $self): float
    {
        return (float) CapacityLog::where('asset_id', $asset->id)->whereDate('log_date', $day)->where('hours_run', '<=', 24)->when($self, fn ($q) => $q->where('id', '!=', $self->id))->sum('hours_run');
    }

    // ------------------------------------------------------------ Entered afterwards / corrected

    public function save(Asset $asset, array $data, ?CapacityLog $log = null): CapacityLog
    {
        $start = $stop = $clock = $typed = null;
        if (!empty($data['start_time']) && !empty($data['stop_time'])) {
            $day   = Carbon::parse($data['log_date'])->toDateString();
            $start = Carbon::parse($day . ' ' . $data['start_time']);
            $stop  = Carbon::parse((!empty($data['stop_date']) ? Carbon::parse($data['stop_date'])->toDateString() : $day) . ' ' . $data['stop_time']);
            if ($stop->lte($start)) {
                if (!empty($data['stop_date']) && $data['stop_date'] !== $data['log_date']) {
                    throw ValidationException::withMessages(['stop_time' => 'Stop time must be after the start time.']);
                }
                $stop->addDay(); // over midnight, e.g. 22:00 to 06:00
            }
            // The pauses of a run stay when only its times are corrected
            $worked = $start->diffInMinutes($stop) - ($log?->paused_minutes ?? 0);
            if ($worked < 1) {
                throw ValidationException::withMessages(['stop_time' => 'The pauses are longer than this run. Please check the times.']);
            }
            $clock = round($worked / 60, 2);
            $typed = $this->typedHours($asset, $data['hours_run'] ?? null, $clock, $data['log_date'], $log);
            $data['hours_run'] = $typed ?? $clock;
            $this->refuseClash($asset, $start, $stop, $log);
        }

        if ($data['hours_run'] <= 24) {
            $sameDay = $this->hoursOn($asset, $data['log_date'], $log);
            if ($sameDay + $data['hours_run'] > 24) {
                throw ValidationException::withMessages(['hours_run' => $asset->name . ' would have more than 24 running hours on '
                    . show_date($data['log_date']) . ' (' . $sameDay . ' already recorded).']);
            }
        }

        $values = $this->job($data) + [
            'asset_id'        => $asset->id,
            'log_date'        => $data['log_date'],
            'started_at'      => $start,
            'stopped_at'      => $stop,
            'hours_run'       => $data['hours_run'],
            'clock_hours'     => $typed !== null ? $clock : null,
        ];
        // Keep the rating of the day of the run; take a new one only when the machine or process changes
        if (!$log || $log->asset_id !== $asset->id || (int) $log->process_id !== (int) ($data['process_id'] ?? 0)) {
            $values += $this->rating($asset, $data['process_id'] ?? null);
        }
        $values += $this->output($data, $values['unit'] ?? $log?->unit);

        if ($log) {
            $old = $log->only(['hours_run', 'output_quantity']);
            $log->update($values);
            $asset->logHistory('run_edited', 'Running log of ' . show_date($log->log_date) . ' corrected', null, null, [
                'hours_run'       => ['old' => $old['hours_run'], 'new' => $log->hours_run],
                'output_quantity' => ['old' => $old['output_quantity'], 'new' => $log->output_quantity],
            ]);
            return $log;
        }
        return CapacityLog::create($values + ['created_by' => auth()->id()]);
    }

    // ------------------------------------------------------------ Helpers

    protected function job(array $data): array
    {
        $keys = ['process_id', 'job_no', 'batch_no', 'item_name', 'operator_id', 'labour_count', 'remarks'];
        return array_combine($keys, array_map(fn ($k) => $data[$k] ?? null, $keys));
    }

    /** Output is stored in the unit of the machine, next to what was typed. */
    protected function output(array $data, ?string $unit): array
    {
        $typed = ($data['output_unit'] ?? null) ?: $unit;
        $quantity = Units::convert((float) $data['output_quantity'], $typed, $unit);
        if ($quantity === null) {
            throw ValidationException::withMessages(['output_unit' => "This machine is measured in {$unit}. Please write the output in " . implode(', ', Units::like($unit)) . '.']);
        }
        return ['output_quantity' => $quantity, 'entered_quantity' => $data['output_quantity'], 'entered_unit' => $typed];
    }

    /**
     * Capacity of a machine for one process. What is set for this machine and process counts first,
     * then the machine; the time of a batch can also come from the process.
     * @return array{capacity:?float,unit:?string,basis:string,hours:?float}
     */
    public static function capacity(Asset $asset, ?Process $process): array
    {
        $own = $process ? $asset->processes->firstWhere('id', $process->id)?->pivot : null;
        $set = $own && $own->capacity > 0;
        $basis = $set ? ($own->basis ?: 'batch') : ($asset->capacity_basis ?: 'batch');
        $hours = $own?->hours ?: ($basis === 'batch' ? ($process?->standard_hours ?: $asset->capacity_hours) : ($set ? null : $asset->capacity_hours));
        return ['capacity' => (float) ($set ? $own->capacity : $asset->rated_capacity) ?: null, 'unit' => $set ? $own->unit : $asset->capacity_unit, 'basis' => $basis, 'hours' => $hours ? (float) $hours : null];
    }

    protected function rating(Asset $asset, $processId): array
    {
        $c = self::capacity($asset, $processId ? Process::find($processId) : null);
        [$quantity, $hours] = Units::rating($c['capacity'], $c['basis'], $c['hours']);
        return ['rated_capacity' => $quantity, 'capacity_hours' => $hours, 'capacity_basis' => $c['basis'], 'unit' => $c['unit']];
    }

    /** One machine does one run at a time. $stop = null means "from $start on". */
    protected function refuseClash(Asset $asset, Carbon $start, ?Carbon $stop, ?CapacityLog $self): void
    {
        $clash = CapacityLog::where('asset_id', $asset->id)->whereNotNull('started_at')
            ->when($self, fn ($q) => $q->where('id', '!=', $self->id))
            ->when($stop, fn ($q) => $q->where('started_at', '<', $stop))
            ->where(fn ($q) => $q->where('stopped_at', '>', $start)->orWhere('is_running', true))
            ->first();
        if ($clash) {
            throw ValidationException::withMessages(['start_time' => $asset->name . ($clash->is_running
                ? ' is already running since ' . $clash->started_at->format('d M H:i') . '. Stop that run first.'
                : ' already has a run from ' . $clash->started_at->format('d M H:i') . ' to ' . $clash->stopped_at->format('d M H:i') . ' in that time.')]);
        }
    }
}
