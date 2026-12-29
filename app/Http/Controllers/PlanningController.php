<?php

namespace App\Http\Controllers;

use App\Services\PlanningService;
use App\Services\ReportExportService;
use Illuminate\Http\Request;

/** Future planning: the coming 30, 60 or 90 days. */
class PlanningController extends Controller
{
    public const DAYS = [30 => 'Next 30 days', 60 => 'Next 60 days', 90 => 'Next 90 days'];

    public function __invoke(Request $request, PlanningService $planning)
    {
        $days = isset(self::DAYS[(int) $request->query('days')]) ? (int) $request->query('days') : 30;
        $user = $request->user();
        $limit = $user->departmentLimit();
        $items = $planning->items($days, $user, $limit);
        $parts = $user->hasPermission('pm.stock.view') ? $planning->parts($days) : collect();
        $risks = $user->hasPermission('pm.assets.view') ? $planning->risks($days, $limit) : collect();

        if ($request->query('export') === 'csv') {
            return ReportExportService::csvSections('Future planning ' . now()->format('d-m-Y'), [self::DAYS[$days] . ', from ' . today()->format('d M Y')], [
                ['title' => 'Planned work', 'columns' => ['date' => 'Date', 'kind' => 'Kind', 'title' => 'What', 'detail' => 'Details', 'cost' => 'Cost'],
                 'rows' => $items->map(fn ($i) => ['date' => $i['date']->format('d-m-Y'), 'kind' => PlanningService::KINDS[$i['kind']][0], 'title' => $i['title'], 'detail' => $i['detail'], 'cost' => $i['cost'] ?: ''])->all()],
                ['title' => 'Spare parts to buy', 'columns' => ['name' => 'Part', 'stock' => 'In store', 'month' => 'Used in a month', 'left' => 'Days left', 'order' => 'Buy', 'cost' => 'Cost'],
                 'rows' => $parts->map(fn ($p) => ['name' => $p['spare']->name] + $p)->all()],
                ['title' => 'Machines that may stop', 'columns' => ['name' => 'Machine', 'times' => 'Breakdowns in a year', 'gap' => 'Usual days between', 'next' => 'Likely around'],
                 'rows' => $risks->map(fn ($r) => ['name' => $r['asset']->name, 'next' => $r['next']->format('d-m-Y')] + $r)->all()],
            ]);
        }
        return view('planning', ['days' => $days, 'items' => $items, 'parts' => $parts, 'risks' => $risks, 'weeks' => $planning->weeks($items, $days), 'costs' => $planning->costs($items, intdiv($days, 30), $limit)]);
    }
}
