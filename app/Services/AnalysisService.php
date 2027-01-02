<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\History;
use App\Models\MachineStop;
use App\Models\MaintenanceRequest;
use App\Models\PmPlan;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The analysis report. Looks for what matters in the figures and says it in sentences, with what to do.
 *
 * Rules: a trend or a difference is only called one when it is bigger than chance (t or z above 2);
 * a forecast always has a range; every section says how many records it rests on.
 */
class AnalysisService
{
    /** Stops that are part of the normal day. They are shown, but are not "avoidable". */
    public const NORMAL = ['lunch', 'cleaning', 'day_end'];

    protected array $f;
    protected ?Collection $assetIds;
    protected int $days;

    public function __construct(protected EfficiencyService $efficiency, protected StockAdviceService $stock)
    {
    }

    /** $f: from, to, department_id (NULL = all), none (true = this person has no department, show nothing) */
    public function report(array $f): array
    {
        $this->f = $f;
        $this->days = (int) Carbon::parse($f['from'])->diffInDays(Carbon::parse($f['to'])) + 1;
        $this->assetIds = ($f['department_id'] ?? null) !== null ? Asset::where('department_id', $f['department_id'])->pluck('id') : null;
        $this->efficiency->remember();

        $logs = $this->efficiency->logs($this->filter());
        $stops = $this->stops();
        $breaks = $this->breakdowns()->with(['asset.department', 'problemCategory'])->get();
        $jobs = $this->jobs()->with('asset')->get();

        $r = [
            'sure'        => $this->howSure($logs, $breaks, $jobs),
            'time'        => $this->whereTimeGoes($logs, $stops),
            'machines'    => $this->lossByMachine($logs, $stops),
            'weeks'       => $this->efficiencyByWeek($logs),
            'breaks'      => $this->breakdownsByWeek($breaks),
            'when'        => $this->whenStopsHappen(),
            'problems'    => $this->stock->problems($this->f['department_id'] ?? null, null, $f['from'], $f['to'])->take(8),
            'reliability' => $this->reliability($breaks, $jobs),
            'repair'      => $this->repairTimes($jobs),
            'steps'       => $this->waitingSteps(),
            'waits'       => $this->stock->delays($this->f['department_id'] ?? null, $f['from'], $f['to']),
            'processes'   => $this->processes($logs),
            'service'     => $this->serviceEffect($breaks),
            'cost'        => $this->cost($jobs),
            'departments' => $this->departments($breaks, $jobs),
        ];
        $r['findings'] = $this->findings($r);
        return $r;
    }

    /** The headline figures alone, also used for the period before. */
    public function headline(array $f): array
    {
        $this->f = $f;
        $this->days = (int) Carbon::parse($f['from'])->diffInDays(Carbon::parse($f['to'])) + 1;
        $this->assetIds = ($f['department_id'] ?? null) !== null ? Asset::where('department_id', $f['department_id'])->pluck('id') : null;
        $m = $this->efficiency->measure($this->efficiency->logs($this->filter()));
        $jobs = $this->jobs()->get(['id', 'asset_id', 'downtime_hours', 'actual_cost', 'source']);
        $breaks = $this->breakdowns()->count();
        $repairs = $jobs->where('source', '!=', 'preventive')->where('downtime_hours', '>', 0)->pluck('downtime_hours')->map(fn ($v) => (float) $v)->sort()->values();
        return ['efficiency' => $m['efficiency'], 'hours' => $m['hours'], 'breakdowns' => $breaks, 'mtbf' => $breaks ? round($m['hours'] / $breaks) : null, 'repair' => $this->percentile($repairs, 50), 'cost' => round((float) $jobs->sum('actual_cost'))];
    }

    // ------------------------------------------------------------------ Parts of the report

    /** Every hour a machine was in use: useful, too slow, or stopped and why. */
    protected function whereTimeGoes(Collection $logs, Collection $stops): array
    {
        $m = $this->efficiency->measure($logs);
        $rows = collect([['name' => 'Useful work', 'key' => 'good', 'hours' => max(0, $m['hours'] - $m['lost'])], ['name' => 'Ran too slow', 'key' => 'slow', 'hours' => $m['lost']]]);
        foreach ($stops->groupBy('reason') as $reason => $g) {
            $rows->push(['name' => MachineStop::REASONS[$reason] ?? 'Other', 'key' => $reason, 'hours' => (float) $g->sum('h')]);
        }
        $total = $rows->sum('hours');
        $rows = $rows->map(fn ($x) => $x + ['share' => $total > 0 ? round($x['hours'] / $total * 100, 1) : 0, 'avoidable' => $x['key'] !== 'good' && !in_array($x['key'], self::NORMAL)]);
        return ['total' => round($total), 'rows' => $rows->where('key', 'good')->concat($rows->where('key', '!=', 'good')->where('hours', '>', 0)->sortByDesc('hours'))->values(), 'avoidable' => round($rows->where('avoidable', true)->sum('hours'))];
    }

