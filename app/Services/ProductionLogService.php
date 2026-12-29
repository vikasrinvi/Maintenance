<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CapacityLog;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/** Saves machine runs. Used by the running log screen, the machine page and the Excel import. */
class ProductionLogService
{
    public static function rules(): array
    {
        return [
            'log_date'        => 'required|date|before_or_equal:today',
            'shift_id'        => 'nullable|exists:pm_shifts,id',
            'start_time'      => 'nullable|date_format:H:i|required_with:stop_time',
            'stop_time'       => 'nullable|date_format:H:i|required_with:start_time|different:start_time',
            'hours_run'       => 'nullable|numeric|min:0.1|max:24|required_without:start_time',
            'output_quantity' => 'required|numeric|min:0',
            'operator_id'     => 'nullable|exists:users,id',
            'remarks'         => 'nullable|string|max:255',
        ];
    }

    public function save(Asset $asset, array $data, ?CapacityLog $log = null): CapacityLog
    {
        $start = $stop = null;
        if (!empty($data['start_time']) && !empty($data['stop_time'])) {
            $day   = Carbon::parse($data['log_date'])->toDateString();
            $start = Carbon::parse($day . ' ' . $data['start_time']);
            $stop  = Carbon::parse($day . ' ' . $data['stop_time']);
            if ($stop->lte($start)) {
                $stop->addDay(); // night shift, e.g. 22:00 to 06:00
            }
            $data['hours_run'] = round($start->diffInMinutes($stop) / 60, 2);

            $clash = CapacityLog::where('asset_id', $asset->id)->when($log, fn ($q) => $q->where('id', '!=', $log->id))
                ->where('started_at', '<', $stop)->where('stopped_at', '>', $start)->first();
            if ($clash) {
                throw ValidationException::withMessages(['start_time' => $asset->name . ' already has a run from '
                    . $clash->started_at->format('d M H:i') . ' to ' . $clash->stopped_at->format('d M H:i') . ' in that time.']);
            }
        }

        $sameDay = (float) CapacityLog::where('asset_id', $asset->id)->whereDate('log_date', $data['log_date'])
            ->when($log, fn ($q) => $q->where('id', '!=', $log->id))->sum('hours_run');
        if ($sameDay + $data['hours_run'] > 24) {
            throw ValidationException::withMessages(['hours_run' => $asset->name . ' would have more than 24 running hours on '
                . show_date($data['log_date']) . ' (' . $sameDay . ' already recorded).']);
        }

        $values = [
            'asset_id'        => $asset->id,
            'log_date'        => $data['log_date'],
            'shift_id'        => $data['shift_id'] ?? null,
            'started_at'      => $start,
            'stopped_at'      => $stop,
            'hours_run'       => $data['hours_run'],
            'output_quantity' => $data['output_quantity'],
            'operator_id'     => $data['operator_id'] ?? null,
            'remarks'         => $data['remarks'] ?? null,
        ];
        // Keep the rating of the day of the run; only take a new one when the machine changes
        if (!$log || $log->asset_id !== $asset->id) {
            $values += ['rated_capacity' => $asset->rated_capacity, 'capacity_hours' => $asset->capacity_hours, 'unit' => $asset->capacity_unit];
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
}
