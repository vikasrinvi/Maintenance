<?php

namespace App\Services;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\Calibration;
use App\Models\Compliance;
use App\Models\MaintenanceRequest;
use App\Models\MeetingAction;
use App\Models\PmPlan;
use App\Models\Purchase;
use App\Models\Spare;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * What comes next: planned work by date, spare parts that will run out, machines that are likely to
 * break down, and what all this may cost. Worked out from what is in the app, nothing is guessed in.
 */
class PlanningService
{
    /** Kind => [name, icon, permission to see it] */
    public const KINDS = [
        'service'     => ['Machine service', 'bi-wrench', 'pm.pm.view'],
        'repair'      => ['Repair job', 'bi-tools', 'pm.workorders.view'],
        'visit'       => ['Supplier visit', 'bi-person-badge', 'pm.amc.view'],
        'contract'    => ['Contract ends', 'bi-file-earmark-text', 'pm.amc.view'],
        'inspection'  => ['Inspection', 'bi-patch-check', 'pm.compliance.view'],
        'calibration' => ['Calibration', 'bi-rulers', 'pm.compliance.view'],
        'delivery'    => ['Things to come', 'bi-truck', 'pm.purchase.view'],
        'meeting'     => ['From a meeting', 'bi-people', 'pm.meetings.view'],
    ];

    /** Planned things until $days from now, late ones first. */
    public function items(int $days, User $user, ?int $departmentId = null): Collection
    {
        $end = today()->addDays($days);
        $items = collect();
        $can = fn (string $kind) => $user->hasPermission(self::KINDS[$kind][2]);
        $machine = fn ($q) => $q->when($departmentId !== null, fn ($w) => $w->whereHas('asset', fn ($a) => $a->where('department_id', $departmentId)));
        $add = function (string $kind, $date, ?string $title, ?string $detail, float $cost, ?string $url) use ($items) {
            $date = Carbon::parse($date)->startOfDay();
            $items->push(['kind' => $kind, 'date' => $date, 'late' => $date->lt(today()), 'title' => $title, 'detail' => $detail, 'cost' => $cost, 'url' => $url]);
        };

        if ($can('service')) {
            foreach (PmPlan::with('asset')->tap($machine)->where('is_active', true)->whereNotNull('next_due_date')->whereDate('next_due_date', '<=', $end)->get() as $p) {
                // The same service comes again and again until the end of the period
                $every = $p->trigger_type !== 'running_hours' ? (int) $p->interval_days : 0;
                for ($day = $p->next_due_date->copy(), $i = 0; $day->lte($end) && $i < 400; $day = $day->copy()->max(today())->addDays($every), $i++) {
                    $add('service', $day, $p->asset?->name, $p->name, (float) $p->estimated_cost, route('pm.plans.show', $p));
                    if ($every < 1) {
                        break;
                    }
                }
            }
        }
        if ($can('repair')) {
            foreach (WorkOrder::with('asset')->when($departmentId !== null, fn ($q) => $q->where('department_id', $departmentId))->whereNotIn('status', ['closed', 'cancelled'])->where('source', '!=', 'preventive')->whereNotNull('planned_end')->whereDate('planned_end', '<=', $end)->get() as $w) {
                $add('repair', $w->planned_end, $w->asset?->name ?? $w->subject, $w->wo_no, (float) $w->estimated_cost, route('work-orders.show', $w));
            }
        }
        // Contracts, purchases and meetings belong to the whole company, not to one department
        if ($can('visit') && $departmentId === null) {
            foreach (AmcContract::with(['vendor', 'visits'])->where('status', 'active')->get() as $c) {
                foreach ($c->visits->where('status', 'scheduled')->filter(fn ($v) => $v->scheduled_date->lte($end)) as $v) {
                    $add('visit', $v->scheduled_date, $c->vendor?->name, $c->name, 0, route('amc.show', $c));
                }
                if ($c->end_date->lte($end)) {
                    $add('contract', $c->end_date, $c->name, $c->vendor?->name, (float) $c->contract_value, route('amc.show', $c));
                }
            }
        }
        if ($can('inspection')) {
            foreach (Compliance::with('asset')->tap($machine)->whereDate('next_due_date', '<=', $end)->get() as $c) {
                $add('inspection', $c->next_due_date, $c->inspection_name, $c->asset?->name, 0, route('compliances.show', $c));
            }
            foreach (Calibration::tap($machine)->whereDate('next_due_date', '<=', $end)->get() as $c) {
                $add('calibration', $c->next_due_date, $c->instrument_name, $c->instrument_code, 0, route('calibrations.show', $c));
            }
        }
        if ($can('delivery') && $departmentId === null) {
            foreach (Purchase::with('vendor')->where('status', 'ordered')->whereNotNull('expected_date')->whereDate('expected_date', '<=', $end)->get() as $p) {
                $add('delivery', $p->expected_date, $p->title, $p->vendor?->name, (float) $p->amount, route('purchases.show', $p));
            }
        }
        if ($can('meeting') && $departmentId === null) {
            foreach (MeetingAction::with('meeting')->whereHas('meeting')->whereNull('done_at')->whereNotNull('due_date')->whereDate('due_date', '<=', $end)->get() as $a) {
                $add('meeting', $a->due_date, $a->task, $a->person, 0, route('meetings.show', $a->meeting_id));
            }
        }
        return $items->sortBy(fn ($i) => $i['date']->toDateString())->values();
    }