    /** Pareto: which machines lose the most avoidable hours. */
    protected function lossByMachine(Collection $logs, Collection $stops): array
    {
        $slow = $logs->groupBy('asset_id')->map(fn ($g) => $this->efficiency->measure($g));
        $stopped = $stops->whereNotIn('reason', self::NORMAL)->groupBy('asset_id');
        $assets = Asset::with('department')->withTrashed()->whereIn('id', $slow->keys()->merge($stopped->keys())->unique())->get()->keyBy('id');
        $rows = $assets->map(function ($a) use ($slow, $stopped) {
            $own = $stopped->get($a->id, collect());
            $lost = (float) ($slow[$a->id]['lost'] ?? 0);
            return ['asset' => $a, 'hours' => round($lost + $own->sum('h'), 1), 'slow' => $lost, 'stopped' => round($own->sum('h'), 1), 'efficiency' => $slow[$a->id]['efficiency'] ?? null, 'why' => $lost > ($own->max('h') ?? 0) ? 'Runs too slow' : (MachineStop::REASONS[$own->sortByDesc('h')->first()?->reason] ?? '-')];
        })->where('hours', '>', 0)->sortByDesc('hours')->values();
        $total = $rows->sum('hours');
        $sum = 0;
        $few = 0;
        $rows = $rows->map(function ($r) use ($total, &$sum, &$few) {
            $few += $sum < $total * .8 ? 1 : 0;
            $sum += $r['hours'];
            return $r + ['share' => round($r['hours'] / $total * 100, 1), 'all' => round($sum / $total * 100, 1)];
        });
        return ['rows' => $rows->take(15), 'total' => round($total), 'count' => $rows->count(), 'few' => $few];
    }

    /** Efficiency week by week, with the range that is normal for it (XmR chart) and the trend. */
    protected function efficiencyByWeek(Collection $logs): array
    {
        $weeks = $logs->groupBy(fn ($l) => Carbon::parse($l->day())->startOfWeek()->toDateString())->sortKeys();
        // Weeks that are cut off by the period would look better or worse than they were
        $weeks = $weeks->filter(fn ($g, $k) => $k >= $this->f['from'] && Carbon::parse($k)->addDays(5)->toDateString() <= $this->f['to']);
        $points = $weeks->map(fn ($g, $k) => ['label' => Carbon::parse($k)->format('d M'), 'value' => $this->efficiency->measure($g)['efficiency']])->filter(fn ($p) => $p['value'] !== null)->values();
        $v = $points->pluck('value');
        $trend = $this->trend($v);
        // With a clear trend the normal range goes up or down with it, otherwise half of the weeks would look unusual
        $line = $v->map(fn ($y, $x) => round($v->avg() + ($trend['clear'] ?? false ? $trend['slope'] * ($x - ($v->count() - 1) / 2) : 0), 1));
        $rest = $this->normalRange($v->map(fn ($y, $x) => $y - $line[$x]));
        $wide = ($rest['high'] ?? 0) - $rest['mean'];
        return ['points' => $points, 'mean' => $v->isEmpty() ? null : round($v->avg(), 1), 'line' => $line, 'wide' => round($wide, 1), 'outside' => $v->filter(fn ($y, $x) => abs($y - $line[$x]) > $wide && $wide > 0)->keys()->all(), 'trend' => $trend];
    }

