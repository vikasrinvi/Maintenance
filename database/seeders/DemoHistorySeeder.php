<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\Category;
use App\Models\MaintenanceRequest;
use App\Models\Shift;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use App\Services\MaintenanceRequestService;
use App\Services\ProductionLogService;
use App\Services\WorkOrderService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Five months of demo running logs and finished breakdowns, so the dashboard and the
 * efficiency / MTBF reports have something to show. Demo installations only.
 */
class DemoHistorySeeder extends Seeder
{
    public function run(): void
    {
        if (CapacityLog::count() > 50) {
            return;
        }
        mt_srand(7); // same demo figures every time
        $real = Carbon::getTestNow();
        $user = fn (string $name) => User::where('email', $name . '@plant.com')->firstOrFail();

        // Boiler and compressor get a rating too, so a second department has efficiency
        Asset::where('asset_code', 'BLR-01')->whereNull('rated_capacity')->update(['rated_capacity' => 16, 'capacity_unit' => 'ton', 'capacity_hours' => 8]);

        $shift = Shift::where('name', 'Shift A')->first();
        $service = app(ProductionLogService::class);
        Auth::login($user('operator'));
        foreach (['GRD-01' => 84, 'MIX-01' => 91, 'PKG-01' => 88, 'BLR-01' => 80] as $code => $base) {
            $asset = Asset::where('asset_code', $code)->first();
            for ($day = now()->subMonths(5)->startOfMonth(); $day->lt(today()->subDays(5)); $day->addDay()) {
                if ($day->isSunday() || mt_rand(1, 20) === 1) {
                    continue;
                }
                $hours = [6, 7, 7.5, 8][mt_rand(0, 3)];
                $rate = ($base + mt_rand(-9, 8)) / 100;
                $service->save($asset, [
                    'log_date' => $day->toDateString(), 'shift_id' => $shift?->id, 'start_time' => '06:00',
                    'stop_time' => Carbon::parse('06:00')->addMinutes((int) ($hours * 60))->format('H:i'),
                    'output_quantity' => round($asset->ratedPerHour() * $hours * $rate, 1), 'operator_id' => $user('employee')->id,
                ]);
            }
        }

        $jobs = [
            ['GRD-01', 140, 'Vibration', 'Grinder vibrating heavily, bearing noise.', 6, 3200], ['MIX-01', 118, 'Overheating', 'Mixer motor very hot and tripping.', 9, 7800],
            ['PKG-01', 96, 'Electrical Fault', 'Sealing jaw sensor not detecting the pouch.', 3, 1500], ['GRD-01', 74, 'Low Output', 'Grinder output dropped, wheel worn out.', 5, 4100],
            ['CNV-01', 61, 'Not Starting', 'Conveyor not starting after the lunch break.', 2, 900], ['BLR-01', 48, 'Leakage', 'Steam leak at the main valve flange.', 11, 9600],
            ['PKG-01', 33, 'Electrical Fault', 'Packaging machine display blank, fuse blown.', 2.5, 650], ['GRD-01', 19, 'Vibration', 'Vibration is back, coupling loose.', 4, 1800],
        ];
        $today = Carbon::now();
        try {
            foreach ($jobs as [$code, $daysAgo, $problem, $text, $down, $cost]) {
                $this->finishedJob($user, $code, $today->copy()->subDays($daysAgo)->setTime(9, 0), $problem, $text, $down, $cost);
            }
        } finally {
            Carbon::setTestNow($real);
            Auth::logout();
        }
        // The mixer still has an open breakdown request from DemoDataSeeder
        Asset::where('asset_code', 'MIX-01')->update(['status' => 'breakdown']);
    }

    protected function finishedJob(callable $user, string $code, Carbon $at, string $problem, string $text, float $down, float $cost): void
    {
        $go = function (string $who, int $minutes) use ($user, $at) {
            Carbon::setTestNow($at->addMinutes($minutes));
            Auth::login($user($who));
        };
        $requests = app(MaintenanceRequestService::class);
        $workflow = app(ApprovalWorkflowService::class);
        $orders   = app(WorkOrderService::class);

        $go('employee', 0);
        $r = $requests->create(['asset_id' => Asset::where('asset_code', $code)->value('id'), 'request_type' => 'breakdown', 'priority' => $cost > 5000 ? 'high' : 'medium',
            'problem_description' => $text, 'machine_stopped' => true, 'problem_category_id' => Category::where('type', 'problem')->where('name', $problem)->value('id')]);
        $go('inspector', mt_rand(20, 90));
        $workflow->recordInspection($r, ['actual_problem' => $text, 'machine_running' => false, 'safety_risk' => 'low', 'production_impact' => 'full', 'recommendation' => 'proceed', 'remarks' => 'Checked on the floor']);
        $go('expert', mt_rand(30, 120));
        $workflow->recordAssessment($r, ['failure_nature' => $problem, 'action_required' => 'repair', 'estimated_downtime_hours' => $down, 'estimated_labour_cost' => round($cost * .3), 'estimated_material_cost' => round($cost * .7)]);
        $go('approver', mt_rand(40, 300));
        $workflow->decide($r, 'approved', 'Go ahead');
        $wo = MaintenanceRequest::find($r->id)->workOrder;
        $go('supervisor', 25);
        $orders->assign($wo, ['assigned_to' => $user('technician')->id, 'planned_start' => $at->toDateString(), 'planned_end' => $at->copy()->addDay()->toDateString()]);
        $go('technician', 20);
        $orders->start($wo->fresh());
        $go('technician', (int) ($down * 60));
        $orders->complete($wo->fresh(), ['actual_problem_found' => $text, 'work_performed' => 'Fault repaired and trial run taken', 'downtime_hours' => $down, 'other_cost' => $cost]);
        $go('supervisor', 45);
        $orders->verify($wo->fresh(), ['machine_operation_ok' => true, 'safety_ok' => true, 'repair_quality_ok' => true, 'production_ready' => true, 'decision' => 'approved', 'remarks' => 'Running normally']);
    }
}
