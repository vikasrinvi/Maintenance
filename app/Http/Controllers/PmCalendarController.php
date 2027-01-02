<?php

namespace App\Http\Controllers;

use App\Models\PmPlan;
use App\Models\PmSchedule;
use Carbon\Carbon;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;

/** Month view of preventive maintenance: done, open, due, and the expected repeats. */
class PmCalendarController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $month = Carbon::parse(($request->input('month') ?: now()->format('Y-m')) . '-01')->startOfDay();
        $from  = $month->copy()->startOfWeek();
        $to    = $month->copy()->endOfMonth()->endOfWeek();
        $events = [];

        foreach (PmSchedule::with('plan.asset')->where('status', '!=', 'skipped')->whereBetween('due_date', [$from, $to])->get() as $s) {
            if (!$s->plan) {
                continue;
            }
            $state = $s->status === 'completed' ? 'done' : ($s->due_date->lt(today()) ? 'overdue' : 'open');
            $events[$s->due_date->toDateString()][] = ['state' => $state, 'plan' => $s->plan];
        }

        foreach (PmPlan::with(['asset', 'openSchedule'])->where('is_active', true)->whereNotNull('next_due_date')->get() as $plan) {
            $date = $plan->next_due_date->copy();
            $first = !$plan->openSchedule; // an open schedule is already shown above
            $step = (int) $plan->interval_days;
            for ($i = 0; $i < 400 && $date->lte($to); $i++) {
                if ($date->gte($from) && ($i > 0 || $first)) {
                    $events[$date->toDateString()][] = ['state' => $i ? 'expected' : ($date->lt(today()) ? 'overdue' : 'due'), 'plan' => $plan];
                }
                if ($step < 1) {
                    break;
                }
                $date->addDays($step);
            }
        }

        ksort($events);
        $name = ['done' => 'Done', 'overdue' => 'Late', 'open' => 'Open', 'due' => 'Due', 'expected' => 'Expected'];
        app(PageTools::class)->table('pm-calendar', 'Service calendar ' . $month->format('F Y'), ['date' => 'Date', 'machine' => 'Machine', 'code' => 'Code', 'service' => 'Service', 'state' => 'Status'],
            collect($events)->flatMap(fn ($list, $date) => array_map(fn ($e) => ['date' => show_date($date), 'machine' => $e['plan']->asset?->name, 'code' => $e['plan']->asset?->asset_code, 'service' => $e['plan']->name, 'state' => $name[$e['state']]], $date >= $month->toDateString() && $date <= $month->copy()->endOfMonth()->toDateString() ? $list : []))->all());

        return view('pm.calendar', compact('month', 'from', 'to', 'events'));
    }
}