    protected function breakdownsByWeek(Collection $breaks): array
    {
        $found = $breaks->countBy(fn ($r) => $r->request_date->copy()->startOfWeek()->toDateString());
        $points = collect();
        for ($w = Carbon::parse($this->f['from'])->startOfWeek(); $w->lte(Carbon::parse($this->f['to'])); $w->addWeek()) {
            if ($w->toDateString() >= $this->f['from'] && $w->copy()->addDays(5)->toDateString() <= $this->f['to']) {
                $points->push(['label' => $w->format('d M'), 'value' => (int) ($found[$w->toDateString()] ?? 0)]);
            }
        }
        $mean = $points->avg('value');
        // Forecast from the last 8 weeks; range in which the count falls 8 times out of 10
        $last = $points->slice(-8);
        $next = $last->count() >= 4 ? $last->avg('value') * 4 : null;
        // Weeks differ more than pure chance when breakdowns come in groups, then the range is wider
        $spread = $last->count() >= 4 ? 1.28 * sqrt(4 * max($last->avg('value'), $last->map(fn ($p) => ($p['value'] - $last->avg('value')) ** 2)->sum() / ($last->count() - 1))) : 0;
        return [
            'points' => $points, 'count' => $breaks->count(), 'mean' => $mean === null ? null : round($mean, 1), 'high' => $mean === null ? null : round($mean + 3 * sqrt($mean), 1),
            'trend' => $this->trend($points->pluck('value')), 'next' => $next === null ? null : round($next), 'from' => $next === null ? null : max(0, (int) floor($next - $spread)), 'to' => $next === null ? null : (int) ceil($next + $spread),
        ];
    }

    /** Avoidable stops by weekday and hour of the day. */
    protected function whenStopsHappen(): array
    {
        $rows = $this->stopQuery()->whereNotIn('reason', self::NORMAL)->selectRaw('WEEKDAY(started_at) as d, HOUR(started_at) as t, SUM(' . self::HOURS . ') as h')->groupByRaw('WEEKDAY(started_at), HOUR(started_at)')->toBase()->get();
        $grid = [];
        foreach ($rows as $r) {
            $grid[(int) $r->d][(int) $r->t] = round((float) $r->h, 1);
        }
        $byHour = $rows->groupBy('t')->map(fn ($g) => $g->sum('h'))->sortDesc();
        $total = $rows->sum('h');
        // Hours with next to nothing only make the table wide
        $times = $byHour->filter(fn ($h) => $h >= $total * .005)->keys()->map(fn ($v) => (int) $v)->sort()->values();
        return ['grid' => $grid, 'times' => $times, 'max' => max(0.1, (float) $rows->max('h')), 'total' => $total,
            'top' => $byHour->isEmpty() ? null : ['hour' => (int) $byHour->keys()->first(), 'share' => round($byHour->first() / $total * 100), 'fair' => round(100 / max(1, $times->count()))]];
    }

    /** Machines that broke at least three times, and how likely the next one is. Assumes breakdowns come at random, at the same rate as in the period. */
    protected function reliability(Collection $breaks, Collection $jobs): Collection
    {
        $hours = $this->efficiency->logs($this->filter())->groupBy('asset_id')->map(fn ($g) => $g->sum(fn ($l) => $l->num('hours_run')));
        $stopped = $jobs->where('source', '!=', 'preventive')->groupBy('asset_id');
        return $breaks->whereNotNull('asset_id')->groupBy('asset_id')->filter(fn ($g) => $g->count() >= 3)->map(fn ($g, $id) => [
            'asset' => $g->first()->asset, 'times' => $g->count(), 'every' => round($this->days / $g->count()), 'mtbf' => ($hours[$id] ?? 0) > 0 ? round($hours[$id] / $g->count()) : null,
            'repair' => round((float) ($stopped->get($id)?->avg('downtime_hours') ?? 0), 1), 'cost' => round((float) ($stopped->get($id)?->sum('actual_cost') ?? 0)),
            'chance' => (int) round((1 - exp(-30 * $g->count() / $this->days)) * 100), 'problem' => $g->countBy(fn ($r) => $r->problemCategory?->name ?? 'Not written')->sortDesc()->keys()->first(),
        ])->sortByDesc('chance')->values()->take(12);
    }

    protected function repairTimes(Collection $jobs): array
    {
        $v = $jobs->where('source', '!=', 'preventive')->pluck('downtime_hours')->map(fn ($x) => (float) $x)->filter()->sort()->values();
        $bins = [[0, 2, 'up to 2 h'], [2, 4, '2 – 4 h'], [4, 8, '4 – 8 h'], [8, 16, '8 – 16 h'], [16, 24, '16 – 24 h'], [24, INF, 'over 24 h']];
        return ['count' => $v->count(), 'half' => $this->percentile($v, 50), 'most' => $this->percentile($v, 90), 'sum' => $v->sum(), 'long' => $v->isEmpty() ? null : round($v->slice((int) floor($v->count() * .8))->sum() / max(.1, $v->sum()) * 100),
            'bins' => array_map(fn ($b) => ['label' => $b[2], 'n' => $v->filter(fn ($x) => $x > $b[0] && $x <= $b[1])->count()], $bins)];
    }