    /** Things to do in each of the coming weeks; what is late counts in this week. */
    public function weeks(Collection $items, int $days): array
    {
        $out = [];
        for ($d = today(), $i = 0; $d->lte(today()->addDays($days)); $d = $d->copy()->addDays(7), $i++) {
            $to = $d->copy()->addDays(6);
            $in = $items->filter(fn ($x) => $i === 0 ? $x['date']->lte($to) : $x['date']->betweenIncluded($d, $to));
            $service = $in->whereIn('kind', ['service', 'repair'])->count();
            $out[] = ['label' => $i === 0 ? 'This week' : $d->format('d M'), 'service' => $service, 'other' => $in->count() - $service];
        }
        return $out;
    }

    /** Parts that will be used up, from what was given out in the last 90 days. */
    public function parts(int $days): Collection
    {
        $used = StockTransaction::whereIn('type', ['issue', 'return'])->where('transaction_date', '>=', today()->subDays(90)->toDateString())
            ->selectRaw("spare_id, SUM(CASE WHEN type = 'issue' THEN quantity ELSE -quantity END) as q")->groupBy('spare_id')->pluck('q', 'spare_id');
        return Spare::where('is_active', true)->get()->map(function ($s) use ($used, $days) {
            $perDay = max(0, (float) ($used[$s->id] ?? 0)) / 90;
            $left = $perDay > 0 ? (int) floor(max(0, $s->current_stock) / $perDay) : null;
            // Enough for the period, and the reserve is still there at the end
            $order = (int) ceil(max(0, $perDay * $days + $s->reorder_level - $s->current_stock));
            return ['spare' => $s, 'stock' => (float) $s->current_stock, 'month' => round($perDay * 30, 1), 'left' => $left, 'order' => $order, 'cost' => $order * (float) $s->unit_cost, 'low' => $s->current_stock <= $s->reorder_level];
        })->filter(fn ($r) => $r['order'] > 0 && ($r['low'] || ($r['left'] !== null && $r['left'] <= $days)))->sortBy(fn ($r) => $r['left'] ?? ($r['stock'] > 0 ? 998 : -1))->values();
    }

    /** Machines that broke down at least three times in a year: the next time is likely one usual gap after the last. */
    public function risks(int $days, ?int $departmentId = null): Collection
    {
        $dates = MaintenanceRequest::whereNotNull('asset_id')->where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled'])->where('request_date', '>=', today()->subYear())
            ->when($departmentId !== null, fn ($q) => $q->where('department_id', $departmentId))->orderBy('request_date')->get(['asset_id', 'request_date'])->groupBy('asset_id')->filter(fn ($g) => $g->count() >= 3);
        $assets = Asset::with('department')->whereIn('id', $dates->keys())->get()->keyBy('id');
        return $dates->map(function ($g, $id) use ($assets) {
            $first = $g->first()->request_date; $last = $g->last()->request_date;
            $gap = max(1, (int) round($first->diffInDays($last) / ($g->count() - 1)));
            return ['asset' => $assets->get($id), 'times' => $g->count(), 'gap' => $gap, 'last' => $last, 'next' => $last->copy()->startOfDay()->addDays($gap)->max(today())];
        })->filter(fn ($r) => $r['asset'] && $r['next']->lte(today()->addDays($days)))->sortBy(fn ($r) => $r['next']->timestamp)->values();
    }

    /** Expected cost of the next months: planned things by date, plus the usual cost of repairs. */
    public function costs(Collection $items, int $months, ?int $departmentId = null): array
    {
        $from = today()->subDays(90);
        $repairs = (float) WorkOrder::where('status', 'closed')->where('source', '!=', 'preventive')->where('closed_at', '>=', $from)->when($departmentId !== null, fn ($q) => $q->where('department_id', $departmentId))->sum('actual_cost') / 3;
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $start = today()->addDays($i * 30); $to = $start->copy()->addDays(29);
            $in = $items->filter(fn ($x) => $i === 0 ? $x['date']->lte($to) : $x['date']->betweenIncluded($start, $to));
            $out[] = ['label' => $start->format('d M') . ' – ' . $to->format('d M'), 'planned' => round($in->whereNotIn('kind', ['repair'])->sum('cost')), 'repairs' => round($repairs)];
        }
        return $out;
    }
}
