<?php

namespace App\Console\Commands;

use App\Models\AmcContract;
use App\Models\MaintenanceRequest;
use App\Models\Spare;
use App\Models\WorkOrder;
use App\Services\ComplianceService;
use App\Services\NotificationService;
use App\Services\PreventiveMaintenanceService;
use App\Services\RequestTrackingService;
use App\Services\StockLedgerService;
use Illuminate\Console\Command;

/**
 * php artisan pm:run-schedulers
 *
 * Runs every automated check. Scheduled daily in routes/console.php.
 * Every alert uses a dedupe key, so running it twice never creates duplicate
 * notifications, schedules or work orders.
 */
class RunSchedulers extends Command
{
    protected $signature = 'pm:run-schedulers {--only= : escalation|pm|workorders|stock|amc|compliance}';
    protected $description = 'Generate due PM work orders and send overdue / expiry / low-stock reminders';

    public function handle(PreventiveMaintenanceService $pm, ComplianceService $compliance, StockLedgerService $ledger): int
    {
        $only = $this->option('only');
        $week = now()->format('YW');

        // 0. Requests that nobody has acted on in time go to the next level
        if (!$only || $only === 'escalation') {
            $this->info('Escalated: ' . $this->escalate() . ' request(s).');
        }

        // 1. Preventive maintenance: due by calendar date or running hours
        if (!$only || $only === 'pm') {
            $created = $pm->generateDueSchedules((int) setting('pm.pm_lookahead_days', 3));
            $this->info("PM: {$created} work order(s) generated.");

            \App\Models\PmPlan::with('asset')->where('is_active', true)->get()->filter->isOverdue()->each(function ($plan) use ($week) {
                NotificationService::notifyPermission('pm.pm.manage', 'pm_overdue', 'PM overdue: ' . $plan->name, $plan->asset->name . ' due ' . show_date($plan->next_due_date), route('pm.plans.show', $plan), 'danger', 'pm_overdue:' . $plan->id . ':' . $week, entityId: $plan->asset->entity_id);
            });
        }

        // 2. Overdue work orders
        if (!$only || $only === 'workorders') {
            $overdue = WorkOrder::with(['asset', 'technician'])->whereNotIn('status', ['closed', 'cancelled'])->whereDate('planned_end', '<', today())->get();
            foreach ($overdue as $wo) {
                $key = 'wo_overdue:' . $wo->id . ':' . now()->format('Ymd');
                NotificationService::notifyUser($wo->assigned_to, 'work_order_overdue', 'Work order ' . $wo->wo_no . ' is overdue', $wo->asset->name . ' planned end ' . show_date($wo->planned_end), route('work-orders.show', $wo), 'danger', $key);
                NotificationService::notifyPermission('pm.workorders.assign', 'work_order_overdue', 'Work order ' . $wo->wo_no . ' is overdue', $wo->asset->name, route('work-orders.show', $wo), 'danger', $key, entityId: $wo->entity_id);
            }
            $this->info('Work orders: ' . $overdue->count() . ' overdue.');
        }

        // 3. Low stock (also re-syncs the cached stock from the ledger)
        if (!$only || $only === 'stock') {
            $ledger->recalculate();
            $low = Spare::where('is_active', true)->whereColumn('current_stock', '<=', 'reorder_level')->get();
            foreach ($low as $spare) {
                NotificationService::notifyPermission('pm.stock.view', 'low_stock', 'Low stock: ' . $spare->name, 'Stock ' . ($spare->current_stock + 0) . ' ' . $spare->uom . ' (reorder ' . ($spare->reorder_level + 0) . ')', route('spares.show', $spare), 'warning', 'low_stock:' . $spare->id . ':' . $week);
            }
            $this->info('Stock: ' . $low->count() . ' low-stock item(s).');
        }

        // 4. AMC expiry and missed visits
        if (!$only || $only === 'amc') {
            $days = (int) setting('pm.amc_expiry_alert_days', 30);
            AmcContract::where('status', 'active')->whereDate('end_date', '<', today())->update(['status' => 'expired']);
            $expiring = AmcContract::with('vendor')->where('status', 'active')->whereBetween('end_date', [today(), today()->addDays($days)])->get();
            foreach ($expiring as $amc) {
                NotificationService::notifyPermission('pm.amc.view', 'amc_expiry', 'AMC ' . $amc->amc_no . ' expires in ' . $amc->daysToExpiry() . ' days', $amc->vendor->name . ' - ' . $amc->name, route('amc.show', $amc), 'warning', 'amc_expiry:' . $amc->id . ':' . $week);
            }
            $missed = \App\Models\AmcVisit::with('contract')->where('status', 'scheduled')->whereDate('scheduled_date', '<', today())->get();
            foreach ($missed as $visit) {
                NotificationService::notifyPermission('pm.amc.manage', 'amc_visit_missed', 'Vendor visit missed: ' . $visit->contract->name, 'Scheduled ' . show_date($visit->scheduled_date), route('amc.show', $visit->contract), 'warning', 'amc_visit:' . $visit->id . ':' . $week);
            }
            $this->info('AMC: ' . $expiring->count() . ' expiring, ' . $missed->count() . ' missed visit(s).');
        }

        // 5. Statutory compliance & calibration
        if (!$only || $only === 'compliance') {
            $compliance->refreshAllStatuses();
            $this->info('Compliance & calibration statuses refreshed.');
        }

        return self::SUCCESS;
    }

    /** One alert per request and step. The clock starts again whenever the request moves to a new step. */
    protected function escalate(): int
    {
        $criticalAfter = max(1, (int) setting('pm.escalate_critical_minutes', 30));
        $otherAfter    = max(1, (int) setting('pm.escalate_other_hours', 24)) * 60;

        $late = MaintenanceRequest::with(['asset', 'requester', 'workOrder.technician'])
            ->whereIn('status', ['submitted', 'inspection_pending', 'assessment_pending', 'approval_pending', 'sent_back', 'approved', 'work_order_created'])
            ->where(fn ($q) => $q
                ->where(fn ($c) => $c->where('priority', 'critical')->where('stage_changed_at', '<=', now()->subMinutes($criticalAfter)))
                ->orWhere(fn ($c) => $c->where('priority', '!=', 'critical')->where('stage_changed_at', '<=', now()->subMinutes($otherAfter))))
            ->get();

        foreach ($late as $r) {
            $waiting = RequestTrackingService::human((int) $r->stage_changed_at->diffInMinutes(now()));
            NotificationService::notifyPermission('pm.requests.escalation', 'escalation',
                'ESCALATION: ' . $r->request_no . ' waiting ' . $waiting,
                $r->asset->name . ' - ' . (MaintenanceRequest::STATUSES[$r->status] ?? $r->status) . '. Pending with: ' . RequestTrackingService::pendingWith($r),
                route('requests.show', $r), 'danger', 'escalation:' . $r->id . ':' . $r->stage_changed_at->timestamp, entityId: $r->entity_id);
        }
        return $late->count();
    }
}
