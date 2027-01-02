<?php

namespace App\Http\Controllers;

use App\Services\DailyReportService;
use Carbon\Carbon;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;

/** Report of one day: on screen, for Excel, and as a PDF to print or send. */
class DailyReportController extends Controller
{
    public function __invoke(Request $request, DailyReportService $service)
    {
        $request->validate(['date' => 'nullable|date|before_or_equal:today']);
        $date = Carbon::parse($request->query('date') ?: today());
        $report = $service->for($date, $request->user()->departmentLimit());
        app(PageTools::class)->tables('daily-report', 'Daily report ' . $date->format('d M Y'), fn () => [
            ['title' => 'Registers', 'columns' => ['name' => 'Register', 'total' => 'Total', 'ok' => 'Working', 'off' => 'Off', 'problem' => 'Problem', 'open' => 'Not checked'], 'rows' => $report['registers']->map(fn ($r) => ['name' => $r['register']->name] + $r)->all()],
            ...array_map(fn ($t) => $t + ['none' => 'Nothing on this day'], collect($report['sections'])->all()),
        ], ['lead' => [$date->format('l')], 'sign' => 'Filled by | Supervisor | Manager']);

        return view('registers.report', $report + ['date' => $date]);
    }
}
