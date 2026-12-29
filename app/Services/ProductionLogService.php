<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\Process;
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
            'shift_id'    => 'nullable|exists:pm_shifts,id',
            'operator_id' => 'nullable|exists:users,id',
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
            'hours_run'       => 'nullable|numeric|min:0.1|max:24|required_without:start_time',
            'output_quantity' => 'required|numeric|min:0',
        ];
    }

    // ------------------------------------------------------------ Live

    public function start(Asset $asset, array $data): CapacityLog
    {
        $start = !empty($data['started_at']) ? Carbon::parse($data['started_at']) : now();

        return DB::transaction(function () use ($asset, $data, $start) {
            Asset::whereKey($asset->id)->lockForUpdate()->first(); // two people pressing Start together
            $this->refuseClash($asset, $start, null, null);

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
            $log->update([
                'stopped_at'      => $stop,
                'hours_run'       => max(0.01, round($log->started_at->diffInMinutes($stop) / 60, 2)),
                'output_quantity' => $data['output_quantity'],
                'stop_reason'     => $data['stop_reason'] ?? 'completed',
                'remarks'         => $data['remarks'] ?? $log->remarks,
                'is_running'      => false,
            ]);
            return $log;
        });
    }

    // ------------------------------------------------------------ Entered afterwards / corrected

    public function save(Asset $asset, array $data, ?CapacityLog $log = null): CapacityLog
    {
        $start = $stop = null;
        if (!empty($data['start_time']) && !empty($data['stop_time'])) {
            $day   = Carbon::parse($data['log_date'])->toDateString();
            $start = Carbon::parse($day . ' ' . $data['start_time']);
            $stop  = Carbon::parse((!empty($data['stop_date']) ? Carbon::parse($data['stop_date'])->toDateString() : $day) . ' ' . $data['stop_time']);
            if ($stop->lte($start)) {
                if (!empty($data['stop_date']) && $data['stop_date'] !== $data['log_date']) {
                    throw ValidationException::withMessages(['stop_time' => 'Stop time must be after the start time.']);
                }
                $stop->addDay(); // night shift, e.g. 22:00 to 06:00
            }
            $data['hours_run'] = round($start->diffInMinutes($stop) / 60, 2);
            $this->refuseClash($asset, $start, $stop, $log);
        }

        if ($data['hours_run'] <= 24) {
            $sameDay = (float) CapacityLog::where('asset_id', $asset->id)->whereDate('log_date', $data['log_date'])->where('hours_run', '<=', 24)
                ->when($log, fn ($q) => $q->where('id', '!=', $log->id))->sum('hours_run');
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
            'output_quantity' => $data['output_quantity'],
        ];
        // Keep the rating of the day of the run; take a new one only when the machine or process changes
        if (!$log || $log->asset_id !== $asset->id || (int) $log->process_id !== (int) ($data['process_id'] ?? 0)) {
            $values += $this->rating($asset, $data['process_id'] ?? null);
        }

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
        $keys = ['process_id', 'job_no', 'batch_no', 'item_name', 'shift_id', 'operator_id', 'remarks'];
        return array_combine($keys, array_map(fn ($k) => $data[$k] ?? null, $keys));
    }

    /** Capacity comes from the machine; the time for one batch from the process, or else the machine. */
    protected function rating(Asset $asset, $processId): array
    {
        $process = $processId ? Process::find($processId) : null;
        return [
            'rated_capacity' => $asset->rated_capacity,
            'capacity_hours' => $process?->standard_hours ?? $asset->capacity_hours,
            'unit'           => $asset->capacity_unit,
        ];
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