    /** Where finished requests spent their time: the usual (median) hours per step. */
    protected function waitingSteps(): array
    {
        $ids = MaintenanceRequest::whereBetween('closed_at', $this->range())->where('status', 'closed')->when($this->f['department_id'] ?? null, fn ($q, $v) => $q->where('department_id', $v))->pluck('id');
        $spent = [];
        foreach (History::where('model_type', MaintenanceRequest::class)->whereIn('model_id', $ids)->whereNotNull('to_status')->orderBy('id')->get(['model_id', 'from_status', 'to_status', 'created_at'])->groupBy('model_id') as $id => $moves) {
            $moves = $moves->filter(fn ($m) => $m->from_status !== $m->to_status)->values();
            foreach ($moves as $i => $m) {
                $stage = RequestTrackingService::stageFor($m->to_status);
                if (isset($moves[$i + 1]) && !in_array($stage, ['raised', 'closed'])) {
                    $spent[$stage][$id] = ($spent[$stage][$id] ?? 0) + $m->created_at->diffInMinutes($moves[$i + 1]->created_at) / 60;
                }
            }
        }
        $rows = collect(['inspection', 'assessment', 'approval', 'assignment', 'repair', 'verification'])->filter(fn ($k) => !empty($spent[$k]))->map(function ($k) use ($spent) {
            $v = collect($spent[$k])->sort()->values();
            return ['key' => $k, 'name' => ['inspection' => 'Look at the problem', 'assessment' => 'Repair plan and price', 'approval' => 'Approval', 'assignment' => 'Choose the technician', 'repair' => 'Repair', 'verification' => 'Test and close'][$k], 'half' => $this->percentile($v, 50), 'most' => $this->percentile($v, 90)];
        })->values();
        return ['count' => $ids->count(), 'rows' => $rows, 'office' => round($rows->where('key', '!=', 'repair')->sum('half'), 1), 'work' => (float) ($rows->firstWhere('key', 'repair')['half'] ?? 0)];
    }

    /** Hours to win if slow runs only reached the usual (median) speed of the same process on the same machine. */
    protected function processes(Collection $logs): Collection
    {
        return $logs->filter(fn ($l) => $l->process_id && $l->ratedPerHour() && $l->num('hours_run') > 0)->groupBy(fn ($l) => $l->process_id . '|' . $l->asset_id)->filter(fn ($g) => $g->unique('id')->count() >= 12)->map(function ($g) {
            $eff = fn ($l) => $l->num('output_quantity') / $l->ratedPerHour() / $l->num('hours_run') * 100;
            $v = $g->map($eff)->sort()->values();
            $half = $this->percentile($v, 50);
            return ['process' => $g->first()->process, 'asset' => $g->first()->asset, 'runs' => $g->unique('id')->count(), 'low' => round($this->percentile($v, 10)), 'half' => round($half), 'high' => round($this->percentile($v, 90)),
                'win' => round($g->sum(fn ($l) => $half > 0 ? max(0, $l->num('hours_run') * (1 - $eff($l) / $half)) : 0))];
        })->where('win', '>=', 1)->sortByDesc('win')->values()->take(10);
    }

    /** Do machines with a service plan break down less? Breakdowns per 1,000 running hours, both groups. */
    protected function serviceEffect(Collection $breaks): array
    {
        $with = PmPlan::where('is_active', true)->pluck('asset_id')->flip();
        $hours = ['with' => 0.0, 'without' => 0.0];
        $machines = ['with' => [], 'without' => []];
        foreach ($this->efficiency->logs($this->filter())->groupBy('asset_id') as $id => $g) {
            $k = $with->has($id) ? 'with' : 'without';
            $hours[$k] += $g->sum(fn ($l) => $l->num('hours_run'));
            $machines[$k][$id] = true;
        }
        $n = ['with' => 0, 'without' => 0];
        foreach ($breaks as $b) {
            foreach (['with', 'without'] as $k) {
                $n[$k] += isset($machines[$k][$b->asset_id]) ? 1 : 0;
            }
        }
        $rate = fn ($k) => $hours[$k] > 0 ? round($n[$k] / $hours[$k] * 1000, 2) : null;
        $z = $n['with'] && $n['without'] && $hours['with'] && $hours['without'] ? log(($n['with'] / $hours['with']) / ($n['without'] / $hours['without'])) / sqrt(1 / $n['with'] + 1 / $n['without']) : 0;
        return ['with' => ['machines' => count($machines['with']), 'breaks' => $n['with'], 'rate' => $rate('with')], 'without' => ['machines' => count($machines['without']), 'breaks' => $n['without'], 'rate' => $rate('without')], 'clear' => abs($z) >= 2, 'less' => $z < 0];
    }

