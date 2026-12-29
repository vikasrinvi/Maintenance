<?php

namespace App\Services\Demo;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\Calibration;
use App\Models\CapacityLog;
use App\Models\Category;
use App\Models\Checklist;
use App\Models\Compliance;
use App\Models\Department;
use App\Models\Entity;
use App\Models\MaintenanceRequest;
use App\Models\Notification;
use App\Models\PmSchedule;
use App\Models\Process;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Spare;
use App\Models\Team;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\ApprovalWorkflowService;
use App\Services\DocumentNumberService;
use App\Services\MaintenanceRequestService;
use App\Services\PreventiveMaintenanceService;
use App\Services\StockLedgerService;
use App\Services\WorkOrderService;
use Carbon\Carbon;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fills the app with seven months of sample work on the machines that are already in it
 * (normally the ones copied from the ERP), so every screen and report has something to show.
 *
 * Machines, departments and companies are never invented or changed. Everything else made here is
 * a sample and is removed again by clear(). While it is there the app shows a "Demo data" note.
 */
class ShowcaseService
{
    /** Machine category => [process, standard hours for one full batch, how many machines to use]. Sample times! */
    protected const PROCESSES = [
        'Fermenter' => ['Fermentation', 360, 12], 'Vat' => ['Settling', 120, 14], 'Kettle' => ['Boiling', 7, 16], 'Kharal' => ['Kharal grinding', 14, 9],
        'Grinder' => ['Grinding', 6, 7], 'Mixer' => ['Mixing', 4, 8], 'Dryer' => ['Drying', 9, 7], 'Sifter / Jali' => ['Sifting', 3, 5], 'Granulator' => ['Granulation', 5, 2],
        'Compression Machine' => ['Tablet compression', 8, 3], 'Pills Machine' => ['Pill making', 8, 2], 'Coating / Polish Pan' => ['Coating', 6, 3], 'Sterilizer' => ['Sterilizing', 3, 3],
        'Distillation Unit' => ['Distillation', 9, 1], 'Pulper' => ['Pulping', 4, 1],
    ];

    /** What usually goes wrong: [problem category, what the operator writes, what was done, hours down, cost, spare] */
    protected const FAULTS = [
        ['Vibration', 'Machine is shaking and making a loud noise.', 'Bearing replaced and shaft aligned', 5, 2600, 'DS-01'],
        ['Overheating', 'Motor is very hot and trips after some time.', 'Motor cleaned, overload relay replaced', 6, 3400, 'DS-05'],
        ['Leakage', 'Leaking from the bottom valve.', 'Gland packing and gasket replaced', 3, 900, 'DS-03'],
        ['Electrical Fault', 'Panel light is off, machine does not start.', 'Contactor replaced, wiring tightened', 2.5, 1300, 'DS-04'],
        ['Not Starting', 'Motor hums but does not turn.', 'Belt replaced and pulley greased', 3.5, 1100, 'DS-02'],
        ['Low Output', 'Takes much longer than usual to finish a batch.', 'Worn parts changed, speed set again', 7, 4800, 'DS-01'],
        ['Abnormal Noise', 'Grinding noise from the gearbox.', 'Gear oil changed, gear checked', 8, 6200, 'DS-06'],
    ];

    /** Requests that are not for a machine. */
    protected const GENERAL = [
        ['building', 'Roof sheet leaking', 'Packing hall', 'Water drips on the floor when it rains.', 4200], ['electrical', 'Tube lights not working', 'Store room', 'Four lights are off.', 850],
        ['plumbing', 'Wash basin blocked', 'Ground floor', 'Water does not go down.', 400], ['it', 'Office printer', 'Office', 'Paper jam on every print.', 1200],
        ['vehicle', 'Forklift brake weak', 'Loading bay', 'Brake pedal goes down too far.', 3600], ['furniture', 'Broken chairs', 'Meeting room', 'Three chairs need welding.', 700],
        ['safety', 'Fire extinguisher refill', 'Near the main gate', 'Pressure is in the red zone.', 1500], ['building', 'Door closer broken', 'Laboratory', 'Door bangs shut.', 650],
        ['electrical', 'Exhaust fan stopped', 'Canteen', 'Fan makes noise and stopped today.', 1100], ['plumbing', 'Tap leaking', 'First floor', 'Tap drips all day.', 250],
    ];

