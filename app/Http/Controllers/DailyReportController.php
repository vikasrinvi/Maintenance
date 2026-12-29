<?php

namespace App\Http\Controllers;

use App\Services\DailyReportService;
use App\Services\EntityContext;
use App\Services\ReportExportService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Report of one day: on screen, for Excel, and as a PDF to print or send. */
class DailyReportController extends Controller
{
    public function __invoke(Request $request, DailyReportService $service)
    {
        $request->validate(['date' => 'nullable|date|before_or_equal:today', 'export' => 'nullable|in:csv,pdf']);
        $date = Carbon::parse($request->query('date') ?: today());
        $report = $service->for($date, $request->user()->departmentLimit());
        $title = 'Daily report ' . $date->format('d-m-Y');
        $lead = [app(EntityContext::class)->label(), 'Daily maintenance report, ' . $date->format('l d M Y')];

        return match ($request->query('export')) {
            'csv'   => ReportExportService::csvSections($title, $lead, $report['sections']),
            'pdf'   => ReportExportService::pdfSections($title, $lead, $report),
            default => view('registers.report', $report + ['date' => $date]),
        };
    }
}