    protected function cost(Collection $jobs): array
    {
        $ids = $jobs->modelKeys();
        $parts = StockTransaction::whereIn('work_order_id', $ids)->whereIn('type', ['issue', 'return'])->selectRaw("work_order_id, SUM(CASE WHEN type = 'issue' THEN quantity ELSE -quantity END * unit_cost) as v")->groupBy('work_order_id')->pluck('v', 'work_order_id');
        $labour = \DB::table('pm_work_order_labour')->whereIn('work_order_id', $ids)->selectRaw('work_order_id, SUM(hours * people * rate) as v')->groupBy('work_order_id')->pluck('v', 'work_order_id');
        $months = [];
        for ($m = Carbon::parse($this->f['from'])->startOfMonth(); $m->lte(Carbon::parse($this->f['to'])); $m->addMonth()) {
            $months[$m->format('Y-m')] = ['label' => $m->format('M Y'), 'parts' => 0.0, 'labour' => 0.0, 'other' => 0.0];
        }
        foreach ($jobs as $j) {
            $k = $j->closed_at->format('Y-m');
            $p = (float) ($parts[$j->id] ?? 0);
            $l = (float) ($labour[$j->id] ?? 0);
            $months[$k]['parts'] += $p;
            $months[$k]['labour'] += $l;
            $months[$k]['other'] += max(0, (float) $j->actual_cost - $p - $l);
        }
        $top = $jobs->whereNotNull('asset_id')->groupBy('asset_id')->map(fn ($g) => ['asset' => $g->first()->asset, 'cost' => (float) $g->sum('actual_cost'), 'jobs' => $g->count()])->where('cost', '>', 0)->sortByDesc('cost')->values();
        $sum = (float) $jobs->sum('actual_cost');
        return ['months' => array_values($months), 'total' => round($sum), 'top' => $top->take(8), 'five' => $sum > 0 ? round($top->take(5)->sum('cost') / $sum * 100) : null, 'parts' => round(array_sum(array_column($months, 'parts'))), 'labour' => round(array_sum(array_column($months, 'labour'))), 'other' => round(array_sum(array_column($months, 'other')))];
    }

    protected function departments(Collection $breaks, Collection $jobs): Collection
    {
        $b = $breaks->countBy('department_id');
        $c = $jobs->groupBy('department_id')->map(fn ($g) => (float) $g->sum('actual_cost'));
        return $this->efficiency->logs($this->filter())->groupBy(fn ($l) => (int) $l->asset?->department_id)->map(function ($g, $id) use ($b, $c) {
            $m = $this->efficiency->measure($g);
            return ['name' => $g->first()->asset?->department?->name ?? 'No department', 'machines' => $g->unique('asset_id')->count(), 'hours' => round($m['hours']), 'efficiency' => $m['efficiency'], 'lost' => $m['lost'], 'breaks' => (int) ($b[$id] ?? 0), 'cost' => round($c[$id] ?? 0)];
        })->sortByDesc('lost')->values();
    }