    protected const SPARES = [
        ['DS-01', 'Ball bearing 6310', 'Bearings', 'Nos', 6, 650, 60], ['DS-02', 'V-belt B-68', 'Belts', 'Nos', 6, 420, 40], ['DS-03', 'Gland packing 12 mm', 'Seals & Gaskets', 'm', 5, 180, 45],
        ['DS-04', 'Contactor 40 A', 'Electrical', 'Nos', 4, 1450, 24], ['DS-05', 'Overload relay', 'Electrical', 'Nos', 4, 980, 22], ['DS-06', 'Gear oil EP-320', 'Lubricants', 'litre', 20, 260, 160],
        ['DS-07', 'Grease EP-2', 'Lubricants', 'kg', 5, 310, 18], ['DS-08', 'Fuse 32 A', 'Electrical', 'Nos', 10, 65, 8],
    ];

    /** Tables emptied by clear(), children first. Masters (machines, departments, users, settings) are not in here. */
    protected const ACTIVITY = [
        'pm_notifications', 'pm_attachments', 'pm_log_items', 'pm_logs', 'pm_schedules', 'pm_loto_records', 'pm_safety_permits', 'pm_work_order_verifications', 'pm_work_order_labour', 'pm_work_order_tasks',
        'pm_stock_transactions', 'pm_purchase_requests', 'pm_approvals', 'pm_technical_assessment_spares', 'pm_technical_assessments', 'pm_request_inspections', 'pm_work_orders', 'pm_requests', 'pm_plans',
        'pm_capacity_logs', 'pm_calibration_records', 'pm_calibrations', 'pm_compliance_records', 'pm_compliances', 'pm_vendor_services', 'pm_amc_visits', 'pm_amc_assets', 'pm_amc_contracts', 'pm_asset_bom', 'pm_spares',
        'pm_processes', 'pm_daily_logs', 'pm_shift_handovers', 'pm_asset_readings', 'pm_sequences',
    ];

    protected Collection $users;
    protected Collection $machines;
    protected Carbon $now;

    public static function active(): bool
    {
        return setting('pm.demo_data', '0') === '1';
    }

    /** @return array<string,int> what was made */
    public function run(): array
    {
        if (Asset::count() < 5) {
            throw new RuntimeException('There are no machines yet. Copy them from the ERP first (php artisan erp:sync).');
        }
        if (self::active()) {
            throw new RuntimeException('Demo data is already loaded.');
        }
        if (CapacityLog::exists() || MaintenanceRequest::withoutGlobalScopes()->exists() || Spare::exists()) {
            throw new RuntimeException('There is already real work in the app, so demo data was not added.');
        }
        set_time_limit(0);
        mt_srand(11); // same figures every time
        $this->now = Carbon::now();
        $who = Auth::user();
        $mail = Setting::get('pm.email_alerts', '0');
        Setting::updateOrCreate(['key' => 'pm.email_alerts'], ['value' => '0']); // no emails about samples

        try {
            DB::transaction(function () {
                $this->people();
                $this->pickMachines();
                $this->stock();
                $this->runs();
                $this->requests();
                $this->plannedMaintenance();
                $this->contractsAndInspections();
                $this->quietAlerts();
                Setting::updateOrCreate(['key' => 'pm.demo_data'], ['value' => '1', 'label' => 'Demo data is loaded', 'group' => 'system']);
            });
        } finally {
            Carbon::setTestNow();
            Setting::updateOrCreate(['key' => 'pm.email_alerts'], ['value' => $mail]);
            $who ? Auth::login($who) : Auth::logout();
        }

        return ['machines used' => $this->machines->count(), 'machine runs' => CapacityLog::count(), 'requests' => MaintenanceRequest::count(), 'work orders' => WorkOrder::count(), 'planned services done' => DB::table('pm_logs')->count()];
    }

