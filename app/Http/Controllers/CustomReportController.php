<?php

namespace App\Http\Controllers;

use App\Models\CustomReport;
use App\Services\ReportBuilder;
use App\Services\ReportExportService;
use Illuminate\Http\Request;

/** Build your own report: choose data, columns, filters and grouping, then view, export or save. */
class CustomReportController extends Controller
{
    public function build(Request $request)
    {
        $saved = $request->query('saved') ? CustomReport::visibleTo($request->user())->find($request->query('saved')) : null;
        return $this->show($request, $request->has('dataset') ? $request->query() : ($saved?->definition ?? []), $saved, true);
    }

    public function view(Request $request, CustomReport $customReport)
    {
        abort_unless($customReport->is_shared || $customReport->user_id === $request->user()->id, 403);
        abort_unless(isset(ReportBuilder::available()[$customReport->dataset]), 403, 'You do not have permission to see this data.');
        return $this->show($request, $customReport->definition, $customReport, false);
    }

    protected function show(Request $request, array $input, ?CustomReport $saved, bool $editing)
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $from = $request->input('from') ?: now()->subMonths(3)->startOfMonth()->toDateString();
        $to   = $request->input('to') ?: now()->toDateString();
        $definition = ReportBuilder::clean($input);
        $sets = ReportBuilder::available();
        $title = $saved?->name ?? $sets[$definition['dataset']]['title'];
        $run = !$editing || $request->has('dataset') || $saved;
        $data = $run ? ReportBuilder::run($definition, $from, $to) : null;

        if ($data && $request->export === 'csv') {
            return ReportExportService::csv($title, $data['columns'], $data['rows'], $data['totals']);
        }
        if ($data && $request->export === 'pdf') {
            if (count($data['rows']) > 1500) {
                flash_toast('warning', 'This report has more than 1,500 rows. Please use Excel, or choose a shorter period.');
                return redirect()->to($request->fullUrlWithoutQuery('export'));
            }
            return ReportExportService::pdf($title, $data['columns'], $data['rows'], compact('from', 'to'), $data['totals']);
        }
        return view('reports.builder', compact('definition', 'sets', 'data', 'from', 'to', 'saved', 'title', 'editing') + [
            'mayEdit' => $request->user()->hasPermission('pm.reports.build'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'definition' => 'required|json', 'saved_id' => 'nullable|integer']);
        $definition = ReportBuilder::clean(json_decode($data['definition'], true) ?: []);
        $values = ['name' => $data['name'], 'dataset' => $definition['dataset'], 'definition' => $definition, 'is_shared' => $request->boolean('is_shared')];

        $report = !empty($data['saved_id']) ? CustomReport::where('user_id', $request->user()->id)->find($data['saved_id']) : null;
        $report ? $report->update($values) : $report = CustomReport::create($values + ['user_id' => $request->user()->id]);

        flash_toast('success', 'Report saved. You can find it under Reports.');
        return redirect()->route('reports.custom.view', $report);
    }

    public function destroy(Request $request, CustomReport $customReport)
    {
        abort_unless($customReport->user_id === $request->user()->id || $request->user()->isSuperAdmin(), 403);
        $customReport->delete();
        flash_toast('success', 'Report deleted.');
        return redirect()->route('reports.index');
    }
}