    /** What the reader has to know about the figures. */
    protected function howSure(Collection $logs, Collection $breaks, Collection $jobs): array
    {
        $runs = $logs->unique('id');
        $n = $runs->count();
        $noTime = $runs->filter(fn ($l) => !$l->ratedPerHour())->count();
        $odd = $runs->filter(fn ($l) => ($r = $l->ratedPerHour()) && $l->num('hours_run') > 0 && $l->num('output_quantity') / $r / $l->num('hours_run') > 1.5)->count();
        $repairs = $jobs->where('source', '!=', 'preventive')->whereNotNull('asset_id');
        return ['runs' => $n, 'breaks' => $breaks->count(), 'jobs' => $jobs->count(), 'notes' => array_values(array_filter([
            $noTime ? [round($noTime / $n * 100) . '% of the runs have no standard time, so they are not in the efficiency.', 'Write the standard time in Process times.'] : null,
            $odd ? [number_format($odd) . ' runs made more than one and a half times what is possible. The hours, the amount or the standard time may be wrong.', 'Check them in the monthly machine sheet.'] : null,
            ($x = $breaks->whereNull('problem_category_id')->count()) ? ["{$x} breakdowns have no kind of problem written.", 'Choose the problem when a request is made.'] : null,
            ($x = $repairs->filter(fn ($j) => !(float) $j->downtime_hours)->count()) ? ["{$x} repairs have no stopped hours written.", 'Write the hours when a repair is finished.'] : null,
            $breaks->count() < 20 ? ['There are only ' . $breaks->count() . ' breakdowns in this period. Conclusions about them are weak.', 'Choose a longer period.'] : null,
        ]))];
    }

    // ------------------------------------------------------------------ Conclusions

