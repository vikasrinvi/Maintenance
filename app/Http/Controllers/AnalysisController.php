<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Department;
use App\Services\AnalysisService;
use App\Services\EntityContext;
use App\Services\ReportExportService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Analysis report: conclusions first, then the figures behind them. Print or PDF from the browser, tables to Excel. */
class AnalysisController extends Controller
{
    public const PERIODS = ['3m' => 'Last 3 months', '6m' => 'Last 6 months', '12m' => 'Last 12 months'];

    public function __invoke(Request $request, AnalysisService $service)
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from|before_or_equal:today', 'department_id' => 'nullable|integer']);
        $limit = $request->user()->departmentLimit();
        $department = $limit ?? ($request->integer('department_id') ?: null);
        $period = $request->input('from') ? 'custom' : (isset(self::PERIODS[$request->period]) ? $request->period : '6m');
        $to = $period === 'custom' && $request->input('to') ? Carbon::parse($request->input('to')) : today();
        $from = $period === 'custom' ? Carbon::parse($request->input('from')) : today()->subMonthsNoOverflow((int) $period)->addDay();
        if ($from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(366);
        }
        $days = $from->diffInDays($to) + 1;
        $f = ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'department_id' => $department, 'none' => $limit === 0];
        $before = ['from' => $from->copy()->subDays($days)->toDateString(), 'to' => $from->copy()->subDay()->toDateString()] + $f;
        $first = AnalysisService::firstDay();

        $data = [
            'r' => $service->report($f), 'now' => $service->headline($f), 'old' => $first && $first <= Carbon::parse($before['from'])->addDays(7)->toDateString() ? $service->headline($before) : null,
            'f' => $f, 'period' => $period, 'locked' => $limit !== null, 'department' => $department ? Department::find($department) : null, 'company' => app(EntityContext::class)->label(), 'target' => (float) setting('pm.efficiency_target', 85),
            'departments' => Department::whereIn('id', Asset::whereNotNull('department_id')->distinct()->pluck('department_id'))->orderBy('name')->get(['id', 'name']),
        ];
        return $request->query('export') === 'csv' ? $this->csv($data) : view('analysis', $data);
    }

    protected function csv(array $d)
    {
        $r = $d['r'];
        $name = fn ($a) => $a ? $a->name . ' (' . $a->asset_code . ')' : '-';
        $table = fn (string $title, array $columns, $rows) => ['title' => $title, 'columns' => $columns, 'rows' => collect($rows)->values()->all(), 'none' => 'Nothing in this period'];
        return ReportExportService::csvSections('Analysis report ' . $d['f']['from'] . ' to ' . $d['f']['to'], [$d['company'], 'Analysis report, ' . show_date($d['f']['from']) . ' to ' . show_date($d['f']['to']) . ($d['department'] ? ', ' . $d['department']->name : '')], [
            $table('What the figures say', ['a' => 'Finding', 'b' => 'Explanation', 'c' => 'What to do'], array_map(fn ($x) => ['a' => $x[0], 'b' => $x[1], 'c' => $x[2]], $r['findings'])),
            $table('Where the machine hours go', ['name' => 'What', 'hours' => 'Hours', 'share' => 'Share %'], $r['time']['rows']->map(fn ($x) => ['hours' => round($x['hours'], 1)] + $x)),
            $table('Machines with the most lost hours', ['m' => 'Machine', 'd' => 'Department', 'hours' => 'Lost hours', 'stopped' => 'Stopped', 'slow' => 'Too slow', 'efficiency' => 'Efficiency %', 'all' => 'Added up %', 'why' => 'Main reason'], $r['machines']['rows']->map(fn ($x) => ['m' => $name($x['asset']), 'd' => $x['asset']->department?->name] + $x)),
            $table('Efficiency by week', ['label' => 'Week from', 'value' => 'Efficiency %'], $r['weeks']['points']),
            $table('Breakdowns by week', ['label' => 'Week from', 'value' => 'Breakdowns'], $r['breaks']['points']),
            $table('Usual problems', ['name' => 'Problem', 'times' => 'Times', 'machines' => 'Machines', 'hours' => 'Hours stopped', 'cost' => 'Cost', 'fix' => 'Usual repair', 'p' => 'Parts'], $r['problems']->map(fn ($x) => ['p' => $x['parts']->pluck('spare.name')->join(', ')] + $x)),
            $table('Machines that break down again and again', ['m' => 'Machine', 'times' => 'Breakdowns', 'every' => 'Every (days)', 'mtbf' => 'Running hours between', 'repair' => 'Hours per repair', 'cost' => 'Cost', 'chance' => 'Chance in 30 days %', 'problem' => 'Usual problem'], $r['reliability']->map(fn ($x) => ['m' => $name($x['asset'])] + $x)),
            $table('Time of every step', ['name' => 'Step', 'half' => 'Usually (hours)', 'most' => '9 of 10 within (hours)'], $r['steps']['rows']),
            $table('Hours to win', ['a' => 'Process', 'm' => 'Machine', 'runs' => 'Runs', 'low' => 'Slow run %', 'half' => 'Usual %', 'high' => 'Good run %', 'win' => 'Hours to win'], $r['processes']->map(fn ($x) => ['a' => $x['process']?->name, 'm' => $name($x['asset'])] + $x)),
            $table('Departments', ['name' => 'Department', 'machines' => 'Machines', 'hours' => 'Hours run', 'efficiency' => 'Efficiency %', 'lost' => 'Hours too slow', 'breaks' => 'Breakdowns', 'cost' => 'Repair cost'], $r['departments']),
            $table('Repair cost by month', ['label' => 'Month', 'parts' => 'Parts', 'labour' => 'Labour', 'other' => 'Supplier and other'], array_map(fn ($x) => array_map(fn ($v) => is_float($v) ? round($v) : $v, $x), $r['cost']['months'])),
        ]);
    }
}
