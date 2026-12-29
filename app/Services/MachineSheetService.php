<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\MachineStop;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** The log book of the machines: every run and every stop of a month, day by day. */
class MachineSheetService
{
    public function __construct(protected EfficiencyService $efficiency)
    {
    }

    /** One line per machine and process: hours, output, what it should have made, efficiency and stops. */
    public function overview(Carbon $month, ?int $departmentId, ?int $processId): Collection
    {
        [$from, $to] = $this->range($month);
        $logs = $this->efficiency->logs(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'department_id' => $departmentId, 'process_id' => $processId])->filter(fn ($l) => $l->asset);
        $stops = $this->stops($from, $to)->when($departmentId !== null, fn ($q) => $q->whereHas('asset', fn ($a) => $a->where('department_id', $departmentId)))->when($processId, fn ($q, $v) => $q->where('process_id', $v))->with(['asset.department', 'asset.entity', 'process'])->get();
        $key = fn ($x) => $x->asset_id . '|' . (int) $x->process_id;
        $byRun = $logs->groupBy($key);
        $byStop = $stops->groupBy($key);

        return $byRun->keys()->merge($byStop->keys())->unique()->map(function ($k) use ($byRun, $byStop, $from, $to) {
            $l = $byRun->get($k, collect());
            $s = $byStop->get($k, collect());
            $first = $l->first() ?? $s->first();
            return ['asset' => $first->asset, 'process' => $first->process, 'department' => $first->asset->department?->name ?? 'No department',
                'stopped' => round($s->filter->isLost()->sum(fn ($x) => $x->hoursBetween($from, $to)), 1), 'stops' => $s->filter->isLost()->count(), 'days' => $l->map(fn ($x) => $x->log_date->toDateString())->unique()->count()] + $this->totals($l);
        })->sortBy(fn ($r) => $r['department'] . '|' . $r['process']?->name . '|' . $r['asset']->asset_code)->values();
    }

    /** Days of one machine, each with its runs and stops in order of time. */
    public function days(Asset $asset, Carbon $month, ?int $processId = null): Collection
    {
        [$from, $to] = $this->range($month);
        $lines = collect();
        foreach ($this->efficiency->logs(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'asset_id' => $asset->id, 'process_id' => $processId]) as $l) {
            $lines->push($this->line('run', $l, $l->log_date->copy()->startOfDay(), $l->started_at, $l->stopped_at, (float) $l->hours_run));
        }
        // Runs still going: up to now, without output
        foreach (CapacityLog::with(['process', 'operator'])->where('is_running', true)->where('asset_id', $asset->id)->when($processId, fn ($q, $v) => $q->where('process_id', $v))->where('started_at', '<=', $to)->get() as $l) {
            for ($day = $l->started_at->copy()->startOfDay()->max($from); $day->lte($to) && $day->lte(now()); $day = $day->copy()->addDay()) {
                $lines->push($this->line('running', $l, $day, $l->started_at, now(), $l->started_at->copy()->max($day)->diffInMinutes(now()->min($day->copy()->addDay())) / 60));
            }
        }
        foreach ($this->stops($from, $to)->with(['process', 'creator'])->where('asset_id', $asset->id)->when($processId, fn ($q, $v) => $q->where('process_id', $v))->get() as $s) {
            $end = $s->ended_at ?? now();
            for ($day = $s->started_at->copy()->startOfDay()->max($from); $day->lte($to) && $day->lte($end); $day = $day->copy()->addDay()) {
                $lines->push($this->line('stop', $s, $day, $s->started_at, $end, $s->hoursBetween($day, $day->copy()->addDay())));
            }
        }

        return $lines->groupBy('day')->sortKeysDesc()->map(function ($g, $day) {
            $runs = $g->where('type', 'run')->pluck('record');
            return ['date' => Carbon::parse($day), 'lines' => $g->sortBy(fn ($x) => $x['from']?->timestamp ?? 0)->values(), 'stopped' => round($g->where('type', 'stop')->filter(fn ($x) => $x['record']->isLost())->sum('hours'), 2)] + $this->totals($runs);
        });
    }

    /** Output is only added up when all runs have the same unit. */
    public function totals(Collection $logs): array
    {
        $m = $this->efficiency->measure($logs);
        $units = $logs->pluck('unit')->unique();
        $one = $units->count() === 1;
        return ['hours' => $m['hours'], 'runs' => $m['runs'], 'unit' => $one ? $units->first() : null, 'output' => $one ? round((float) $logs->sum('output_quantity'), 2) : null,
            'expected' => $one && $logs->every(fn ($l) => $l->ratedPerHour()) ? round($logs->sum(fn ($l) => $l->expectedOutput()), 2) : null, 'efficiency' => $m['efficiency']];
    }

    protected function line(string $type, $record, Carbon $day, ?Carbon $from, ?Carbon $to, float $hours): array
    {
        $next = $day->copy()->addDay();
        $a = $from?->copy()->max($day);
        $b = $to?->copy()->min($next);
        $pct = fn (Carbon $t) => round($day->diffInMinutes($t) / 14.4, 2);
        return ['type' => $type, 'record' => $record, 'day' => $day->toDateString(), 'from' => $a, 'to' => $b, 'before' => $from && $from->lt($day), 'after' => $to && $to->gt($next), 'hours' => round($hours, 2),
            'left' => $a ? $pct($a) : null, 'width' => $a && $b ? max(.5, round($pct($b) - $pct($a), 2)) : null];
    }

    protected function stops(Carbon $from, Carbon $to)
    {
        return MachineStop::where('started_at', '<=', $to)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))->orderBy('started_at');
    }

    /** @return array{0:Carbon,1:Carbon} */
    public function range(Carbon $month): array
    {
        return [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
    }
}
