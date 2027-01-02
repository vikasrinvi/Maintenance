<?php

namespace App\Services;

use App\Models\AmcContract;
use App\Models\MaintenanceRequest;
use App\Models\MeetingAction;
use App\Models\PmPlan;
use App\Models\Purchase;
use App\Models\Register;
use App\Models\RegisterEntry;
use App\Models\Spare;
use App\Models\User;
use App\Models\WorkOrder;

/** "Your work today" on the home page: only things this person can do something about. */
class TodoService
{
    public function __construct(protected ToolService $tools)
    {
    }

    /** @return array<int, array{0:int,1:string,2:string,3:string,4:bool}> [how many, text, icon, link, urgent] */
    public function for(User $user): array
    {
        $can = fn (string $p) => $user->hasPermission($p);
        $list = [];
        $add = function (int $n, string $text, string $icon, string $url, bool $urgent = false) use (&$list) {
            if ($n > 0) {
                $list[] = [$n, $text, $icon, $url, $urgent];
            }
        };
        $limit = $user->departmentLimit();
        $requests = fn (string ...$status) => MaintenanceRequest::whereIn('status', $status)->when($limit !== null, fn ($q) => $q->where('department_id', $limit))->count();
        $open = fn () => WorkOrder::whereNotIn('status', ['closed', 'cancelled']);
        $stage = fn (string $s) => route('requests.index', ['stage' => $s]);

        // ---- My own things first
        if ($can('pm.requests.view')) {
            $add(MaintenanceRequest::where('requested_by', $user->id)->where('status', 'sent_back')->count(), 'Your requests have a question', 'bi-reply', route('requests.index', ['mine' => 1, 'status' => 'sent_back']), true);
        }
        if ($can('pm.workorders.execute')) {
            $add($open()->where('assigned_to', $user->id)->whereIn('status', ['assigned', 'in_progress', 'on_hold'])->count(), 'Repair jobs for you', 'bi-tools', route('work-orders.index', ['open' => 1, 'mine' => 1]), true);
        }

        // ---- Steps of the request flow
        if ($can('pm.requests.view')) {
            if ($can('pm.requests.inspect')) {
                $add($requests('submitted', 'inspection_pending'), 'Requests to look at', 'bi-search', $stage('submitted,inspection_pending'));
            }
            if ($can('pm.requests.assess')) {
                $add($requests('assessment_pending'), 'Requests need a repair plan', 'bi-clipboard-data', $stage('assessment_pending'));
            }
            if ($can('pm.requests.approve')) {
                $add($requests('approval_pending'), 'Requests to approve', 'bi-check2-square', $stage('approval_pending'), true);
            }
        }
        if ($can('pm.workorders.assign')) {
            $add($open()->where('status', 'open')->count(), 'Jobs without a technician', 'bi-person-plus', route('work-orders.index', ['status' => 'open']));
        }
        if ($can('pm.workorders.verify')) {
            $add($open()->where('status', 'verification_pending')->count(), 'Finished jobs to check', 'bi-patch-check', route('work-orders.index', ['status' => 'verification_pending']));
        }

        // ---- Purchase
        if ($can('pm.purchase.approve')) {
            $add(Purchase::where('status', 'quotes')->where('asked_by', '!=', $user->id)->count(), 'Quotations to choose from', 'bi-receipt', route('purchases.index', ['show' => 'quotes']), true);
        }
        if ($can('pm.purchase.manage')) {
            $add(Purchase::where('status', 'approved')->count(), 'Orders to place', 'bi-cart-check', route('purchases.index', ['show' => 'approved']));
            $add(Purchase::where('status', 'ordered')->whereDate('expected_date', '<', today())->count(), 'Orders are late', 'bi-truck', route('purchases.index', ['show' => 'ordered']));
        }

        // ---- Daily registers
        if ($can('pm.logs.manage')) {
            $done = RegisterEntry::whereDate('entry_date', today())->pluck('point_id')->flip();
            foreach (Register::where('is_active', true)->with(['points' => fn ($q) => $q->where('is_active', true)])->orderBy('id')->get() as $register) {
                $add($register->points->reject(fn ($p) => $done->has($p->id))->count(), "Not filled today: {$register->name}", $register->icon, route('registers.show', $register));
            }
        }

        // ---- Store
        if ($can('pm.tools.manage')) {
            $add($this->tools->late()->count(), 'Tools not returned in time', 'bi-alarm', route('tools.missing'), true);
        }
        if ($can('pm.tools.view') && $can('pm.purchase.manage')) {
            $add($this->tools->short()->count(), 'Kinds of tools are missing', 'bi-screwdriver', route('tools.missing'));
        }
        if ($can('pm.stock.manage')) {
            $add(Spare::where('is_active', true)->whereColumn('current_stock', '<=', 'reorder_level')->count(), 'Spare parts are low', 'bi-nut', route('spares.index', ['low' => 1]));
        }

        if ($can('pm.stock.advice') && $can('pm.purchase.ask')) {
            $add(app(StockAdviceService::class)->parts($limit)->where('level', 'now')->count(), 'Parts run out before new ones come', 'bi-lightbulb', route('stock-advice'), true);
        }

        // ---- Service, contracts, meetings
        if ($can('pm.pm.execute')) {
            $add(PmPlan::where('is_active', true)->whereDate('next_due_date', '<', today())->count(), 'Machine services are late', 'bi-calendar-x', route('pm.plans.index', ['due' => 'overdue']), true);
        }
        if ($can('pm.amc.manage')) {
            $add(AmcContract::where('status', 'active')->whereBetween('end_date', [today(), today()->addDays((int) setting('pm.amc_expiry_alert_days', 30))])->count(), 'AMC contracts end soon', 'bi-file-earmark-text', route('amc.index', ['expiring' => 1]));
        }
        if ($can('pm.meetings.manage')) {
            $add(MeetingAction::whereHas('meeting', fn ($q) => $q->visibleTo($user))->whereNull('done_at')->whereDate('due_date', '<=', today())->count(), 'Meeting points to finish', 'bi-people', route('meetings.index'));
        }

        usort($list, fn ($a, $b) => $b[4] <=> $a[4]); // urgent ones on top, otherwise in the order above
        return $list;
    }
}
