<?php

namespace App\Services\Demo;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\AssetBom;
use App\Models\CustomReport;
use App\Models\Batch;
use App\Models\Attachment;
use App\Models\Calibration;
use App\Models\CapacityLog;
use App\Models\Category;
use App\Models\Checklist;
use App\Models\Compliance;
use App\Models\Department;
use App\Models\Entity;
use App\Models\MaintenanceRequest;
use App\Models\Meeting;
use App\Models\Notification;
use App\Models\PmSchedule;
use App\Models\Process;
use App\Models\Purchase;
use App\Models\Register;
use App\Models\RegisterEntry;
use App\Models\RegisterPoint;
use App\Models\Setting;
use App\Models\Spare;
use App\Models\Team;
use App\Models\Tool;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Models\LogType;
use App\Models\MachineStop;
use App\Models\SafetyPermit;
use App\Models\VendorService;
use App\Services\ApprovalWorkflowService;
use App\Services\DocumentNumberService;
use App\Services\ReportBuilder;
use App\Services\FactoryWorkService;
use App\Services\MaintenanceRequestService;
use App\Services\PlantLogService;
use App\Services\PreventiveMaintenanceService;
use App\Services\ProductionLogService;
use App\Services\PurchaseService;
use App\Services\StockLedgerService;
use App\Services\ToolService;
use App\Services\WorkOrderService;
use App\Support\Units;
use Carbon\Carbon;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fills the app with seven months of sample work on the machines that are already in it
 * (normally the ones copied from the ERP), so every screen and report has something to show.
 *
 * The machines, processes, departments and companies are the ones from the ERP. A company without any
 * machine gets sample machines (is_demo), and processes without a standard time get a sample time.
 * All of it is removed again by clear(). While it is there the app shows a "Demo data" note.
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

    /** Word in the process name => sample hours for one full batch. First match wins. */
    protected const TIMES = [
        'FERMENT' => 360, 'MATURATION' => 240, 'SEDIMENT' => 96, 'READY' => 48, 'NATURAL DRY' => 30, 'SUNLIGHT' => 20, 'DRY' => 9, 'PUT' => 16, 'BHATTA' => 18, 'KHARAL' => 14, 'GHUTAI' => 14, 'BHAWNA' => 12,
        'DISTIL' => 9, 'DECOCT' => 10, 'GHAN' => 9, 'BOIL' => 7, 'COMPRESS' => 8, 'PILL' => 8, 'GRIND' => 6, 'COAT' => 6, 'SHEL' => 6, 'COOL' => 6, 'FILTER' => 5, 'GRANUL' => 5, 'JUICE' => 4, 'MIX' => 4, 'WASH' => 3, 'SEIV' => 3, 'SHIFT' => 3, 'STERAL' => 3,
    ];

    /** Machines that are not counted by the batch, to show it: category => [capacity as a part of the machine's own, or a number, unit, basis]. */
    protected const RATES = ['Grinder' => [.22, null, 'hour'], 'Sifter / Jali' => [.4, null, 'hour'], 'Compression Machine' => [18, 'thousand', 'hour'], 'Pills Machine' => [240, 'pcs', 'minute'], 'Distillation Unit' => [2, null, 'day']];

    /** Sample products by kind of work. */
    protected const ITEMS = [
        'Fermenter' => ['Ashokarishta', 'Dashmoolarishta', 'Arjunarishta', 'Kumaryasava'], 'Vat' => ['Drakshasava', 'Lohasava', 'Ashwagandharishta'], 'Kettle' => ['Triphala kwath', 'Brahmi syrup', 'Mahanarayan tel'], 'Kharal' => ['Shankh bhasma', 'Abhrak bhasma', 'Mukta pishti'],
        'Compression Machine' => ['Chandraprabha vati', 'Yograj guggulu', 'Kanchnar guggulu'], 'Pills Machine' => ['Sanjivani vati', 'Lavangadi vati'], 'Grinder' => ['Triphala churna', 'Sitopaladi churna', 'Haritaki'],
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
        ['DS-01', 'Ball bearing 6310', 'Bearings', 'Nos', 6, 650, 40], ['DS-02', 'V-belt B-68', 'Belts', 'Nos', 6, 420, 15], ['DS-03', 'Gland packing 12 mm', 'Seals & Gaskets', 'm', 5, 180, 18],
        ['DS-04', 'Contactor 40 A', 'Electrical', 'Nos', 4, 1450, 14], ['DS-05', 'Overload relay', 'Electrical', 'Nos', 4, 980, 14], ['DS-06', 'Gear oil EP-320', 'Lubricants', 'litre', 20, 260, 60],
        ['DS-07', 'Grease EP-2', 'Lubricants', 'kg', 5, 310, 18], ['DS-08', 'Fuse 32 A', 'Electrical', 'Nos', 10, 65, 8],
    ];

    /** Tables emptied by clear(), children first. Masters (machines, departments, users, settings) are not in here. */
    protected const REPORTS = [['Repair cost by department', ['dataset' => 'work_orders', 'group' => ['department'], 'columns' => ['labour', 'downtime', 'cost']]], ['Runs and labour by process', ['dataset' => 'runs', 'group' => ['process'], 'columns' => ['hours', 'labour_hours', 'efficiency']]], ['All machines', ['dataset' => 'machines', 'columns' => ['machine_code', 'machine', 'department', 'category', 'status', 'capacity', 'unit']]]];

    protected const ACTIVITY = [
        'pm_notifications', 'pm_attachments', 'pm_meeting_actions', 'pm_meeting_assets', 'pm_meetings', 'pm_work_order_holds', 'pm_register_entries', 'pm_register_points', 'pm_purchase_quotes', 'pm_purchase_items', 'pm_purchases', 'pm_tool_moves', 'pm_tools', 'pm_log_items', 'pm_logs', 'pm_schedules', 'pm_loto_records', 'pm_safety_permits', 'pm_work_order_verifications', 'pm_work_order_labour', 'pm_work_order_tasks',
        'pm_stock_transactions', 'pm_purchase_requests', 'pm_approvals', 'pm_technical_assessment_spares', 'pm_technical_assessments', 'pm_request_inspections', 'pm_work_orders', 'pm_requests', 'pm_plans',
        'pm_machine_stops', 'pm_capacity_logs', 'pm_calibration_records', 'pm_calibrations', 'pm_compliance_records', 'pm_compliances', 'pm_vendor_services', 'pm_amc_visits', 'pm_amc_assets', 'pm_amc_contracts', 'pm_asset_bom', 'pm_spares',
        'pm_daily_logs', 'pm_asset_readings', 'pm_sequences',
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
        if (CapacityLog::exists() || MaintenanceRequest::withoutGlobalScopes()->exists() || Spare::exists() || Tool::withoutGlobalScopes()->exists() || Purchase::withoutGlobalScopes()->exists() || RegisterPoint::withoutGlobalScopes()->exists()) {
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
                $this->sampleMachines();
                $this->standardTimes();
                $this->people();
                $this->pickMachines();
                $this->stock();
                $this->runs();
                $this->requests();
                $this->plannedMaintenance();
                $this->contractsAndInspections();
                $this->needs();
                $this->tools();
                $this->purchases();
                $this->registers();
                $this->dueServices();
                $this->permits();
                $this->meters();
                $this->runsOut();
                $this->papers();
                $this->extras();
                $this->quietAlerts();
                Setting::updateOrCreate(['key' => 'pm.demo_data'], ['value' => '1', 'label' => 'Demo data is loaded', 'group' => 'system']);
            });
        } finally {
            Carbon::setTestNow();
            Setting::updateOrCreate(['key' => 'pm.email_alerts'], ['value' => $mail]);
            $who ? Auth::login($who) : Auth::logout();
        }

        return ['machines used' => $this->machines->count(), 'machine runs' => CapacityLog::count(), 'requests' => MaintenanceRequest::count(), 'work orders' => WorkOrder::count(), 'planned services done' => DB::table('pm_logs')->count(), 'tools' => DB::table('pm_tools')->count(), 'purchases' => DB::table('pm_purchases')->count(), 'register lines' => DB::table('pm_register_entries')->count()];
    }

    /** Empties all activity, also what people typed in while the demo was on. Machines, departments and settings stay. */
    public function clear(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            foreach (Attachment::all() as $file) {
                $file->storage()->delete($file->file_path);
            }
            foreach (self::ACTIVITY as $table) {
                DB::table($table)->delete();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        DB::table('pm_history')->where(fn ($q) => $q->where('model_type', '!=', Asset::class)->orWhereNotIn('action', ['created', 'updated']))->delete();
        // Sample machines, times and capacities go; what somebody changed since then stays
        $samples = json_decode((string) Setting::get('pm.demo_samples', '{}'), true) ?: [];
        foreach ($samples['labour'] ?? [] as $id => $n) {
            Process::whereKey($id)->where('standard_labour', $n)->update(['standard_labour' => null]);
        }
        foreach ($samples['times'] ?? [] as $id => $hours) {
            Process::whereKey($id)->where('standard_hours', $hours)->update(['standard_hours' => null]);
        }
        foreach ($samples['rates'] ?? [] as [$asset, $process, $capacity]) {
            DB::table('pm_asset_process')->where(['asset_id' => $asset, 'process_id' => $process, 'capacity' => $capacity])->update(['capacity' => null, 'unit' => null, 'basis' => null, 'hours' => null]);
        }
        Setting::where('key', 'pm.demo_samples')->delete();
        Process::whereNull('erp_id')->delete();
        $made = Asset::withoutGlobalScopes()->where('is_demo', true)->pluck('id');
        DB::table('pm_history')->where('model_type', Asset::class)->whereIn('model_id', $made)->delete();
        DB::table('pm_assets')->whereIn('id', $made)->delete();
        Asset::withoutGlobalScopes()->whereIn('status', ['breakdown', 'under_maintenance'])->update(['status' => 'active']);
        Vendor::where('code', 'like', 'DEMO-%')->delete();
        CustomReport::whereIn('name', array_column(self::REPORTS, 0))->whereIn('user_id', User::where('email', 'like', '%@plant.com')->select('id'))->delete();
        User::where('email', 'like', '%@plant.com')->where('id', '!=', Auth::id())->update(['is_active' => false]);
        Setting::updateOrCreate(['key' => 'pm.demo_data'], ['value' => '0']);
    }

    // ------------------------------------------------------------------ People and machines

    protected array $samples = ['times' => [], 'rates' => [], 'labour' => []];

    /** A company without machines gets some, so switching the company shows a full app too. */
    protected function sampleMachines(): void
    {
        foreach (Entity::where('is_active', true)->get() as $entity) {
            if (Asset::where('entity_id', $entity->id)->exists()) {
                continue;
            }
            $from = Asset::with(['category', 'processes'])->where('status', 'active')->whereNotNull('category_id')->whereNotNull('department_id')->where('rated_capacity', '>', 0)->orderBy('id')->get()
                ->groupBy(fn ($a) => $a->category_id . '|' . $a->department_id)->flatMap(fn ($g) => $g->take(in_array($g->first()->category->name, ['Vat', 'Fermenter', 'Kettle', 'Kharal']) ? 4 : 2))->take(45);
            foreach ($from as $a) {
                $copy = Asset::create(['entity_id' => $entity->id, 'asset_code' => Str::limit($entity->code . '-' . $a->asset_code, 50, ''), 'name' => $a->name, 'is_demo' => true, 'status' => 'active', 'criticality' => 'medium'] + $a->only(['category_id', 'department_id', 'rated_capacity', 'capacity_unit', 'capacity_basis', 'capacity_hours']));
                $copy->processes()->sync($a->processes->modelKeys());
            }
        }
    }

    /** Sample standard times where there are none, and capacities by the hour, minute or day for some machines. */
    protected function standardTimes(): void
    {
        foreach (Process::whereNull('standard_hours')->get() as $process) {
            $hours = 6;
            foreach (self::TIMES as $word => $time) {
                if (str_contains(strtoupper($process->name), $word)) {
                    $hours = $time;
                    break;
                }
            }
            $process->update(['standard_hours' => $hours]);
            $this->samples['times'][$process->id] = $hours;
        }
        // Work by hand needs more people than a machine that runs by itself
        foreach (Process::whereNull('standard_labour')->get() as $process) {
            $name = strtoupper($process->name);
            $n = preg_match('/PACK|CLEAN|WASH|CUTT|SORT|PILLS|HAND/', $name) ? 6 : (preg_match('/GRIND|KHARAL|GHUTAI|BOIL|DECOCT|PITTI|MAKING/', $name) ? 4 : (preg_match('/FERMENT|MATUR|SEDIMENT|READY/', $name) ? 1 : 2 + $process->id % 2));
            $process->update(['standard_labour' => $n]);
            $this->samples['labour'][$process->id] = $n;
        }
        foreach (Asset::with(['category', 'processes'])->where('rated_capacity', '>', 0)->whereIn('capacity_unit', ['kg', 'g', 'litre'])->whereHas('category', fn ($q) => $q->whereIn('name', array_keys(self::RATES)))->get() as $asset) {
            [$size, $unit, $basis] = self::RATES[$asset->category->name];
            $capacity = $unit ? $size : round($asset->rated_capacity * $size, 1);
            foreach ($asset->processes->filter(fn ($p) => !$p->pivot->capacity) as $process) {
                $asset->processes()->updateExistingPivot($process->id, ['capacity' => $capacity, 'unit' => $unit ?? $asset->capacity_unit, 'basis' => $basis, 'hours' => $basis === 'day' ? 8 : null]);
                $this->samples['rates'][] = [$asset->id, $process->id, $capacity];
            }
        }
        Setting::updateOrCreate(['key' => 'pm.demo_samples'], ['value' => json_encode($this->samples), 'label' => 'Sample times made by the demo', 'group' => 'system']);
    }

    protected function people(): void
    {
        $seed = config('app.seed_demo_data');
        config(['app.seed_demo_data' => true]);
        (new UserSeeder())->run();
        config(['app.seed_demo_data' => $seed]);

        $main  = Asset::whereNotNull('department_id')->selectRaw('department_id, COUNT(*) as n')->groupBy('department_id')->orderByDesc('n')->value('department_id');
        $named = fn (string $word) => Department::where('name', 'like', "%{$word}%")->orderBy('id')->value('id');
        $places = ['employee' => $main, 'depthead' => $main, 'operator' => $main, 'electrician' => $named('ELECTRIC'), 'store' => $named('STORE')] + array_fill_keys(['inspector', 'expert', 'supervisor', 'technician', 'manager', 'safety', 'compliance'], $named('MAINTENANCE')) + array_fill_keys(['admin', 'approver', 'management'], $named('ADMINISTRATION'));
        $demo = User::where('email', 'like', '%@plant.com')->get();
        foreach ($demo as $user) {
            $values = ['is_active' => true, 'department_id' => $places[Str::before($user->email, '@')] ?? $user->department_id];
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
        // Machines that really have work in the ERP come first
        $entries = app(FactoryWorkService::class)->entries();
        $all = Asset::with(['category', 'processes'])->where('status', 'active')->where('rated_capacity', '>', 0)->whereNotNull('department_id')->orderBy('id')->get()->sortByDesc(fn ($a) => $entries[$a->id] ?? 0)->values();
        foreach (self::PROCESSES as $category => [, , $limit]) {
            $groups = $all->filter(fn ($a) => $a->category?->name === $category)->groupBy(fn ($a) => $a->entity_id . '|' . $a->department_id)->map->values();
            $limit = (int) ceil($limit * 1.4);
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
        $operators = [$this->users['employee']->id, $this->users['operator']->id];
        $departmentBase = [];
        $why = [['lunch', null], ['power_cut', 'Line was off'], ['no_material', 'Waiting for the store'], ['repair', 'Belt set again'], ['cleaning', null], ['lunch', null], ['repair', 'Bolt tightened'], ['no_worker', null]];
        $stopRow = fn ($asset, $process, $from, $to, $w) => ['asset_id' => $asset->id, 'process_id' => $process->id, 'started_at' => $from->toDateTimeString(), 'ended_at' => $to?->toDateTimeString(), 'reason' => $w[0], 'remarks' => $w[1], 'created_by' => $operators[0], 'created_at' => $from->toDateTimeString(), 'updated_at' => $from->toDateTimeString()];
        $batch = 1000;

        // Product, amount and day come from the ERP where it has them; only hours, stops and labour are samples
        [$rows, $stops, $real] = $this->realRuns($start, $operators, $why, $stopRow);

        foreach ($this->machines as $i => $asset) {
            if (isset($real[$asset->entity_id])) {
                continue;
            }
            $processes = $this->processesOf($asset);
            $departmentBase[$asset->department_id] ??= mt_rand(70, 84);
            $base = $departmentBase[$asset->department_id] + mt_rand(-7, 7);
            $falling = $i % 13 === 5; // a few machines get slower, so the comparison has something to find
            $time = $start->copy()->addHours(mt_rand(0, (int) max(24, $processes[0][1]['hours'] ?? 24)));

            for ($turn = $i; $time->lt($this->now); $turn++) {
                [$process, $c] = $processes[$turn % count($processes)];
                // By the hour, minute or day a machine runs as long as there is work
                $byBatch = $c['basis'] === 'batch';
                $standard = $byBatch ? ($c['hours'] ?: 6) : mt_rand(8, 15) / 2;
                [$rated, $ratedHours] = Units::rating($c['capacity'], $c['basis'], $c['hours'] ?: $standard);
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
                $fill  = $byBatch ? mt_rand(86, 100) / 100 : 1;
                $hours = $byBatch ? $standard * $fill / $speed : $standard;
                $paused = $standard <= 24 && mt_rand(1, 100) <= 55 ? mt_rand(2, 8) * 10 : 0;
                $stop  = $time->copy()->addMinutes((int) round($hours * 60) + $paused);
                if ($stop->gte($this->now)) {
                    if ($standard > 24) {
                        $rows[] = $this->runRow($asset, $process, $c, $rated, $ratedHours, $time, $operators[$i % 2], $batch++, $i + $turn);
                    }
                    break;
                }
                $output = round($byBatch ? $rated * $fill : $rated / $ratedHours * $hours * $speed, 2);
                $chance = mt_rand(1, 100);
                $reason = $chance <= 88 ? 'completed' : ['breakdown', 'power_cut', 'no_material', 'cleaning', 'day_end'][$chance % 5];
                // With a stop in between, the run is written as two periods, each with its own output
                $first = $paused ? mt_rand(35, 65) / 100 : 1;
                $number = $batch++;
                $from = $time->copy();
                foreach ($paused ? [$first, 1 - $first] : [1] as $n => $part) {
                    $to = $from->copy()->addMinutes((int) round($hours * 60 * $part));
                    $made = $n ? round($output - round($output * $first, 2), 2) : round($output * $part, 2);
                    $w = $why[$number % count($why)];
                    $rows[] = ['stopped_at' => $to->toDateTimeString(), 'is_running' => false, 'stop_reason' => $paused && !$n ? $w[0] : $reason, 'hours_run' => round($hours * $part, 2), 'output_quantity' => $made, 'entered_quantity' => $made, 'entered_unit' => $c['unit'], 'updated_at' => $to->toDateTimeString(),
                    ] + $this->runRow($asset, $process, $c, $rated, $ratedHours, $from, $operators[$i % 2], $number, $i + $turn);
                    if ($paused && !$n) {
                        $stops[] = $stopRow($asset, $process, $to, $from = $to->copy()->addMinutes($paused), $w);
                    } elseif (!in_array($reason, ['completed', 'day_end'])) {
                        $stops[] = $stopRow($asset, $process, $to, $to->copy()->addMinutes(mt_rand(3, 16) * 10)->min($this->now), [$reason, $reason === 'breakdown' ? 'Technician called' : null]);
                    }
                }
                $time = $standard <= 24 ? $stop->copy()->addDay()->startOfDay()->setTime(8, 0) : $stop->copy()->addHours(mt_rand(10, 60));
            }
        }

        // Machines that run right now, whatever the hour: on time, late and paused, in every company
        $busy = collect($rows)->where('is_running', true)->pluck('asset_id')->flip();
        foreach ($this->machines->groupBy('entity_id') as $group) {
            foreach ($group->reject(fn ($a) => $busy->has($a->id))->groupBy(fn ($a) => $a->category_id)->map->last()->values()->take(9) as $n => $asset) {
                [$process, $c] = $this->processesOf($asset)[0];
                $standard = min(20, $c['basis'] === 'batch' ? ($c['hours'] ?: 6) : 8);
                [$rated, $ratedHours] = Units::rating($c['capacity'], $c['basis'], $c['hours'] ?: $standard);
                $time = $this->now->copy()->subMinutes((int) ($standard * 60 * [.35, .7, 1.25, .5, .85, .2, .6, 1.1, .4][$n]));
                if ($n === 7) {
                    $time = $time->min($this->now->copy()->subMinutes(330));
                }
                // Nothing may still be written for the same time
                $item = collect($rows)->where('asset_id', $asset->id)->last()['item_name'] ?? null;
                $rows = array_values(array_filter($rows, fn ($r) => $r['asset_id'] !== $asset->id || ($r['stopped_at'] && $r['stopped_at'] <= $time->toDateTimeString())));
                $stops = array_values(array_filter($stops, fn ($r) => $r['asset_id'] !== $asset->id || $r['ended_at'] <= $time->toDateTimeString()));
                // One machine per company ran twice today and stands now with a problem
                if ($n === 7) {
                    foreach ([[330, 210], [180, 40]] as $k => [$a, $b]) {
                        $begin = $this->now->copy()->subMinutes($a); $end = $this->now->copy()->subMinutes($b);
                        $made = round($rated / $ratedHours * ($a - $b) / 60 * (.78 + $k * .06), 1);
                        $rows[] = ['stopped_at' => $end->toDateTimeString(), 'is_running' => false, 'stop_reason' => $k ? 'breakdown' : 'power_cut', 'hours_run' => round(($a - $b) / 60, 2), 'output_quantity' => $made, 'entered_quantity' => $made, 'entered_unit' => $c['unit']] + $this->runRow($asset, $process, $c, $rated, $ratedHours, $begin, $operators[0], $batch, $n);
                        $stops[] = $stopRow($asset, $process, $end, $k ? null : $this->now->copy()->subMinutes(180), $k ? ['breakdown', 'Bearing makes noise'] : ['power_cut', null]);
                    }
                    $batch++;
                    continue;
                }
                $pause = in_array($n, [3, 6]) ? ['paused_at' => $this->now->copy()->subMinutes(25)->toDateTimeString(), 'pause_reason' => $n === 3 ? 'power_cut' : 'lunch'] : [];
                if ($pause) {
                    $stops[] = $stopRow($asset, $process, $this->now->copy()->subMinutes(25), null, [$pause['pause_reason'], null]);
                }
                $rows[] = $pause + ($item ? ['item_name' => $item] : []) + $this->runRow($asset, $process, $c, $rated, $ratedHours, $time, $operators[$n % 2], $batch++, $n);
            }
        }
        foreach (array_chunk($rows, 400) as $chunk) {
            CapacityLog::insert($chunk);
        }
        foreach (array_chunk($stops, 400) as $chunk) {
            MachineStop::insert($chunk);
        }
    }

    /**
     * Runs made from the production entries of the ERP. Real: day, product, process, what came out. The ERP does not know
     * the machine for sure and has no running hours, so the machine is one of the possible ones and the hours are samples.
     * @return array{0:array, 1:array, 2:array<int,true>} runs, stops, companies that have real work
     */
    protected function realRuns(Carbon $start, array $operators, array $why, callable $stopRow): array
    {
        $rows = $stops = $real = $free = $does = [];
        $assets = Asset::with(['category', 'processes'])->where('is_demo', false)->where('status', 'active')->where('rated_capacity', '>', 0)->whereNotNull('department_id')->get()->keyBy('id');
        $processes = Process::where('is_active', true)->get()->keyBy('id');
        $base = [];
        $number = 0;
        foreach (Batch::with('product')->where('started_at', '>=', $start)->where('output', '>', 0)->whereNotNull('unit')->whereNotNull('process_id')->orderBy('started_at')->lazy(1000) as $b) {
            $process = $processes->get($b->process_id);
            $day = $b->started_at;
            $pick = null;
            foreach ($process ? array_slice($b->machines ?? [], 0, 40) : [] as $id) {
                if (!$asset = $assets->get($id)) {
                    continue;
                }
                $c = $does[$id][$process->id] ??= ProductionLogService::capacity($asset, $process);
                if ($c['capacity'] && Units::convert(1, $b->unit, $c['unit']) !== null && (!$pick || ($free[$id] ?? 0) < ($free[$pick->id] ?? 0))) {
                    $pick = $asset;
                }
            }
            if (!$pick) {
                continue;
            }
            $real[$pick->entity_id] = true;
            $c = $does[$pick->id][$process->id];
            $byBatch = $c['basis'] === 'batch';
            $standard = $byBatch ? ($c['hours'] ?: 6) : 8;
            [$rated, $ratedHours] = Units::rating($c['capacity'], $c['basis'], $c['hours'] ?: $standard);
            $made = Units::convert($b->output, $b->unit, $c['unit']);
            $base[$pick->id] ??= mt_rand(68, 90);
            $speed = max(45, min(104, $base[$pick->id] + mt_rand(-7, 7))) / 100;
            // A vat needs its days whether it is full or not
            $hours = $standard > 24 ? $standard * mt_rand(95, 108) / 100 : max(.25, $made / $rated * $ratedHours / $speed);
            if ($hours > max(14, $standard * 1.5) || $made > $rated * 20) {
                continue; // far more than this machine can do: several machines, or a wrong entry
            }
            $from = Carbon::createFromTimestamp(max($day->copy()->startOfDay()->setTime(8 + $number % 3, 15 * ($number % 4))->timestamp, $free[$pick->id] ?? 0));
            if ($standard <= 24 && $from->hour >= 18) {
                $from->addDay()->setTime(8, 0);
            }
            if ($from->diffInDays($day) > 5) {
                continue;
            }
            $stop = (clone $from)->addMinutes((int) round($hours * 60));
            if ($stop->gte($this->now)) {
                continue;
            }
            $n = $number++;
            $w = $why[$n % count($why)];
            $paused = $standard <= 24 && $hours > 1 && $n % 5 < 2 ? [20, 30, 45, 60, 90][$n % 5 + $n % 3] : 0;
            $part = $paused ? [.4, .5, .6][$n % 3] : 1;
            $reason = $n % 17 ? 'completed' : ['breakdown', 'no_material', 'cleaning', 'power_cut'][intdiv($n, 17) % 4];
            $at = $from;
            foreach ($paused ? [$part, 1 - $part] : [1] as $k => $share) {
                $to = (clone $at)->addMinutes(max(1, (int) round($hours * 60 * $share)));
                $out = $k ? round($made - round($made * $part, 2), 2) : round($made * $share, 2);
                $rows[] = ['stopped_at' => $to->toDateTimeString(), 'is_running' => false, 'stop_reason' => $paused && !$k ? $w[0] : $reason, 'hours_run' => max(.02, round($hours * $share, 2)), 'output_quantity' => $out, 'entered_quantity' => $out, 'entered_unit' => $c['unit'], 'updated_at' => $to->toDateTimeString(),
                    'job_no' => $b->job_id ? (string) $b->job_id : null, 'batch_no' => $b->entry_no, 'item_name' => $b->product ? mb_substr($b->product->name, 0, 150) : null, 'batch_id' => $b->id] + $this->runRow($pick, $process, $c, $rated, $ratedHours, $at, $operators[$n % 2], $n, $n);
                if ($paused && !$k) {
                    $stops[] = $stopRow($pick, $process, $to, $at = (clone $to)->addMinutes($paused), $w);
                } elseif ($reason !== 'completed') {
                    $stops[] = $stopRow($pick, $process, $to, (clone $to)->addMinutes(30 + $n % 5 * 25)->min($this->now), [$reason, $reason === 'breakdown' ? 'Technician called' : null]);
                    $to = (clone $to)->addMinutes(30 + $n % 5 * 25);
                }
            }
            $free[$pick->id] = $to->timestamp + ($standard > 24 ? 86400 : 900);
        }
        return [$rows, $stops, $real];
    }

    /** One run, still going. */
    protected function runRow(Asset $asset, Process $process, array $c, ?float $rated, ?float $ratedHours, Carbon $time, int $operator, int $batch, int $n): array
    {
        $items = self::ITEMS[$asset->category?->name] ?? ($asset->capacity_unit === 'litre' ? ['Dashmoolarishta', 'Bael sharbat', 'Brahmi syrup'] : ['Triphala churna', 'Hingwashtak churna', 'Ashwagandha churna']);
        return ['asset_id' => $asset->id, 'process_id' => $process->id, 'job_no' => 'J-' . (4000 + intdiv($batch, 3)), 'batch_no' => 'B' . $batch, 'item_name' => $items[$n % count($items)], 'log_date' => $time->toDateString(), 'started_at' => $time->toDateTimeString(), 'stopped_at' => null, 'is_running' => true,
            'paused_at' => null, 'paused_minutes' => 0, 'pause_reason' => null, 'stop_reason' => null, 'hours_run' => null, 'output_quantity' => null, 'entered_quantity' => null, 'entered_unit' => null, 'rated_capacity' => $rated, 'capacity_hours' => $ratedHours, 'capacity_basis' => $c['basis'], 'unit' => $c['unit'],
            'operator_id' => $operator, 'labour_count' => max(1, (int) $process->standard_labour + [0, 0, 1, 0, -1][$batch % 5]), 'batch_id' => null, 'created_by' => $operator, 'created_at' => $time->toDateTimeString(), 'updated_at' => $time->toDateTimeString()];
    }

    /** Processes of a machine with its capacity in each: from the ERP list, or one made for the demo. */
    protected function processesOf(Asset $asset): array
    {
        $own = $asset->processes->where('is_active', true)->take(4)->values();
        if ($own->isEmpty()) {
            [$name, $hours] = self::PROCESSES[$asset->category?->name] ?? ['Processing', 6];
            $own = collect([Process::firstOrCreate(['department_id' => $asset->department_id, 'name' => $name], ['standard_hours' => $hours, 'is_active' => true])]);
        }
        return $own->map(fn ($p) => [$p, ProductionLogService::capacity($asset, $p)])->all();
    }

    // ------------------------------------------------------------------ Requests and work orders

    protected function requests(): void
    {
        $jobs = [];
        $trouble = $this->machines->filter(fn ($a, $i) => $i % 13 === 5)->values(); // the machines that get slower also break down most
        for ($i = 0; $i < 84; $i++) {
            // More breakdowns at the beginning than lately
            $daysAgo = (int) round(6 + 200 * sqrt(mt_rand(0, 1000) / 1000));
            $asset = $i % 5 < 2 && $trouble->isNotEmpty() ? $trouble[$i % $trouble->count()] : $this->machines[mt_rand(0, $this->machines->count() - 1)];
            $jobs[] = [$daysAgo, $asset, self::FAULTS[mt_rand(0, count(self::FAULTS) - 1)], 'closed'];
        }
        $entities = Entity::where('is_active', true)->pluck('id')->all();
        for ($i = 0; $i < 30; $i++) {
            $jobs[] = [mt_rand(6, 190), null, self::GENERAL[$i % count(self::GENERAL)] + ['entity' => $entities ? $entities[$i % count($entities)] : null], 'closed'];
        }
        // Still open, one or more at every step
        foreach (['inspection', 'inspection', 'inspection', 'inspection', 'assessment', 'assessment', 'assessment', 'approval', 'approval', 'approval', 'approval', 'assignment', 'assignment', 'assignment', 'assigned', 'assigned', 'repair', 'repair', 'repair', 'repair', 'hold', 'hold', 'verification', 'verification', 'verification',
            'rejected', 'rejected', 'rejected', 'sent_back', 'sent_back', 'cancelled', 'cancelled', 'emergency', 'emergency', 'job_cancelled'] as $i => $stage) {
            $general = $i % 4 === 3 && $stage !== 'emergency';
            $jobs[] = [[0, 1, 3, 6, 10, 15, 21][$i % 7], $general ? null : $this->machines[($i * 5 + 3) % $this->machines->count()],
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
        $stop  = array_search(['assigned' => 'repair', 'hold' => 'repair', 'rejected' => 'assignment', 'sent_back' => 'assignment', 'job_cancelled' => 'assignment', 'cancelled' => 'inspection', 'emergency' => 'repair'][$until] ?? $until, $steps);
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
        if ($until === 'cancelled') {
            $this->at('employee', $at->addMinutes(50));
            $requests->cancel($r, 'It works again, no repair needed.');
        }
        if ($until === 'emergency') {
            $this->at('approver', $at->addMinutes(12));
            $workflow->emergencyApprove($r, 'Production has stopped completely.');
            $order = $r->fresh()->workOrder;
            $this->at('supervisor', $at->addMinutes(6));
            $orders->assign($order, ['team_id' => Team::orderBy('id')->value('id'), 'assigned_to' => $this->users['technician']->id, 'planned_start' => $at->toDateString(), 'planned_end' => $at->toDateString()]);
            $this->at('technician', $at->addMinutes(5));
            $orders->start($order->fresh());
            return;
        }
        if ($stop === 0) {
            return;
        }
        $this->at('inspector', $at->addMinutes(mt_rand(25, 200)));
        $workflow->recordInspection($r, ['actual_problem' => $text, 'machine_running' => false, 'safety_risk' => 'low', 'production_impact' => $asset ? 'partial' : 'none', 'recommendation' => 'proceed', 'remarks' => 'Checked on site']);
        if ($stop === 1) {
            return;
        }
        $this->at('expert', $at->addMinutes(mt_rand(30, 240)));
        $workflow->recordAssessment($r, ['failure_nature' => $problem, 'action_required' => 'repair', 'estimated_downtime_hours' => $down, 'estimated_labour_cost' => round($cost * .3), 'estimated_material_cost' => round($cost * .7)], $asset && !$spare && mt_rand(0, 2) === 0 ? [['spare_id' => null, 'spare_name' => ['Mechanical seal 25 mm', 'Coupling rubber', 'Oil seal 40 mm'][mt_rand(0, 2)], 'quantity' => 1, 'estimated_cost' => 450]] : []);
        if ($stop === 2) {
            return;
        }
        $this->at('approver', $at->addMinutes(mt_rand(40, 900)));
        if ($until === 'rejected') {
            $workflow->decide($r, 'rejected', 'Too expensive. Use the second machine until the yearly shutdown.');
            return;
        }
        if ($until === 'sent_back') {
            $workflow->decide($r, 'sent_back', 'Please attach a quotation and say how long the machine will stop.');
            return;
        }
        $workflow->decide($r, 'approved', 'Go ahead');
        $order = $r->fresh()->workOrder;
        if ($until === 'job_cancelled') {
            $this->at('supervisor', $at->addMinutes(60));
            $orders->cancel($order, 'The supplier does it under the contract.');
        }
        if ($stop === 3) {
            return;
        }
        $technician = mt_rand(0, 2) ? 'technician' : 'electrician';
        $this->at('supervisor', $at->addMinutes(mt_rand(20, 180)));
        $orders->assign($order, ['team_id' => Team::orderBy('id')->value('id'), 'assigned_to' => $this->users[$technician]->id, 'planned_start' => $at->toDateString(), 'planned_end' => $at->copy()->addDays($until === 'repair' ? 0 : 1)->toDateString()]);
        $this->at($technician, $at->addMinutes(mt_rand(15, 120)));
        if ($until === 'assigned') {
            return;
        }
        $orders->start($order->fresh());
        if ($until === 'hold') {
            $this->at($technician, $at->addMinutes(70));
            $orders->hold($order->fresh(), 'Waiting for the spare part', 'part', $spare ? Spare::where('code', $spare)->value('id') : null);
        }
        if ($stop === 4) {
            return;
        }
        // Every fourth repair has to wait, mostly for a spare part
        if ($until === 'closed' && mt_rand(1, 4) === 1) {
            $for = ['part', 'part', 'part', 'supplier', 'people', 'permit'][mt_rand(0, 5)];
            $this->at($technician, $at->addMinutes(40));
            $orders->hold($order->fresh(), ['part' => 'The part is not in the store', 'supplier' => 'The supplier comes tomorrow', 'people' => 'Helper is on another job', 'permit' => 'Permit is not signed yet'][$for], $for, $spare ? Spare::where('code', $spare)->value('id') : null);
            $this->at($technician, $at->addMinutes($for === 'part' ? mt_rand(900, 5200) : mt_rand(120, 1500)));
            $orders->start($order->fresh());
        }
        $this->at($technician, $at->addMinutes((int) max(60, $down * 60)));
        if ($spare && ($item = Spare::where('code', $spare)->first()) && $item->current_stock >= 2) {
            app(StockLedgerService::class)->record(['spare_id' => $item->id, 'type' => 'issue', 'quantity' => mt_rand(1, 2), 'work_order_id' => $order->id, 'transaction_date' => $at->toDateString()]);
        }
        $order->labour()->create(['user_id' => $this->users[$technician]->id, 'work_date' => $at->toDateString(), 'hours' => max(1, $down), 'rate' => 250]);
        if ($order->id % 3 === 0) { // helpers without a login
            $order->labour()->create(['user_id' => null, 'name' => 'Helpers', 'people' => 2 + $order->id % 2, 'work_date' => $at->toDateString(), 'hours' => max(1, round($down / 2, 1)), 'rate' => 90]);
        }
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

        foreach ($this->machines->filter(fn ($a, $i) => $i % 3 === 0)->values() as $i => $asset) {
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

    protected function dueServices(): void
    {
        $this->at('supervisor', $this->now);
        app(PreventiveMaintenanceService::class)->generateDueSchedules(3);
    }

    /** Which spare parts some machines need, two of them short. */
    protected function needs(): void
    {
        foreach ([['DS-01', 3], ['DS-02', 5], ['DS-08', 7], ['DS-03', 9], ['DS-08', 18], ['DS-05', 31]] as [$code, $i]) {
            AssetBom::create(['asset_id' => $this->machines[$i % $this->machines->count()]->id, 'spare_id' => Spare::where('code', $code)->value('id'), 'quantity' => $code === 'DS-08' ? 12 : 2, 'unit' => 'Nos', 'criticality' => 'high']);
        }
    }

    /** @return array<int|null> companies in use */
    protected function companies(): array
    {
        return Entity::where('is_active', true)->orderBy('id')->pluck('id')->all() ?: [null];
    }

    protected function tools(): void
    {
        $service = app(ToolService::class);
        $people = ['Ramesh', 'Suresh', 'Mohan Lal', 'Dinesh', 'Rakesh', 'Santosh'];
        foreach ($this->companies() as $c => $entity) {
            $this->at('store', $this->now->copy()->subMonths(8));
            $tools = collect();
            foreach (Tool::COMMON as $i => [$name, $size, $kind, $needed]) {
                $tool = Tool::create(['entity_id' => $entity, 'name' => $name, 'size' => $size, 'kind' => $kind, 'needed_qty' => $needed, 'place' => 'Rack ' . chr(65 + $i % 4)]);
                // Every fifth kind was never bought
                if (($i + $c) % 5 !== 2) {
                    $service->add($tool, $needed, 'First count');
                }
                $tools->push($tool);
            }
            $have = $tools->filter(fn ($t) => $t->fresh()->owned_qty > 0)->values();
            foreach (['not_returned', 'broken', 'lost', 'broken', 'not_returned', 'worn', 'lost', 'taken', 'not_returned', 'broken'] as $i => $reason) {
                $tool = $have[($i * 3 + $c) % $have->count()]->fresh();
                if ($tool->in_store < 1) {
                    continue;
                }
                $this->at('store', $this->now->copy()->subDays(210 - $i * 20)->setTime(10, 0));
                $give = $service->give($tool, ['quantity' => 1, 'person' => $people[$i % 6], 'due_date' => now()->toDateString()]);
                $this->at('store', now()->addDays(2));
                $service->takeBack($give, 0, 1, $reason);
            }
            foreach ([[0, 5], [1, 3], [4, 0], [9, 0], [12, 0]] as $i => [$n, $daysAgo]) {
                $tool = $have[($n + $c) % $have->count()]->fresh();
                if ($tool->in_store > 0) {
                    $this->at('store', $this->now->copy()->subDays($daysAgo)->subHours(2));
                    $service->give($tool, ['quantity' => 1, 'person' => $people[($i + $c) % 6], 'due_date' => now()->toDateString()]);
                }
            }
        }
        // Some departments keep their own tools
        $own = [[$this->users['electrician']->department_id ?? null, ['electric', 'measure']], [$this->users['depthead']->department_id, ['hand', 'safety']]];
        foreach (Asset::whereNotNull('department_id')->distinct()->orderBy('department_id')->pluck('department_id')->diff(array_column($own, 0))->values() as $i => $id) {
            $own[] = [$id, [['hand', 'safety'], ['hand', 'measure'], ['power', 'hand']][$i % 3]];
        }
        foreach ($this->companies() as $c => $entity) {
            foreach ($own as $o => [$department, $kinds]) {
                foreach ($department ? array_slice(array_values(array_filter(Tool::COMMON, fn ($t) => in_array($t[2], $kinds))), 0, 9) : [] as $i => [$name, $size, $kind, $needed]) {
                    $this->at('store', $this->now->copy()->subMonths(5));
                    $tool = Tool::create(['entity_id' => $entity, 'department_id' => $department, 'name' => $name, 'size' => $size, 'kind' => $kind, 'needed_qty' => max(1, intdiv($needed, 2)), 'place' => 'Cupboard ' . ($o + 1)]);
                    if (($i + $c + $o) % 4 !== 1) {
                        $service->add($tool, $tool->needed_qty, 'First count');
                    }
                }
            }
        }
        Carbon::setTestNow($this->now);
    }

    protected function purchases(): void
    {
        $service = app(PurchaseService::class);
        $entities = $this->companies();
        $vendor = fn (int $n) => Vendor::where('code', "DEMO-{$n}")->value('id');
        $extra = Vendor::updateOrCreate(['code' => 'DEMO-4'], ['name' => 'Sample Machine Works', 'services' => 'New machines', 'phone' => '0000000000', 'is_active' => true])->id;
        // [days ago, kind, title, items, quotes [vendor, amount, days, warranty], how far]
        $list = [
            [70, 'spare', 'Bearings and belts', [['Ball bearing 6310', 20], ['V-belt B-68', 10]], [[$vendor(1), 17400, 5, null], [$vendor(2), 18900, 3, null]], 'received'],
            [38, 'tool', 'Pliers and testers', [['Combination plier', 4], ['Line tester', 6]], [[$vendor(2), 3100, 4, '6 months'], [$vendor(1), 2850, 7, null], [$extra, 3600, 2, '1 year']], 'received'],
            [16, 'machine', 'New mass mixer 250 kg', [['Mass mixer 250 kg, stainless steel', 1]], [[$extra, 485000, 45, '1 year'], [$vendor(1), 462000, 60, '1 year'], [$vendor(2), 518000, 30, '2 years']], 'quotes'],
            [12, 'service', 'Rewinding of 15 HP motor', [['Motor rewinding', 1]], [[$vendor(2), 9800, 6, '6 months'], [$vendor(1), 11200, 4, '6 months']], 'ordered'],
            [6, 'tool', 'Drill machine and grinder', [['Drill machine 13 mm', 1], ['Angle grinder 4 inch', 1]], [[$vendor(2), 7400, 3, '1 year']], 'approved'],
            [2, 'spare', 'Fuse 32 A', [['Fuse 32 A', 30]], [], 'asked'],
            [24, 'other', 'Office cooler', [['Air cooler 60 litre', 2]], [[$vendor(2), 17800, 5, '1 year']], 'rejected'],
            [52, 'spare', 'Contactors and relays', [['Contactor 40 A', 6], ['Overload relay', 6]], [[$vendor(2), 14300, 4, '1 year'], [$vendor(1), 15100, 3, null]], 'received'],
            [28, 'machine', 'New tablet dedusting machine', [['Dedusting machine', 1]], [[$extra, 126000, 25, '1 year'], [$vendor(2), 139000, 15, '2 years']], 'ordered'],
            [15, 'tool', 'Spanner and Allen key sets', [['Ring spanner set', 2], ['Allen key set', 3]], [[$vendor(1), 6900, 3, null], [$extra, 7350, 2, null]], 'quotes'],
            [9, 'service', 'Boiler tube cleaning', [['Boiler tube cleaning', 1]], [[$vendor(1), 22500, 2, null]], 'approved'],
            [3, 'tool', 'Safety gloves and goggles', [['Safety gloves', 20], ['Safety goggles', 10]], [], 'asked'],
            [33, 'machine', 'Second-hand conveyor', [['Conveyor 6 m', 1]], [[$extra, 88000, 10, null]], 'rejected'],
            [45, 'service', 'Weighing scale repair', [['Load cell change', 1]], [[$vendor(2), 5400, 3, '6 months']], 'received'],
        ];
        foreach ($list as $n => [$ago, $kind, $title, $items, $quotes, $until]) {
            $day = $this->now->copy()->subDays($ago)->setTime(11, 0);
            $this->at('store', $day);
            $purchase = $service->ask(['kind' => $kind, 'title' => $title, 'entity_id' => $entities[intdiv($n, 7) % count($entities)] ?? null, 'reason' => $kind === 'machine' ? 'The old machine breaks down again and again and is too slow.' : 'Needed for daily work.', 'needed_by' => $day->copy()->addDays(20)->toDateString()],
                array_map(fn ($i) => ['name' => $i[0], 'quantity' => $i[1], 'unit' => 'Nos', 'spare_id' => $kind === 'spare' ? Spare::where('name', $i[0])->value('id') : null], $items));
            foreach ($quotes as [$v, $amount, $days, $warranty]) {
                $this->at('store', $day->addHours(20));
                $service->addQuote($purchase->fresh(), ['vendor_id' => $v, 'amount' => $amount, 'delivery_days' => $days, 'warranty' => $warranty], null);
            }
            if ($title === 'New mass mixer 250 kg') {
                $this->meeting('machine', $title, $day->copy()->addDay(), ['purchase_id' => $purchase->id, 'entity_id' => $purchase->entity_id], "Three quotations were compared.\nThe cheapest one takes 60 days to deliver.\nThe supplier with 2 years warranty is the most expensive.",
                    'Ask the first two suppliers for a better price. Decide in the next meeting.', [['Call both suppliers for a better price', 'Sheetal', 3, false], ['Check the space and the power supply', 'Sunil', 1, true], ['Visit a factory that uses this mixer', 'Mahesh', 9, false]]);
            }
            if (in_array($until, ['asked', 'quotes'])) {
                continue;
            }
            $this->at('approver', $day->addHours(5));
            if ($until === 'rejected') {
                $service->reject($purchase->fresh(), 'Not this year. Please repair the old one.');
                continue;
            }
            $service->approve($purchase->fresh(), $purchase->quotes()->first(), null, null, null);
            if ($until === 'approved') {
                continue;
            }
            $this->at('store', $day->addHours(20));
            $service->order($purchase->fresh(), ['expected_date' => $day->copy()->addDays($kind === 'machine' ? 32 : 6)->toDateString()]);
            if ($until === 'received') {
                $this->at('store', $day->addDays(6));
                $service->receive($purchase->fresh(), $purchase->items->mapWithKeys(fn ($i) => [$i->id => $i->quantity])->all(), null);
            }
        }
        // Yearly contracts: one ends soon, one runs, one is over, in every company
        foreach ($entities as $c => $entity) {
            $own = $this->machines->where('entity_id', $entity)->values();
            foreach ([['Electrical panels yearly contract', $vendor(2), -341, 24, 60000, 'quarterly', [-250, -160, -70, 12]], ['Boiler and pump service', $vendor(1), -120, 245, 84000, 'quarterly', [-100, -10, 6, 80, 170]], ['Weighing scales', $vendor(3), -420, -55, 18000, 'half_yearly', [-330, -150]]] as $n => [$name, $supplier, $from, $to, $value, $every, $visits]) {
                $this->at('manager', $this->now->copy()->addDays($from));
                $amc = AmcContract::create(['entity_id' => $entity, 'amc_no' => DocumentNumberService::next('amc'), 'vendor_id' => $supplier, 'name' => $name, 'start_date' => now()->toDateString(), 'end_date' => $this->now->copy()->addDays($to)->toDateString(), 'contract_value' => $value + $c * 5000,
                    'payment_terms' => 'Half in advance', 'service_frequency' => $every, 'response_time_hours' => 24, 'resolution_time_hours' => 48, 'contact_person' => ['Mr Sharma', 'Mr Gupta', 'Mr Khan'][$n], 'contact_number' => '0000000000', 'scope_of_work' => 'Check, clean and repair. Small parts are included.', 'status' => $to < 0 ? 'expired' : 'active', 'created_by' => Auth::id()]);
                $amc->assets()->sync($own->slice($n * 3, 3)->pluck('id'));
                foreach ($visits as $v => $d) {
                    $date = $this->now->copy()->addDays($d);
                    $missed = $n === 0 && $v === 1;
                    $amc->visits()->create(['scheduled_date' => $date->toDateString(), 'actual_date' => $d < 0 && !$missed ? $date->copy()->addDays($v % 3)->toDateString() : null, 'status' => $d >= 0 ? 'scheduled' : ($missed ? 'missed' : 'completed'), 'work_done' => $d < 0 && !$missed ? 'Checked, cleaned and tightened' : null]);
                }
                foreach ([[-200, 6, 20, 4, 1200, 'Good work'], [-40, 30, 52, 2, 2600, 'Came late, the part was not with him']] as $k => [$d, $came, $fixed, $quality, $cost, $text]) {
                    if ($d > $from && $d < $to) {
                        VendorService::create(['vendor_id' => $supplier, 'amc_id' => $amc->id, 'service_date' => $this->now->copy()->addDays($d)->toDateString(), 'response_hours' => $came, 'resolution_hours' => $fixed, 'response_within_sla' => $came <= 24, 'resolution_within_sla' => $fixed <= 48, 'work_quality' => $quality, 'attended' => true, 'repeat_failure' => $k === 1, 'cost' => $cost, 'feedback' => $text, 'recorded_by' => Auth::id()]);
                    }
                }
                if ($n === 0) {
                    $this->meeting('amc', 'Renew the electrical contract', $this->now->copy()->subDays(4)->setTime(15, 0), ['amc_id' => $amc->id, 'vendor_id' => $supplier, 'entity_id' => $entity], "The contract ends this month.\nOne of four visits was missed.", 'Renew for one year, with a penalty for missed visits.', [['Ask the supplier for a new offer', 'Mahesh', 2, false], ['Make a list of panels to add', 'Elan', 6, false]]);
                }
            }
            // The machine that broke most: a meeting about its repair, and one with the party
            $bad = WorkOrder::withoutGlobalScopes()->where('entity_id', $entity)->whereNotNull('asset_id')->where('status', 'closed')->selectRaw('asset_id, COUNT(*) as n, MAX(id) as last')->groupBy('asset_id')->orderByDesc('n')->limit(2)->get();
            foreach ($bad as $n => $row) {
                $job = WorkOrder::withoutGlobalScopes()->find($row->last);
                $name = Asset::withoutGlobalScopes()->find($row->asset_id)->name;
                $n === 0
                    ? $this->meeting('repair', $name . ': why does it break again?', $this->now->copy()->subDays(6)->setTime(12, 0), ['entity_id' => $entity, 'work_order_id' => $job->id, 'request_id' => $job->request_id, 'department_id' => $job->department_id, 'next_on' => $this->now->copy()->addDays(8)->toDateString()], "The machine broke down several times with the same problem.\nThe old part was repaired each time, never changed.", 'Change the part now and keep one in stock. Service every month.', [['Order the part and one for the store', 'Sheetal', 4, false], ['Make a monthly service plan', 'Mahesh', 8, false]], [$row->asset_id])
                    : $this->meeting('supplier', 'Visit of the party for ' . $name, $this->now->copy()->subDays(18)->setTime(16, 0), ['entity_id' => $entity, 'vendor_id' => $vendor(1), 'department_id' => $job->department_id], "The party looked at the machine.\nThey offer a new gearbox, or a repair of the old one.", 'They send two offers this week.', [['Ask for both offers in writing', 'Bhavna', 5, true], ['Compare with a new machine', 'Mahesh', 12, false]], [$row->asset_id]);
            }
            $this->meeting('department', 'Work plan of the department', $this->now->copy()->subDays(9 + $c)->setTime(9, 30), ['entity_id' => $entity, 'department_id' => $this->users['depthead']->department_id], "Material came late on two days.\nTwo people are on leave.", 'Material is asked for one day before.', [['Write the material list every evening', 'Ramesh', 3, false]]);
            $this->meeting('other', 'Monthly maintenance meeting', $this->now->copy()->subDays(11 + $c)->setTime(11, 0), ['entity_id' => $entity], "Late services and missing tools were checked.\nThe slow machines were discussed.", 'Late services are finished this week. Tools are counted every month.', [['Finish the late services', 'Sunil', 7, false], ['Count the tools', 'Sheetal', 5, true], ['Check the slow machines', 'Tarun', 18, false]]);
        }
        Carbon::setTestNow($this->now);
    }

    protected function meeting(string $kind, string $title, Carbon $at, array $links, string $discussion, string $decision, array $actions, array $machines = []): void
    {
        $this->at('manager', $at);
        $meeting = Meeting::create($links + ['meeting_no' => DocumentNumberService::next('meeting'), 'kind' => $kind, 'title' => $title, 'held_at' => now(), 'place' => 'Office', 'people' => "Mahesh (Maintenance)\nBhavna (Accounts)\nSheetal (Store)\nSunil (Workshop)", 'discussion' => $discussion, 'decision' => $decision, 'created_by' => Auth::id()]);
        $meeting->assets()->sync($machines ?: ($meeting->amc ? $meeting->amc->assets->modelKeys() : []));
        foreach ($actions as [$task, $person, $days, $done]) {
            $meeting->actions()->create(['task' => $task, 'person' => $person, 'due_date' => $at->copy()->addDays($days)->toDateString(), 'done_at' => $done ? $at->copy()->addDays($days) : null]);
        }
    }

    /** The store was counted yesterday and some parts are nearly gone, so "What to buy" has something to say. */
    protected function runsOut(): void
    {
        $this->at('store', $this->now->copy()->subDay());
        foreach (['DS-05' => 0, 'DS-02' => 1, 'DS-03' => 1, 'DS-06' => 2] as $code => $left) {
            $spare = Spare::where('code', $code)->first();
            if ($spare->current_stock > $left) {
                app(StockLedgerService::class)->record(['spare_id' => $spare->id, 'type' => 'adjustment_out', 'quantity' => $spare->current_stock - $left, 'transaction_date' => now()->toDateString(), 'reference_no' => 'COUNT', 'remarks' => 'Found when counting']);
            }
        }
        Carbon::setTestNow($this->now);
    }

    /** A few sample photos and papers, so the file boxes are not empty. */
    protected function papers(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            return;
        }
        $add = function ($model, string $name, string $kind, ?string $stage, string $who) {
            $image = imagecreatetruecolor(640, 440);
            imagefill($image, 0, 0, imagecolorallocate($image, ...['photo' => [203, 209, 143], 'bill' => [255, 255, 255], 'quotation' => [240, 244, 250], 'report' => [250, 246, 236]][$kind] ?? [232, 238, 228]));
            $ink = imagecolorallocate($image, 3, 38, 28);
            imagestring($image, 5, 40, 40, 'SAMPLE', $ink);
            imagestring($image, 5, 40, 80, $name, $ink);
            for ($y = 140; $y < 380; $y += 30) {
                imageline($image, 40, $y, 600, $y, imagecolorallocate($image, 150, 160, 150));
            }
            ob_start();
            imagejpeg($image, null, 80);
            $data = ob_get_clean();
            imagedestroy($image);
            $path = 'pm/' . strtolower(class_basename($model)) . '/' . $model->getKey() . '/' . Str::random(20) . '.jpg';
            Storage::disk('local')->put($path, $data);
            $model->attachments()->create(['category' => $kind, 'title' => $name, 'file_name' => Str::slug($name) . '.jpg', 'file_path' => $path, 'disk' => 'local', 'stage' => $stage, 'mime_type' => 'image/jpeg', 'file_size' => strlen($data), 'uploaded_by' => $this->users[$who]->id]);
        };
        $requests = MaintenanceRequest::withoutGlobalScopes()->latest('id')->limit(40)->get();
        foreach ($requests as $i => $r) {
            if ($i % 2 === 0) {
                $add($r, 'Photo of the problem', 'photo', 'raised', 'employee');
                $add($r, 'Second photo from the side', 'photo', 'raised', 'employee');
            }
            if ($r->inspections()->exists() && $i % 3 === 0) {
                $add($r->inspections()->first(), 'Photo from the check', 'photo', 'inspection', 'inspector');
            }
            if ($r->assessments()->exists() && $i % 3 === 1) {
                $add($r->assessments()->first(), 'Price from the supplier', 'quotation', 'assessment', 'expert');
            }
        }
        foreach (WorkOrder::withoutGlobalScopes()->where('status', 'closed')->latest('id')->limit(12)->get() as $w) {
            $add($w, 'After the repair', 'after_photo', 'repair', 'technician');
            $add($w, 'Bill for the parts', 'bill', 'repair', 'technician');
        }
        foreach (Purchase::withoutGlobalScopes()->whereIn('status', ['received', 'ordered'])->get() as $p) {
            $add($p, 'Bill from the supplier', 'bill', null, 'store');
        }
        foreach (Meeting::withoutGlobalScopes()->whereIn('kind', ['repair', 'amc', 'supplier'])->get() as $m) {
            $add($m, 'Signed meeting notes', 'document', null, 'manager');
        }
        foreach (AmcContract::withoutGlobalScopes()->get() as $a) {
            $add($a, 'Signed contract', 'contract', null, 'manager');
        }
        foreach ($this->machines->take(25) as $a) {
            $add($a, 'Machine manual, first page', 'manual', null, 'supervisor');
            $add($a, 'Name plate', 'photo', null, 'supervisor');
        }
    }

    protected function registers(): void
    {
        $lines = [
            'ac' => [['AHU 1', 'Packing hall'], ['AHU 2', 'Tablet section'], ['AHU 3', 'Gold section'], ['ECU 1', 'Gold section'], ['ECU 2', 'Laboratory'], ['AC 1', 'Laboratory'], ['AC 2', 'Server room'], ['AC 3', 'Office'], ['AC 4', 'Meeting room']],
            'cctv' => [['Camera 1', 'Main gate'], ['Camera 2', 'Store'], ['Camera 3', 'Packing hall'], ['Camera 4', 'Loading bay'], ['Camera 5', 'Boiler'], ['Camera 6', 'Office'], ['Camera 7', 'Gold section'], ['Camera 8', 'Back gate'], ['Camera 9', 'Canteen'], ['Camera 10', 'Parking']],
            'machines' => [['Boiler', 'Boiler house'], ['Air compressor', 'Compressor room'], ['Generator', 'Generator yard'], ['Water pump 1', 'Pump house'], ['Water pump 2', 'Pump house'], ['Cooling tower', 'Roof'], ['Water treatment plant', 'Behind the boiler'], ['Goods lift', 'Store']],
        ];
        $notes = ['ac' => ['Not cooling', 'Water is dripping', 'Filter is dirty'], 'cctv' => ['No picture', 'Picture is not clear', 'Recording stopped'], 'machines' => ['Makes a loud noise', 'Oil is leaking', 'Pressure is low']];
        foreach ($this->companies() as $c => $entity) {
            foreach ($lines as $code => $points) {
                $register = Register::where('code', $code)->first();
                if (!$register) {
                    continue;
                }
                foreach ($points as $i => [$name, $place]) {
                    $point = RegisterPoint::create(['register_id' => $register->id, 'entity_id' => $entity, 'name' => $name, 'place' => $place]);
                    $rows = [];
                    for ($d = 90; $d >= 0; $d--) {
                        $day = $this->now->copy()->subDays($d)->setTime(9, 20 + $i);
                        // Today is half filled in: AC lines and the first cameras are done, the rest is waiting
                        if (($d === 0 && ($code === 'machines' || $i > 4)) || ($day->isSunday() && $code !== 'cctv' && $d > 1)) {
                            continue;
                        }
                        $bad = ($i === 3 && $d < 9 && $d > 5) || ($i === 1 && $d <= 1 && $c === 0) || mt_rand(1, 60) === 1;
                        $status = $bad ? 'problem' : (mt_rand(1, 100) <= 6 && $code !== 'cctv' ? 'off' : 'ok');
                        $readings = $status === 'off' ? null : ['ac' => ['temp' => (string) mt_rand(20, 26), 'humidity' => (string) mt_rand(42, 60)], 'cctv' => ['days' => (string) mt_rand(28, 30)], 'machines' => ['hours' => (string) mt_rand(5, 8)]][$code];
                        $rows[] = ['point_id' => $point->id, 'entry_date' => $day->toDateString(), 'status' => $status, 'readings' => $readings ? json_encode($readings) : null,
                            'note' => $bad ? $notes[$code][($d + $i) % 3] : ($status === 'ok' && mt_rand(1, 25) === 1 ? 'Cleaned today' : null), 'user_id' => $this->users['operator']->id, 'created_at' => $day->min($this->now), 'updated_at' => $day->min($this->now)];
                    }
                    RegisterEntry::insert($rows);
                }
            }
        }
    }

    /** Work permits, one or more at every step. */
    protected function permits(): void
    {
        $jobs = WorkOrder::with('asset')->whereNotNull('asset_id')->latest('id')->limit(12)->get();
        foreach (['draft', 'issued', 'active', 'active', 'closed', 'closed', 'cancelled'] as $i => $status) {
            if (!($job = $jobs[$i] ?? null)) {
                return;
            }
            $ago = $status === 'closed' ? 20 + $i : 0;
            $from = $this->now->copy()->subDays($ago)->subHours(2);
            $this->at('supervisor', $from);
            [$type, $work, $danger] = [['electrical', 'Work on the panel', 'Electric shock'], ['hot_work', 'Welding on the frame', 'Fire, sparks'], ['height', 'Work on the roof', 'Falling down'], ['confined_space', 'Cleaning inside the tank', 'No fresh air']][$i % 4];
            $approved = in_array($status, ['active', 'closed']);
            $permit = SafetyPermit::create(['permit_no' => DocumentNumberService::next('permit'), 'work_order_id' => $job->id, 'asset_id' => $job->asset_id, 'work_location' => $job->asset->location ?: 'Near the machine', 'work_description' => $work, 'permit_type' => $type, 'hazards_identified' => $danger, 'safety_precautions' => 'Switch off, put a lock and a tag. A second person stays near.', 'ppe_requirements' => 'Helmet, gloves, safety shoes',
                'issued_by' => Auth::id(), 'approved_by' => $approved ? $this->users['safety']->id : null, 'approved_at' => $approved ? $from->copy()->addMinutes(20) : null, 'valid_from' => $from, 'valid_until' => $from->copy()->addHours(10), 'status' => $status,
                'closure_remarks' => ['closed' => 'Work finished, area is clean', 'cancelled' => 'Work moved to next week'][$status] ?? null, 'closed_by' => in_array($status, ['closed', 'cancelled']) ? $this->users['safety']->id : null, 'closed_at' => in_array($status, ['closed', 'cancelled']) ? $from->copy()->addHours(6) : null]);
            if ($approved) {
                $permit->lotoRecords()->create(['energy_source' => 'Electrical', 'isolation_point' => 'Main panel', 'lock_number' => 'L-' . (10 + $i), 'tag_number' => 'T-' . (10 + $i), 'isolated_at' => $from->copy()->addMinutes(25), 'isolated_by' => $this->users['electrician']->id, 'verified_by' => $this->users['safety']->id,
                    'deisolated_at' => $status === 'closed' ? $from->copy()->addHours(5) : null, 'deisolated_by' => $status === 'closed' ? $this->users['electrician']->id : null]);
            }
        }
        Carbon::setTestNow($this->now);
    }

    /** Meter, coal and water readings of the last month. */
    protected function meters(): void
    {
        $service = app(PlantLogService::class);
        $types = LogType::whereIn('code', ['ENERGY', 'FUEL', 'ETP'])->pluck('id', 'code');
        $meter = 48210; $stock = 9000;
        for ($d = 30; $d >= 0; $d--) {
            $this->at('operator', $this->now->copy()->subDays($d)->setTime(8, 30));
            $data = fn (string $code) => ['log_type_id' => $types[$code], 'log_date' => now()->toDateString(), 'operator_id' => $this->users['operator']->id];
            if (isset($types['ENERGY'])) {
                $used = mt_rand(380, 520);
                $service->create($data('ENERGY') + ['opening_reading' => $meter, 'closing_reading' => $meter += $used, 'unit' => 'kWh'], ['energy_import' => $used, 'max_demand' => mt_rand(110, 150), 'power_factor' => mt_rand(92, 99) / 100]);
            }
            if (isset($types['FUEL'])) {
                $in = $d % 7 === 3 ? 3000 : 0; $burnt = mt_rand(340, 460); $open = $stock; $stock += $in - $burnt;
                $service->create($data('FUEL'), ['fuel_type' => 'Coal', 'opening_stock' => $open, 'received_qty' => $in, 'consumed_qty' => $burnt, 'closing_stock' => $stock]);
            }
            if (isset($types['ETP'])) {
                $water = mt_rand(38, 55);
                $service->create($data('ETP'), ['water_input' => $water, 'water_output' => $water - 3, 'treated_qty' => $water - 5, 'ph' => mt_rand(68, 78) / 10, 'tds' => mt_rand(380, 520)]);
            }
        }
        Carbon::setTestNow($this->now);
    }

    protected function quietAlerts(): void
    {
        // Leave a handful of new alerts per person, not hundreds
        foreach ($this->users as $user) {
            $new = Notification::where('user_id', $user->id)->latest('id')->limit(4)->pluck('id');
            Notification::where('user_id', $user->id)->whereNotIn('id', $new)->update(['is_read' => true, 'read_at' => $this->now]);
        }
    }

    /** Small things, so no page of the demo is empty. */
    protected function extras(): void
    {
        $this->at('technician', $this->now);
        $spares = Spare::orderBy('id')->limit(12)->get();
        foreach ($this->machines->take(30) as $i => $asset) {
            foreach ([0, 5] as $k) {
                $spare = $spares[($i + $k) % max(1, $spares->count())] ?? null;
                if ($spare) {
                    AssetBom::firstOrCreate(['asset_id' => $asset->id, 'spare_id' => $spare->id], ['quantity' => 1 + $i % 2, 'unit' => $spare->uom, 'criticality' => $k ? 'medium' : 'high']);
                }
            }
            foreach ([60, 30, 1] as $k => $ago) {
                DB::table('pm_asset_readings')->insert(['asset_id' => $asset->id, 'reading_date' => $this->now->copy()->subDays($ago)->toDateString(), 'reading_type' => $i % 2 ? 'temperature' : 'vibration', 'value' => $i % 2 ? 48 + $i % 9 + $k * 2 : 2.1 + $i % 4 * .3 + $k * .2, 'recorded_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach (DB::table('pm_technical_assessments')->orderByDesc('id')->limit(40)->pluck('id') as $i => $id) {
            if ($spare = $spares[$i % max(1, $spares->count())] ?? null) {
                DB::table('pm_technical_assessment_spares')->insert(['assessment_id' => $id, 'spare_id' => $spare->id, 'spare_name' => $spare->name, 'quantity' => 1 + $i % 2, 'estimated_cost' => $spare->unit_cost * (1 + $i % 2), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach (WorkOrder::latest('id')->limit(25)->get() as $order) {
            foreach (['Switch off and lock the machine', 'Check and repair', 'Clean and test run'] as $k => $text) {
                $done = $order->status === 'closed' || ($order->status === 'in_progress' && $k === 0);
                DB::table('pm_work_order_tasks')->insert(['work_order_id' => $order->id, 'description' => $text, 'is_done' => $done, 'done_by' => $done ? $order->assigned_to : null, 'done_at' => $done ? $order->updated_at : null, 'created_at' => $order->created_at, 'updated_at' => $order->updated_at]);
            }
        }
        foreach (self::REPORTS as [$name, $definition]) {
            $clean = ReportBuilder::clean($definition);
            CustomReport::create(['name' => $name, 'dataset' => $clean['dataset'], 'definition' => $clean, 'is_shared' => true, 'user_id' => $this->users['manager']->id ?? Auth::id()]);
        }
        Carbon::setTestNow($this->now);
    }

    protected function contractsAndInspections(): void
    {
        $this->at('compliance', $this->now);
        $m = fn (int $i) => $this->machines[$i % $this->machines->count()];

        foreach ([['Fire Safety Inspection', 'Fire safety certificate', 'Fire Department', -350, 365, 4], ['Electrical Inspection', 'Yearly electrical inspection', 'Electrical Inspector', -380, 365, 9],
            ['Pressure Vessel Testing', 'Pressure vessel test', 'Factory Inspectorate', -200, 730, 14], ['Safety Inspection', 'Yearly safety inspection', 'Factory Inspectorate', -120, 365, 21], ['Boiler Inspection', 'Boiler inspection', 'Boiler Inspector', -30, 365, 26], ['Lifting Equipment Inspection', 'Goods lift test', 'Factory Inspectorate', -352, 365, 33]] as $n => [$type, $name, $authority, $ago, $every, $i]) {
            $last = $this->now->copy()->addDays($ago);
            $c = Compliance::create(['compliance_no' => DocumentNumberService::next('compliance'), 'asset_id' => $m($i)->id, 'compliance_type' => $type, 'inspection_name' => $name, 'authority' => $authority, 'agency' => $authority, 'department_id' => $m($i)->department_id,
                'frequency_days' => $every, 'last_inspection_date' => $last->toDateString(), 'next_due_date' => $last->copy()->addDays($every)->toDateString(), 'certificate_no' => 'SAMPLE-' . ($n + 1), 'result' => 'passed', 'created_by' => Auth::id()]);
            $c->records()->create(['inspection_date' => $last->toDateString(), 'next_due_date' => $c->next_due_date, 'certificate_no' => $c->certificate_no, 'agency' => $authority, 'result' => 'passed', 'recorded_by' => Auth::id()]);
            $c->refreshStatus(30);
            if ($n === 4) {
                $c->fill(['result' => 'failed', 'status' => 'failed']);
            }
            $c->save();
        }
        foreach ([['DEMO-I1', 'Weighing scale 500 kg', -340, 365, 2], ['DEMO-I2', 'Pressure gauge', -390, 365, 7], ['DEMO-I3', 'Digital thermometer', -60, 180, 12], ['DEMO-I4', 'Weighing scale 50 kg', -362, 365, 17], ['DEMO-I5', 'Vernier caliper', -30, 365, 22]] as [$code, $name, $ago, $every, $i]) {
            $last = $this->now->copy()->addDays($ago);
            $c = Calibration::create(['instrument_code' => $code, 'instrument_name' => $name, 'asset_id' => $m($i)->id, 'department_id' => $m($i)->department_id, 'agency' => 'Sample Calibration Lab', 'frequency_days' => $every,
                'last_calibration_date' => $last->toDateString(), 'next_due_date' => $last->copy()->addDays($every)->toDateString(), 'result' => 'passed', 'created_by' => Auth::id()]);
            $c->refreshStatus(30);
            if ($code === 'DEMO-I5') {
                $c->status = 'under_calibration';
            }
            $c->save();
            foreach ([1, 0] as $k) {
                $on = $last->copy()->subDays($every * $k);
                $c->records()->create(['calibration_date' => $on->toDateString(), 'next_due_date' => $on->copy()->addDays($every)->toDateString(), 'certificate_no' => 'SAMPLE-C' . $c->id . $k, 'agency' => 'Sample Calibration Lab', 'result' => 'passed', 'recorded_by' => Auth::id()]);
            }
        }
    }
}