    /** Empties all activity, also what people typed in while the demo was on. Machines, departments and settings stay. */
    public function clear(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            foreach (self::ACTIVITY as $table) {
                DB::table($table)->delete();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        DB::table('pm_history')->where(fn ($q) => $q->where('model_type', '!=', Asset::class)->orWhereNotIn('action', ['created', 'updated']))->delete();
        Asset::withoutGlobalScopes()->whereIn('status', ['breakdown', 'under_maintenance'])->update(['status' => 'active']);
        Vendor::where('code', 'like', 'DEMO-%')->delete();
        User::where('email', 'like', '%@plant.com')->where('id', '!=', Auth::id())->update(['is_active' => false]);
        Setting::updateOrCreate(['key' => 'pm.demo_data'], ['value' => '0']);
    }

    // ------------------------------------------------------------------ People and machines

    protected function people(): void
    {
        $seed = config('app.seed_demo_data');
        config(['app.seed_demo_data' => true]);
        (new UserSeeder())->run();
        config(['app.seed_demo_data' => $seed]);

        $main  = Asset::whereNotNull('department_id')->selectRaw('department_id, COUNT(*) as n')->groupBy('department_id')->orderByDesc('n')->value('department_id');
        $named = fn (string $word) => Department::where('name', 'like', "%{$word}%")->orderBy('id')->value('id');
        $places = ['employee' => $main, 'depthead' => $main, 'operator' => $main, 'electrician' => $named('ELECTRIC')] + array_fill_keys(['inspector', 'expert', 'supervisor', 'technician', 'manager'], $named('MAINTENANCE'));
        $demo = User::where('email', 'like', '%@plant.com')->get();
        foreach ($demo as $user) {
            $values = ['is_active' => true, 'department_id' => $user->department_id ?? $places[Str::before($user->email, '@')] ?? null];
            // Nobody should be able to walk into a live server with the password from the README
            if (app()->environment('production')) {
                $values['password'] = Str::password(16);
            }
            $user->update($values);
        }
        $this->users = $demo->keyBy(fn ($u) => Str::before($u->email, '@'));
        foreach ([['DEMO-1', 'Sample Bearings & Belts', 'Bearings, belts, oil'], ['DEMO-2', 'Sample Electricals', 'Panels and motors'], ['DEMO-3', 'Sample Calibration Lab', 'Calibration']] as [$code, $name, $services]) {
            Vendor::updateOrCreate(['code' => $code], ['name' => $name, 'services' => $services, 'is_active' => true]);
        }
    }

    /** Machines with a capacity, spread over the departments. */
    protected function pickMachines(): void
    {
        $this->machines = collect();
        $all = Asset::with('category')->where('status', 'active')->where('rated_capacity', '>', 0)->whereNotNull('department_id')->orderBy('id')->get();
        foreach (self::PROCESSES as $category => [, , $limit]) {
            $groups = $all->filter(fn ($a) => $a->category?->name === $category)->groupBy('department_id')->map->values();
            for ($i = 0, $taken = 0; $taken < $limit && $groups->contains(fn ($g) => isset($g[$i])); $i++) {
                foreach ($groups as $group) {
                    if (isset($group[$i]) && $taken < $limit) {
                        $this->machines->push($group[$i]);
                        $taken++;
                    }
                }
            }
        }
        if ($this->machines->isEmpty()) { // machines without known categories
            $this->machines = $all->take(40)->values();
        }
        if ($this->machines->isEmpty()) {
            throw new RuntimeException('No machine has a capacity and a department, so there is nothing to show.');
        }
    }

    protected function at(string $who, Carbon $time): void
    {
        Carbon::setTestNow($time->copy()->min($this->now));
        Auth::login($this->users[$who]);
    }

    // ------------------------------------------------------------------ Store

    protected function stock(): void
    {
        $this->at('store', $this->now->copy()->subMonths(8));
        $ledger = app(StockLedgerService::class);
        foreach (self::SPARES as [$code, $name, $category, $uom, $reorder, $cost, $opening]) {
            $spare = Spare::create(['code' => $code, 'name' => $name, 'category_id' => Category::where('type', 'spare')->where('name', $category)->value('id'), 'uom' => $uom, 'min_stock' => ceil($reorder / 2), 'reorder_level' => $reorder,
                'unit_cost' => $cost, 'preferred_vendor_id' => Vendor::where('code', $category === 'Electrical' ? 'DEMO-2' : 'DEMO-1')->value('id'), 'store_location' => 'Rack ' . substr($code, -1)]);
            $ledger->record(['spare_id' => $spare->id, 'type' => 'opening', 'quantity' => $opening, 'unit_cost' => $cost, 'transaction_date' => now()->toDateString(), 'reference_no' => 'OPENING', 'remarks' => 'Opening stock']);
        }
    }

    // ------------------------------------------------------------------ Machine runs

    protected function runs(): void
    {
        $start = $this->now->copy()->subMonthsNoOverflow(7)->startOfMonth();
        $span  = max(1, $start->diffInDays($this->now));
        $shifts = Shift::orderBy('id')->pluck('id')->all();
        $operators = [$this->users['employee']->id, $this->users['operator']->id];
        $departmentBase = [];
        $rows = [];
        $batch = 1000;

        foreach ($this->machines as $i => $asset) {
            [$name, $standard] = self::PROCESSES[$asset->category?->name] ?? ['Processing', 6];
            $process = Process::firstOrCreate(['department_id' => $asset->department_id, 'name' => $name], ['standard_hours' => $standard, 'is_active' => true]);
            $departmentBase[$asset->department_id] ??= mt_rand(70, 84);
            $base = $departmentBase[$asset->department_id] + mt_rand(-7, 7);
            $falling = $i % 13 === 5; // a few machines get slower, so the comparison has something to find
            $time = $start->copy()->addHours(mt_rand(0, (int) max(24, $standard * 0.6)));

            while ($time->lt($this->now)) {
                if ($standard <= 24) {
                    if ($time->isSunday() || mt_rand(1, 100) <= 14) {
                        $time = $time->copy()->addDay()->setTime(8, 0);
                        continue;
                    }
                    $time = $time->copy()->setTime(mt_rand(6, 9), [0, 15, 30, 45][mt_rand(0, 3)]);
                }
                $done = $start->diffInDays($time) / $span;
                $speed = $base + 9 * $done + mt_rand(-6, 6);
                if ($falling && $done > 0.55) {
                    $speed -= 30 * ($done - 0.55) / 0.45 + 6;
                }
                $speed = max(42, min(104, $speed)) / 100;
                $fill  = mt_rand(86, 100) / 100;
                $hours = $standard * $fill / $speed;
                $stop  = $time->copy()->addMinutes((int) round($hours * 60));
                $running = $stop->gte($this->now);
                if ($running && $standard <= 24 && $time->diffInHours($this->now) > 24) {
                    break;
                }
                $chance = mt_rand(1, 100);
                $rows[] = [
                    'asset_id' => $asset->id, 'process_id' => $process->id, 'job_no' => null, 'batch_no' => 'D' . $batch++, 'item_name' => 'Sample item ' . chr(65 + $i % 8), 'log_date' => $time->toDateString(),
                    'shift_id' => $standard <= 24 ? ($shifts[$time->hour < 14 ? 0 : 1] ?? null) : null, 'started_at' => $time->toDateTimeString(), 'stopped_at' => $running ? null : $stop->toDateTimeString(), 'is_running' => $running,
                    'stop_reason' => $running ? null : ($chance <= 88 ? 'completed' : ['breakdown', 'power_cut', 'no_material', 'cleaning', 'shift_end'][$chance % 5]),
                    'hours_run' => $running ? null : round($hours, 2), 'output_quantity' => $running ? null : round($asset->rated_capacity * $fill, 2),
                    'rated_capacity' => $asset->rated_capacity, 'capacity_hours' => $standard, 'unit' => $asset->capacity_unit, 'operator_id' => $operators[$i % 2], 'created_by' => $operators[$i % 2],
                    'created_at' => $time->toDateTimeString(), 'updated_at' => ($running ? $time : $stop)->toDateTimeString(),
                ];
                if ($running) {
                    break;
                }
                $time = $standard <= 24 ? $stop->copy()->addDay()->startOfDay()->setTime(8, 0) : $stop->copy()->addHours(mt_rand(10, 60));
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            CapacityLog::insert($chunk);
        }
    }

    // ------------------------------------------------------------------ Requests and work orders

    protected function requests(): void
    {
        $jobs = [];
        $trouble = $this->machines->filter(fn ($a, $i) => $i % 13 === 5)->values(); // the machines that get slower also break down most
        for ($i = 0; $i < 58; $i++) {
            // More breakdowns at the beginning than lately
            $daysAgo = (int) round(6 + 200 * sqrt(mt_rand(0, 1000) / 1000));
            $asset = $i % 5 < 2 && $trouble->isNotEmpty() ? $trouble[$i % $trouble->count()] : $this->machines[mt_rand(0, $this->machines->count() - 1)];
            $jobs[] = [$daysAgo, $asset, self::FAULTS[mt_rand(0, count(self::FAULTS) - 1)], 'closed'];
        }
        $entities = Entity::where('is_active', true)->pluck('id')->all();
        for ($i = 0; $i < 22; $i++) {
            $jobs[] = [mt_rand(6, 190), null, self::GENERAL[$i % count(self::GENERAL)] + ['entity' => $entities ? $entities[$i % count($entities)] : null], 'closed'];
        }
        // Still open, one or more at every step
        foreach (['inspection', 'inspection', 'inspection', 'assessment', 'assessment', 'approval', 'approval', 'approval', 'assignment', 'assignment', 'repair', 'repair', 'repair', 'verification'] as $i => $stage) {
            $general = $i % 4 === 3;
            $jobs[] = [[2, 3, 2, 4, 5, 6][$i % 6], $general ? null : $this->machines[($i * 5 + 3) % $this->machines->count()],
                $general ? self::GENERAL[$i % count(self::GENERAL)] + ['entity' => $entities ? $entities[$i % count($entities)] : null] : self::FAULTS[$i % count(self::FAULTS)], $stage];
        }
        usort($jobs, fn ($a, $b) => $b[0] <=> $a[0]);
        foreach ($jobs as [$daysAgo, $asset, $job, $until]) {
            $at = $daysAgo === 0 ? $this->now->copy()->subHours(mt_rand(3, 6)) : $this->now->copy()->subDays($daysAgo)->setTime(mt_rand(7, 16), mt_rand(0, 59));
            $this->request($asset, $job, $at, $until);
        }
        Carbon::setTestNow($this->now);
    }

    protected function request(?Asset $asset, array $job, Carbon $at, string $until): void
    {
        $steps = ['inspection', 'assessment', 'approval', 'assignment', 'repair', 'verification', 'closed'];
        $stop  = array_search($until, $steps);
        $requests = app(MaintenanceRequestService::class);
        $workflow = app(ApprovalWorkflowService::class);
        $orders   = app(WorkOrderService::class);

        if ($asset) {
            [$problem, $text, $fix, $down, $cost, $spare] = $job;
            $data = ['subject_type' => 'machine', 'asset_id' => $asset->id, 'department_id' => $asset->department_id, 'request_type' => 'breakdown', 'machine_stopped' => $until === 'closed' || $stop % 2 === 0];
            $down = round($down * mt_rand(60, 150) / 100, 1);
        } else {
            [$type, $subject, $place, $text, $cost] = $job;
            $problem = 'Other'; $fix = 'Repaired and checked'; $down = 0; $spare = null;
            $data = ['subject_type' => $type, 'subject' => $subject, 'location' => $place, 'entity_id' => $job['entity'], 'department_id' => $this->users['employee']->department_id, 'request_type' => 'corrective'];
        }
        $cost = (int) round($cost * mt_rand(70, 140) / 100);

        $this->at('employee', $at);
        $r = $requests->create($data + ['priority' => $cost > 4500 ? 'critical' : ['high', 'medium', 'medium', 'low'][mt_rand(0, 3)], 'problem_description' => $text,
            'problem_category_id' => Category::where('type', 'problem')->where('name', $problem)->value('id')]);
        if ($stop === 0) {
            return;
        }
        $this->at('inspector', $at->addMinutes(mt_rand(25, 200)));
        $workflow->recordInspection($r, ['actual_problem' => $text, 'machine_running' => false, 'safety_risk' => 'low', 'production_impact' => $asset ? 'partial' : 'none', 'recommendation' => 'proceed', 'remarks' => 'Checked on site']);
        if ($stop === 1) {
            return;
        }
        $this->at('expert', $at->addMinutes(mt_rand(30, 240)));
        $workflow->recordAssessment($r, ['failure_nature' => $problem, 'action_required' => 'repair', 'estimated_downtime_hours' => $down, 'estimated_labour_cost' => round($cost * .3), 'estimated_material_cost' => round($cost * .7)]);
        if ($stop === 2) {
            return;
        }
        $this->at('approver', $at->addMinutes(mt_rand(40, 900)));
        $workflow->decide($r, 'approved', 'Go ahead');
        $order = $r->fresh()->workOrder;
        if ($stop === 3) {
            return;
        }
        $technician = mt_rand(0, 2) ? 'technician' : 'electrician';
        $this->at('supervisor', $at->addMinutes(mt_rand(20, 180)));
        $orders->assign($order, ['team_id' => Team::orderBy('id')->value('id'), 'assigned_to' => $this->users[$technician]->id, 'planned_start' => $at->toDateString(), 'planned_end' => $at->copy()->addDays($until === 'repair' ? 0 : 1)->toDateString()]);
        $this->at($technician, $at->addMinutes(mt_rand(15, 120)));
        $orders->start($order->fresh());
        if ($stop === 4) {
            return;
        }
        $this->at($technician, $at->addMinutes((int) max(60, $down * 60)));
        if ($spare && ($item = Spare::where('code', $spare)->first()) && $item->current_stock >= 2) {
            app(StockLedgerService::class)->record(['spare_id' => $item->id, 'type' => 'issue', 'quantity' => mt_rand(1, 2), 'work_order_id' => $order->id, 'transaction_date' => $at->toDateString()]);
        }
        $order->labour()->create(['user_id' => $this->users[$technician]->id, 'work_date' => $at->toDateString(), 'hours' => max(1, $down), 'rate' => 250]);
        $orders->complete($order->fresh(), ['actual_problem_found' => $text, 'work_performed' => $fix, 'downtime_hours' => $down, 'other_cost' => round($cost * .6)]);
        if ($stop === 5) {
            return;
        }
        $this->at('supervisor', $at->addMinutes(mt_rand(30, 300)));
        $orders->verify($order->fresh(), ['machine_operation_ok' => true, 'safety_ok' => true, 'repair_quality_ok' => true, 'production_ready' => true, 'decision' => 'approved', 'remarks' => 'Working normally', 'final_machine_status' => $asset ? 'active' : null]);
    }

    // ------------------------------------------------------------------ Planned maintenance

    protected function plannedMaintenance(): void
    {
        $service = app(PreventiveMaintenanceService::class);
        $checklist = Checklist::with('items')->where('name', 'General Machine PM')->first();
        $category  = Category::where('type', 'maintenance')->where('name', 'Mechanical Service')->value('id');
        $team      = Team::orderBy('id')->value('id');

        foreach ($this->machines->filter(fn ($a, $i) => $i % 4 === 0)->values() as $i => $asset) {
            $due = $this->now->copy()->subMonths(6)->startOfDay()->subDays($i % 27);
            $this->at('supervisor', $due->copy()->subDays(30));
            $plan = $service->createPlan(['asset_id' => $asset->id, 'name' => 'Monthly service', 'category_id' => $category, 'trigger_type' => 'calendar', 'frequency' => 'monthly', 'interval_days' => 30,
                'last_done_date' => $due->copy()->subDays(30)->toDateString(), 'team_id' => $team, 'assigned_to' => $this->users['technician']->id, 'checklist_id' => $checklist?->id, 'estimated_duration_hours' => 2, 'estimated_cost' => 600, 'is_active' => true]);
            while ($plan->next_due_date->lt($this->now->copy()->subDays($i % 6 === 2 ? 34 : 4))) {
                $planned = $plan->next_due_date->copy();
                $done = $planned->copy()->addDays(mt_rand(1, 100) <= 84 ? mt_rand(-2, 2) : mt_rand(4, 9))->setTime(11, 0);
                if ($done->gte($this->now)) {
                    break;
                }
                $this->at('technician', $done);
                $schedule = PmSchedule::create(['plan_id' => $plan->id, 'due_date' => $planned->toDateString(), 'trigger_reason' => 'calendar', 'status' => 'open', 'generated_at' => $planned->copy()->subDays(3)]);
                $service->recordCompletion($plan, ['completed_date' => $done->toDateString(), 'duration_hours' => mt_rand(2, 6) / 2, 'actual_cost' => mt_rand(300, 1100)],
                    $checklist ? $checklist->items->map(fn ($item) => ['item_text' => $item->item_text, 'result' => 'ok'])->all() : [], $schedule);
                $plan->refresh();
            }
        }
    }

    protected function quietAlerts(): void
    {
        // Leave a handful of new alerts per person, not hundreds
        foreach ($this->users as $user) {
            $new = Notification::where('user_id', $user->id)->latest('id')->limit(4)->pluck('id');
            Notification::where('user_id', $user->id)->whereNotIn('id', $new)->update(['is_read' => true, 'read_at' => $this->now]);
        }
    }

    protected function contractsAndInspections(): void
    {
        $this->at('compliance', $this->now);
        $m = fn (int $i) => $this->machines[$i % $this->machines->count()];

        foreach ([['Fire Safety Inspection', 'Fire safety certificate', 'Fire Department', -350, 365, 4], ['Electrical Inspection', 'Yearly electrical inspection', 'Electrical Inspector', -380, 365, 9],
            ['Pressure Vessel Testing', 'Pressure vessel test', 'Factory Inspectorate', -200, 730, 14], ['Safety Inspection', 'Yearly safety inspection', 'Factory Inspectorate', -120, 365, 21]] as $n => [$type, $name, $authority, $ago, $every, $i]) {
            $last = $this->now->copy()->addDays($ago);
            $c = Compliance::create(['compliance_no' => DocumentNumberService::next('compliance'), 'asset_id' => $m($i)->id, 'compliance_type' => $type, 'inspection_name' => $name, 'authority' => $authority, 'agency' => $authority, 'department_id' => $m($i)->department_id,
                'frequency_days' => $every, 'last_inspection_date' => $last->toDateString(), 'next_due_date' => $last->copy()->addDays($every)->toDateString(), 'certificate_no' => 'SAMPLE-' . ($n + 1), 'result' => 'passed', 'created_by' => Auth::id()]);
            $c->records()->create(['inspection_date' => $last->toDateString(), 'next_due_date' => $c->next_due_date, 'certificate_no' => $c->certificate_no, 'agency' => $authority, 'result' => 'passed', 'recorded_by' => Auth::id()]);
            $c->refreshStatus(30);
            $c->save();
        }
        foreach ([['DEMO-I1', 'Weighing scale 500 kg', -340, 365, 2], ['DEMO-I2', 'Pressure gauge', -390, 365, 7], ['DEMO-I3', 'Digital thermometer', -60, 180, 12]] as [$code, $name, $ago, $every, $i]) {
            $last = $this->now->copy()->addDays($ago);
            $c = Calibration::create(['instrument_code' => $code, 'instrument_name' => $name, 'asset_id' => $m($i)->id, 'department_id' => $m($i)->department_id, 'agency' => 'Sample Calibration Lab', 'frequency_days' => $every,
                'last_calibration_date' => $last->toDateString(), 'next_due_date' => $last->copy()->addDays($every)->toDateString(), 'result' => 'passed', 'created_by' => Auth::id()]);
            $c->refreshStatus(30);
            $c->save();
        }
        $amc = AmcContract::create(['amc_no' => DocumentNumberService::next('amc'), 'vendor_id' => Vendor::where('code', 'DEMO-2')->value('id'), 'name' => 'Electrical panels yearly contract', 'start_date' => $this->now->copy()->subMonths(11)->toDateString(),
            'end_date' => $this->now->copy()->addDays(24)->toDateString(), 'contract_value' => 60000, 'service_frequency' => 'quarterly', 'response_time_hours' => 24, 'resolution_time_hours' => 48, 'status' => 'active', 'created_by' => Auth::id()]);
        $amc->assets()->sync([$m(1)->id, $m(3)->id]);
    }
}