    /** @return array<int, array{0:string,1:string,2:string,3:string}> [what, explanation, what to do, kind: bad|warn|good|info], the most important first */
    protected function findings(array $r): array
    {
        $out = [];
        $add = function (float $weight, string $what, string $more, string $do, string $kind) use (&$out) {
            $out[] = [$weight, [$what, $more, $do, $kind]];
        };
        $t = $r['time'];
        if ($t['total'] > 0 && ($top = $t['rows']->where('avoidable', true)->first())) {
            $add(100, "Of every 100 machine hours, " . round($t['avoidable'] / $t['total'] * 100) . ' are lost for reasons that can be avoided.', "The biggest one: {$top['name']}, " . number_format($top['hours']) . ' hours.',
                ['slow' => 'Check speed, belts and worn parts of the machines in section 2.', 'no_material' => 'Plan the material one day before, so the machine does not wait.', 'no_worker' => 'Plan people for every machine in the morning.', 'power_cut' => 'Check if the generator or a backup line can carry the important machines.', 'breakdown' => 'Work on the machines in section 6 first.', 'repair' => 'Do small repairs together in the service, not one by one.'][$top['key']] ?? 'Write the exact reason at every stop.', 'bad');
        }
        $m = $r['machines'];
        if ($m['count'] >= 8) {
            $share = $m['few'] / $m['count'];
            $add(90, $share <= .4 ? "{$m['few']} of {$m['count']} machines cause 80% of the lost hours." : "The lost hours are spread over many machines: {$m['few']} of {$m['count']} make up 80%.", 'The first one is ' . $m['rows'][0]['asset']->name . ' (' . $m['rows'][0]['asset']->asset_code . ') with ' . number_format($m['rows'][0]['hours']) . ' hours.',
                $share <= .4 ? 'Start with these few. Work on the others brings little.' : 'One machine alone will not change much. Look for a common reason: material, people, power or standard times.', $share <= .4 ? 'warn' : 'info');
        }
        $w = $r['weeks'];
        if ($w['trend']['clear'] ?? false) {
            $up = $w['trend']['slope'] > 0;
            $add(80, 'Efficiency is ' . ($up ? 'getting better' : 'getting worse') . ': about ' . round(abs($w['trend']['slope']) * 4.3, 1) . ' points a month.', 'This is more than the usual up and down from week to week.', $up ? 'Keep on with what was changed.' : 'Look at the machines in section 2 that became slower.', $up ? 'good' : 'bad');
        } elseif (($w['points'] ?? collect())->count() >= 8) {
            $add(40, 'Efficiency did not really change in this period. It is about ' . round($w['mean']) . '%.', 'The ups and downs from week to week are normal (' . round($w['mean'] - $w['wide']) . '% to ' . round($w['mean'] + $w['wide']) . '%).', 'Do not react to one bad week. Something has to be changed to make it better.', 'info');
        }
        $b = $r['breaks'];
        if ($b['trend']['clear'] ?? false) {
            $up = $b['trend']['slope'] > 0;
            $add(78, 'Breakdowns are ' . ($up ? 'increasing' : 'decreasing') . ' from week to week.', $b['next'] !== null ? "Expect {$b['from']} to {$b['to']} in the next 4 weeks." : '', $up ? 'Bring the service of the machines in section 6 forward.' : 'Keep on with the services on time.', $up ? 'bad' : 'good');
        } elseif ($b['next'] !== null && $b['to'] - $b['from'] <= 1.5 * $b['next']) { // a wider range says nothing
            $add(45, "Expect {$b['from']} to {$b['to']} breakdowns in the next 4 weeks.", "The last weeks had about " . round($b['next'] / 4, 1) . ' a week, without a clear change.', 'Have parts and people ready for that many.', 'info');
        }
        if ($b['high'] !== null && $b['mean'] >= 1 && ($odd = $b['points']->filter(fn ($x) => $x['value'] > $b['high'])->last())) {
            $add(77, "In the week from {$odd['label']} there were {$odd['value']} breakdowns.", 'More than ' . floor($b['high']) . ' in one week is not normal here.', 'Find out what was different in that week.', 'warn');
        }
        if ($p = $r['problems']->firstWhere('name', '!=', 'Not written')) {
            $parts = $p['parts']->pluck('spare.name')->filter()->join(', ');
            $add(70, "The most common problem is {$p['name']}: {$p['times']} times on {$p['machines']} machines.", $p['hours'] > 0 ? 'It stopped machines for ' . number_format($p['hours']) . ' hours.' : '', $parts ? "Keep these parts in stock: {$parts}." : 'Add this point to the service checklist.', 'warn');
        }
        if ($x = $r['reliability']->first()) {
            $add(75, "{$x['asset']?->name} breaks down about every {$x['every']} days.", "The chance of a breakdown in the next 30 days is about {$x['chance']}%. Usual problem: {$x['problem']}.", $x['cost'] > 0 ? 'Check it now. Repairs of ' . money($x['cost'], 0) . ' were paid in this period, so compare that with a big repair or a new machine.' : 'Check it now, before it stops by itself.', 'bad');
        }
        $s = $r['steps'];
        if ($s['count'] >= 10 && $s['rows']->isNotEmpty()) {
            $slow = $s['rows']->where('key', '!=', 'repair')->sortByDesc('half')->first();
            if ($slow && $s['office'] > $s['work']) {
                $add(72, 'Requests wait longer than the repair takes: ' . $this->hours($s['office']) . ' waiting, ' . $this->hours($s['work']) . ' of work.', "The slowest step is \"{$slow['name']}\": usually " . $this->hours($slow['half']) . ', sometimes ' . $this->hours($slow['most']) . '.', $slow['key'] === 'approval' ? 'Let small repairs start without an approval (General settings: small repairs up to this amount).' : 'Agree who does this step, and who does it when that person is away.', 'warn');
            }
        }
        if ($part = $r['waits']->firstWhere('key', 'part')) {
            $add(74, 'Repairs waited ' . number_format($part['hours']) . ' hours for spare parts.', $part['parts']->isNotEmpty() ? 'Mostly for: ' . $part['parts']->join(', ') . '.' : "{$part['times']} times.", 'See "What to buy and keep" for the numbers of every part.', 'bad');
        }
        $win = $r['processes']->sum('win');
        if ($win >= 10) {
            $x = $r['processes']->first();
            $add(65, number_format($win) . ' machine hours can be won without buying anything.', "Slow runs only have to reach the usual speed of the same work. Most at {$x['process']?->name} on {$x['asset']?->name}: {$x['win']} hours.", 'Compare a good and a slow run there: people, material, settings.', 'good');
        }
        $v = $r['service'];
        if ($v['clear']) {
            $add(60, 'Machines with a service plan break down ' . ($v['less'] ? 'less' : 'more') . " often: {$v['with']['rate']} against {$v['without']['rate']} times in 1,000 hours.", 'This shows that both go together. It does not prove that one is the reason for the other.', $v['less'] ? 'Make plans for the machines without one.' : 'Most likely the plans were made for the machines that were already bad. Check if the service does the right things.', $v['less'] ? 'good' : 'warn');
        }
        $k = $r['when'];
        if ($k['top'] && $k['top']['share'] >= 1.6 * $k['top']['fair']) {
            $h = $k['top']['hour'];
            $add(55, "Many stops begin between {$h}:00 and " . ($h + 1) . ":00: {$k['top']['share']}% of the lost hours.", "With an even day it would be about {$k['top']['fair']}%.", 'Look at what happens at that time: start of work, change of people, material.', 'info');
        }
        $c = $r['cost'];
        if ($c['five'] !== null && $c['five'] >= 40 && $c['top']->count() > 8 - 1) {
            $add(50, "Five machines take {$c['five']}% of the repair cost.", 'They are in section 9.', 'Look at these first when you plan the budget.', 'info');
        }
        usort($out, fn ($a, $b) => $b[0] <=> $a[0]);
        return array_column($out, 1);
    }

    // ------------------------------------------------------------------ Statistics

    /** Value below which $p percent of the sorted list lie. */
    public function percentile(Collection $sorted, float $p): ?float
    {
        $n = $sorted->count();
        if (!$n) {
            return null;
        }
        $at = ($n - 1) * $p / 100;
        $a = (int) floor($at);
        $b = min($n - 1, $a + 1);
        return round($sorted[$a] + ($sorted[$b] - $sorted[$a]) * ($at - $a), 1);
    }

    /** Average, and the limits of normal ups and downs: 2.66 x the average step from one value to the next. */
    public function normalRange(Collection $v): array
    {
        $v = $v->values();
        if ($v->count() < 2) {
            return ['mean' => $v->first(), 'low' => null, 'high' => null, 'outside' => []];
        }
        $steps = $v->slice(1)->map(fn ($x, $i) => abs($x - $v[$i - 1]))->avg();
        $mean = $v->avg();
        $low = $mean - 2.66 * $steps;
        $high = $mean + 2.66 * $steps;
        return ['mean' => round($mean, 1), 'low' => round($low, 1), 'high' => round($high, 1), 'outside' => $v->filter(fn ($x) => $x < $low || $x > $high)->keys()->all()];
    }

    /** Straight line through the values. "clear" = the slope is more than twice its own uncertainty. */
    public function trend(Collection $v): ?array
    {
        $v = $v->values();
        $n = $v->count();
        if ($n < 8) {
            return null;
        }
        $mx = ($n - 1) / 2;
        $my = $v->avg();
        $sxx = $sxy = 0;
        foreach ($v as $x => $y) {
            $sxx += ($x - $mx) ** 2;
            $sxy += ($x - $mx) * ($y - $my);
        }
        $slope = $sxy / $sxx;
        $rest = $v->map(fn ($y, $x) => ($y - $my - $slope * ($x - $mx)) ** 2)->sum();
        $error = sqrt($rest / ($n - 2) / $sxx);
        return ['slope' => round($slope, 3), 'clear' => $error > 0 ? abs($slope / $error) > 2.1 : abs($slope) > 0];
    }

    // ------------------------------------------------------------------ Data of the period

    protected const HOURS = 'COALESCE(hours, TIMESTAMPDIFF(MINUTE, started_at, COALESCE(ended_at, started_at)) / 60)';

    protected function filter(): array
    {
        return ['from' => $this->f['from'], 'to' => $this->f['to'], 'department_id' => $this->f['department_id'] ?? null] + (!empty($this->f['none']) ? ['asset_id' => -1] : []);
    }

    protected function range(): array
    {
        return [$this->f['from'] . ' 00:00:00', $this->f['to'] . ' 23:59:59'];
    }

    protected function stopQuery()
    {
        return MachineStop::query()->whereBetween('started_at', $this->range())->where('reason', '!=', 'day_end')->when($this->assetIds !== null, fn ($q) => $q->whereIn('asset_id', $this->assetIds));
    }

    /** asset, reason => hours */
    protected function stops(): Collection
    {
        return $this->stopQuery()->selectRaw('asset_id, reason, SUM(' . self::HOURS . ') as h, COUNT(*) as n')->groupBy('asset_id', 'reason')->toBase()->get()->each(fn ($r) => $r->h = (float) $r->h);
    }

    protected function breakdowns()
    {
        return MaintenanceRequest::where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled', 'draft'])->whereBetween('request_date', $this->range())->when($this->assetIds !== null, fn ($q) => $q->where('department_id', $this->f['department_id']));
    }

    protected function jobs()
    {
        return WorkOrder::where('status', 'closed')->whereBetween('closed_at', $this->range())->when($this->assetIds !== null, fn ($q) => $q->where('department_id', $this->f['department_id']));
    }

    public function hours(?float $h): string
    {
        return $h === null ? '-' : ($h < 1 ? round($h * 60) . ' minutes' : ($h < 48 ? round($h, 1) . ' hours' : round($h / 24, 1) . ' days'));
    }

    /** First day with any work in the app, to know if a period before can be compared. */
    public static function firstDay(): ?string
    {
        return collect([CapacityLog::min('log_date'), MaintenanceRequest::min('request_date')])->filter()->map(fn ($d) => substr((string) $d, 0, 10))->min();
    }
}
