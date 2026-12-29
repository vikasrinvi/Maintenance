<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\CustomReport;
use App\Models\Department;
use App\Models\Entity;
use App\Models\MachineStop;
use App\Models\MaintenanceRequest;
use App\Models\Notification;
use App\Models\Process;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\EfficiencyService;
use App\Services\Erp\ErpSyncService;
use App\Services\MachineSheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Two companies, requests without a machine, live start/stop, own reports and the ERP copy. All data here is made up. */
class CompanyAndProcessTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected Entity $one;
    protected Entity $two;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->one = Entity::create(['code' => 'AA', 'name' => 'Alpha Foods', 'short_name' => 'Alpha']);
        $this->two = Entity::create(['code' => 'BB', 'name' => 'Beta Foods', 'short_name' => 'Beta']);
        Asset::withoutGlobalScopes()->update(['entity_id' => $this->one->id]);
        Asset::where('asset_code', 'CMP-01')->update(['entity_id' => $this->two->id]);
    }

    /** A new person using the app: nothing carried over from the last request. */
    protected function as(string $name)
    {
        $this->app->forgetScopedInstances();
        return $this->actingAs(User::where('email', $name . '@plant.com')->firstOrFail());
    }

    protected function general(array $data = []): array
    {
        return $data + ['subject_type' => 'building', 'subject' => 'Toilet door', 'location' => 'First floor', 'entity_id' => $this->one->id,
            'department_id' => Department::where('is_active', true)->value('id'), 'request_type' => 'breakdown', 'priority' => 'high', 'problem_description' => 'Hinge is broken.'];
    }

    public function test_companies_are_kept_apart(): void
    {
        $other = Asset::where('asset_code', 'CMP-01')->first();
        $own   = Asset::where('asset_code', 'GRD-01')->first();
        $this->as('employee')->post('/requests', $this->general(['subject' => 'Beta gate', 'entity_id' => $this->two->id]))->assertSessionHasNoErrors();
        $r = MaintenanceRequest::latest('id')->first();

        // Everyone sees both until limited; the picker narrows the view
        $this->as('manager')->get('/assets')->assertSee('CMP-01')->assertSee('GRD-01');
        $this->as('manager')->post('/entity', ['entity_id' => $this->two->id])->assertRedirect();
        $this->app->forgetScopedInstances();
        $this->get('/assets')->assertSee('CMP-01')->assertDontSee('GRD-01');
        $this->as('manager')->post('/entity', ['entity_id' => '']);
        $this->app->forgetScopedInstances();
        $this->get('/assets')->assertSee('GRD-01');

        // Limited to Alpha
        User::where('email', 'manager@plant.com')->first()->entities()->sync([$this->one->id]);
        $this->as('manager')->get('/assets')->assertSee('GRD-01')->assertDontSee('CMP-01');
        $this->as('manager')->get('/assets/' . $own->id)->assertOk();
        $this->as('manager')->get('/assets/' . $other->id)->assertNotFound();
        $this->as('manager')->get('/requests/' . $r->id)->assertNotFound();
        $this->as('manager')->get('/assets?entity_id=' . $this->two->id)->assertDontSee('CMP-01');
        $this->as('manager')->post('/requests', $this->general(['entity_id' => $this->two->id]))->assertSessionHasErrors('entity_id');
        // A machine they add belongs to their only company
        $this->as('manager')->post('/assets', ['asset_code' => 'NEW-1', 'name' => 'New one', 'criticality' => 'low', 'status' => 'active', 'capacity_hours' => 360])->assertSessionHasNoErrors();
        $this->assertSame($this->one->id, Asset::withoutGlobalScopes()->where('asset_code', 'NEW-1')->value('entity_id'));
        $this->as('manager')->put('/assets/' . $own->id, ['asset_code' => 'GRD-01', 'name' => 'x', 'criticality' => 'low', 'status' => 'active', 'entity_id' => $this->two->id])->assertSessionHasErrors('entity_id');
        foreach (['/', '/analytics', '/machine-needs', '/tools', '/purchases', '/meetings', '/requests', '/work-orders', '/production', '/pm/plans', '/pm/schedules', '/pm/calendar', '/pm/logs', '/permits', '/compliances', '/calibrations', '/daily-logs',
            '/reports', '/reports/machine-efficiency', '/reports/company-efficiency', '/reports/process-efficiency', '/reports/efficiency-comparison', '/reports/consumption-by-machine', '/reports/maintenance-history', '/reports/pm-schedule', '/reports/request-register', '/reports/reliability', '/reports/downtime-register'] as $page) {
            $res = $this->as('manager')->get($page);
            $this->assertContains($res->status(), [200], $page);
            $res->assertDontSee('CMP-01');
        }
    }

    public function test_request_without_a_machine_goes_all_the_way(): void
    {
        $this->as('employee')->get('/requests/create')->assertOk();
        $this->as('employee')->post('/requests', $this->general(['subject' => '', 'department_id' => '']))->assertSessionHasErrors(['subject', 'department_id']);
        $this->as('employee')->post('/requests', $this->general(['subject_type' => 'machine']))->assertSessionHasErrors('asset_id');
        $this->as('employee')->post('/requests', $this->general())->assertSessionHasNoErrors();
        $r = MaintenanceRequest::latest('id')->first();
        $this->assertNull($r->asset_id);
        $this->assertSame($this->one->id, $r->entity_id);

        $this->as('inspector')->post("/requests/{$r->id}/inspection", ['inspection_date' => now(), 'actual_problem' => 'Hinge', 'safety_risk' => 'low', 'production_impact' => 'none', 'recommendation' => 'proceed'])->assertSessionHasNoErrors();
        $this->as('expert')->post("/requests/{$r->id}/assessment", ['assessment_date' => now(), 'failure_nature' => 'Rust', 'action_required' => 'replace', 'estimated_labour_cost' => 300])->assertSessionHasNoErrors();
        $this->as('manager')->post("/requests/{$r->id}/approval", ['action' => 'approved', 'approved_cost' => 300, 'remarks' => 'Fine by me'])->assertSessionHasNoErrors();
        $wo = WorkOrder::where('request_id', $r->id)->first();
        $this->assertSame(['building', 'Toilet door', null], [$wo->subject_type, $wo->subject, $wo->asset_id]);

        $this->as('admin')->get('/work-orders/' . $wo->id)->assertOk()->assertSee('Toilet door');
        $this->as('supervisor')->post("/work-orders/{$wo->id}/assign", ['assigned_to' => User::where('email', 'technician@plant.com')->value('id'), 'planned_start' => now()->format('Y-m-d H:i'), 'planned_end' => now()->addHour()->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $this->as('technician')->post("/work-orders/{$wo->id}/start")->assertSessionHasNoErrors();
        $this->as('technician')->post("/work-orders/{$wo->id}/complete", ['actual_problem_found' => 'Rusted hinge', 'work_performed' => 'New hinge'])->assertSessionHasNoErrors();
        $this->as('supervisor')->post("/work-orders/{$wo->id}/verify", ['decision' => 'approved', 'machine_operation_ok' => 1, 'safety_ok' => 1, 'repair_quality_ok' => 1, 'production_ready' => 1, 'remarks' => 'Fine by me', 'final_machine_status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $wo->fresh()->status);
        $this->assertSame('closed', $r->fresh()->status);

        foreach (["/requests/{$r->id}", "/work-orders/{$wo->id}", '/requests?subject_type=general', '/requests', '/work-orders', '/', '/reports/build?dataset=requests'] as $page) {
            $this->as('admin')->get($page)->assertOk();
        }
        // Alerts in the top bar name it too, so look at the list itself
        $listed = fn (string $type) => $this->as('admin')->get('/requests?subject_type=' . $type)->viewData('requests')->contains('id', $r->id);
        $this->assertTrue($listed('general'));
        $this->assertFalse($listed('machine'));
    }

    public function test_alerts_reach_only_people_of_that_company(): void
    {
        $inspector = User::where('email', 'inspector@plant.com')->first();
        $inspector->entities()->sync([$this->two->id]);
        $before = Notification::where('user_id', $inspector->id)->count();
        $this->as('employee')->post('/requests', $this->general());
        $this->assertSame($before, Notification::where('user_id', $inspector->id)->count());
        $this->as('employee')->post('/requests', $this->general(['entity_id' => $this->two->id]));
        $this->assertGreaterThan($before, Notification::where('user_id', $inspector->id)->count());
    }

    public function test_process_is_started_and_stopped_live(): void
    {
        Carbon::setTestNow('2026-12-10 08:00:00');
        CapacityLog::query()->delete();
        $asset = Asset::where('asset_code', 'GRD-01')->first();
        $asset->update(['rated_capacity' => 200, 'capacity_unit' => 'kg', 'capacity_hours' => 8]);
        $process = Process::create(['department_id' => $asset->department_id, 'name' => 'Fine grinding', 'standard_hours' => 4]);

        $this->as('manager')->post('/production/start', ['asset_id' => $asset->id, 'process_id' => $process->id, 'batch_no' => 'B-7', 'item_name' => 'Powder'])->assertSessionHasNoErrors();
        $run = CapacityLog::where('is_running', true)->sole();
        $this->as('manager')->get('/production')->assertOk()->assertSee('Running now')->assertSee('Fine grinding');
        $this->as('manager')->get('/analytics')->assertOk()->assertSee('Running now');
        $this->as('manager')->post('/production/start', ['asset_id' => $asset->id])->assertSessionHasErrors('start_time');
        $this->as('manager')->get("/production/{$run->id}/edit")->assertNotFound();

        Carbon::setTestNow('2026-12-10 13:00:00');
        $this->as('employee')->post("/production/{$run->id}/stop", ['output_quantity' => 1, 'stop_reason' => 'completed'])->assertForbidden();
        $this->as('manager')->post("/production/{$run->id}/stop", ['output_quantity' => 200, 'stop_reason' => 'breakdown'])->assertRedirect(route('requests.create', ['asset_id' => $asset->id]));
        $run->refresh();
        // 200 kg should take 4 h with this process, it took 5 h
        $this->assertSame([5.0, 80.0, false], [(float) $run->hours_run, (float) $run->efficiency(), $run->is_running]);
        $this->as('manager')->post("/production/{$run->id}/stop", ['output_quantity' => 5, 'stop_reason' => 'completed'])->assertSessionHasErrors('stopped_at');

        // The standard time of old runs does not change
        $this->as('manager')->put("/processes/{$process->id}", ['department_id' => $asset->department_id, 'name' => 'Fine grinding', 'standard_hours' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(80.0, (float) $run->fresh()->efficiency());
    }

    public function test_long_runs_are_shared_over_their_days_and_compared(): void
    {
        Carbon::setTestNow('2026-12-20 09:00:00');
        CapacityLog::query()->delete();
        $asset = Asset::where('asset_code', 'GRD-01')->first();
        $asset->update(['rated_capacity' => 1000, 'capacity_unit' => 'kg', 'capacity_hours' => null]);
        $process = Process::create(['department_id' => $asset->department_id, 'name' => 'Fermentation', 'standard_hours' => 96]);
        $this->as('manager')->post('/production', ['asset_id' => $asset->id, 'process_id' => $process->id, 'log_date' => '2026-12-10', 'start_time' => '12:00',
            'stop_date' => '2026-12-14', 'stop_time' => '12:00', 'output_quantity' => 1000])->assertSessionHasNoErrors();

        $service = app(EfficiencyService::class);
        $all = $service->byProcess(['from' => '2026-12-01', 'to' => '2026-12-31'])->first();
        $this->assertEqualsWithDelta(100, $all['efficiency'], 0.1);
        $this->assertEqualsWithDelta(96, $all['hours'], 0.05);
        // Only the 11th and 12th: 48 of the 96 hours
        $part = $service->byMachine(['from' => '2026-12-11', 'to' => '2026-12-12'])->first(fn ($r) => $r['asset']->id === $asset->id);
        $this->assertEqualsWithDelta(48, $part['hours'], 0.05);
        $this->assertEqualsWithDelta(500, $part['output'], 1);
        // Without a standard time the comparison uses how full the machine was: 100% before, 50% now
        $process->delete();
        CapacityLog::query()->update(['capacity_hours' => null]);
        $this->as('manager')->post('/production', ['asset_id' => $asset->id, 'log_date' => '2026-12-18', 'hours_run' => 5, 'output_quantity' => 500])->assertSessionHasNoErrors();
        $row = $service->compare(['from' => '2026-12-16', 'to' => '2026-12-20'])->first(fn ($r) => $r['asset']->id === $asset->id);
        $this->assertSame('capacity_used', $row['by']);
        $this->assertEqualsWithDelta(-50, $row['change'], 0.2);

        foreach (['efficiency-comparison', 'process-efficiency', 'company-efficiency', 'department-efficiency', 'running-time', 'machine-efficiency'] as $report) {
            foreach (['', '&export=csv', '&export=pdf'] as $export) {
                $this->as('manager')->get("/reports/{$report}?from=2026-12-01&to=2026-12-31&group=day{$export}")->assertOk();
            }
        }
    }

    public function test_own_reports(): void
    {
        foreach (array_keys(\App\Services\ReportBuilder::datasets()) as $set) {
            $fields = \App\Services\ReportBuilder::datasets()[$set]['fields'];
            $text = array_key_first(array_filter($fields, fn ($f) => $f[2] === 'text'));
            $all = http_build_query(['dataset' => $set, 'columns' => array_keys($fields), 'from' => '2020-01-01', 'to' => '2030-01-01']);
            $this->as('admin')->get("/reports/build?{$all}")->assertOk();
            foreach (['csv', 'pdf'] as $type) {
                $this->as('admin')->get("/reports/build?{$all}&group[]={$text}&export={$type}")->assertOk();
            }
        }

        // Unknown fields and rules never reach the database
        $this->as('admin')->get('/reports/build?' . http_build_query(['dataset' => 'requests', 'columns' => ['number', 'id); DROP TABLE users'], 'group' => ['1;'], 'sort' => 'x`', 'dir' => 'desc;',
            'filters' => [['field' => 'password', 'op' => 'eq', 'value' => 'x'], ['field' => 'number', 'op' => '= 1 OR', 'value' => '1'], ['field' => 'number', 'op' => 'like', 'value' => "' OR 1=1 --"]]]))
            ->assertOk()->assertSee('Nothing found');

        $definition = json_encode(['dataset' => 'requests', 'columns' => ['estimated'], 'group' => ['company', 'department']]);
        $this->as('manager')->post('/reports/build', ['name' => 'Cost by company', 'definition' => $definition])->assertSessionHasNoErrors();
        $report = CustomReport::sole();
        $this->as('manager')->get("/reports/custom/{$report->id}")->assertOk()->assertSee('Cost by company');
        $this->as('admin')->get("/reports/custom/{$report->id}")->assertForbidden();
        $report->update(['is_shared' => true]);
        $this->as('admin')->get("/reports/custom/{$report->id}")->assertOk();
        $this->as('depthead')->delete("/reports/custom/{$report->id}")->assertForbidden();
        $this->as('manager')->delete("/reports/custom/{$report->id}")->assertRedirect();
        $this->assertSame(0, CustomReport::count());
    }

    public function test_own_reports_stay_inside_the_company_and_department(): void
    {
        User::where('email', 'manager@plant.com')->first()->entities()->sync([$this->one->id]);
        $this->as('manager')->get('/reports/build?dataset=machines&columns[]=machine_code')->assertOk()->assertSee('GRD-01')->assertDontSee('CMP-01');
    }

    public function test_masters_are_copied_from_the_erp(): void
    {
        config(['database.connections.erp' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('erp');
        $s = Schema::connection('erp');
        $s->create('entity_mast', function ($t) { $t->string('ENTITY_CODE'); $t->string('ENTITY_NAME'); $t->string('short_name')->nullable(); $t->integer('status'); });
        $s->create('dept_mast', function ($t) { $t->string('DEPT_CODE'); $t->string('DEPT_NAME'); $t->integer('status'); });
        $s->create('equipment_masters', function ($t) { $t->id(); $t->string('eqpt_code'); $t->string('eqpt_name'); $t->string('dept_id')->nullable(); $t->string('capacity')->nullable(); $t->string('eqpt_um')->nullable(); $t->string('ENTITY_CODE'); });
        $erp = DB::connection('erp');
        $erp->table('entity_mast')->insert(['ENTITY_CODE' => 'CC', 'ENTITY_NAME' => 'Gamma &amp; Sons', 'short_name' => 'Gamma', 'status' => 1]);
        $erp->table('dept_mast')->insert(['DEPT_CODE' => 'Z1', 'DEPT_NAME' => 'Made up  dept', 'status' => 1]);
        $erp->table('equipment_masters')->insert([
            ['eqpt_code' => 'Z-1', 'eqpt_name' => 'TEST MIXER', 'dept_id' => 'Z1', 'capacity' => '200', 'eqpt_um' => 'KILOGRAMS', 'ENTITY_CODE' => 'CC'],
            ['eqpt_code' => 'Z-2', 'eqpt_name' => 'TEST KHARAL', 'dept_id' => null, 'capacity' => '1O', 'eqpt_um' => 'KILOGRAMS', 'ENTITY_CODE' => 'CC'],
        ]);

        $result = app(ErpSyncService::class)->run();
        $this->assertSame([2, 0], $result['counts']['Machines']);
        $this->assertCount(2, $result['warnings']);
        $this->assertSame('Gamma & Sons', Entity::where('code', 'CC')->value('name'));
        $a = Asset::where('asset_code', 'Z-1')->first();
        $this->assertSame([200.0, 'kg', 'Made up dept'], [(float) $a->rated_capacity, $a->capacity_unit, $a->department->name]);

        // A correction made here stays, a new name in the ERP comes over
        $a->update(['rated_capacity' => 150]);
        $erp->table('equipment_masters')->where('id', 1)->update(['eqpt_name' => 'TEST MIXER 2']);
        $this->assertSame([0, 1], app(ErpSyncService::class)->run()['counts']['Machines']);
        $this->assertSame(['TEST MIXER 2', 150.0], [$a->fresh()->name, (float) $a->fresh()->rated_capacity]);

        // Processes come with the machines that can do them; the time and capacity set here stay
        $s->create('process_mast', function ($t) { $t->integer('id'); foreach (['PROCESS_CODE', 'PROCESS_NAME', 'EQPT_MASTER_ID', 'DEPT_CODE'] as $c) { $t->string($c)->nullable(); } $t->integer('ACTIVE'); });
        $erp->table('process_mast')->insert([
            ['id' => 5, 'PROCESS_CODE' => 'MX', 'PROCESS_NAME' => 'MIXING  TEST', 'EQPT_MASTER_ID' => '1, 999', 'DEPT_CODE' => 'Z1', 'ACTIVE' => 1],
            ['id' => 6, 'PROCESS_CODE' => 'MX2', 'PROCESS_NAME' => 'MIXING TEST', 'EQPT_MASTER_ID' => '', 'DEPT_CODE' => 'Z1', 'ACTIVE' => 1],
        ]);
        $sync = app(ErpSyncService::class);
        $this->assertStringContainsString('1 of its machines are not', implode(' ', $sync->run()['warnings']));
        $mix = Process::where('erp_id', 5)->sole();
        $machine = Asset::where('erp_id', 1)->sole();
        $this->assertSame(['MIXING TEST', [$machine->id]], [$mix->name, $mix->machines->modelKeys()]);
        $this->assertSame('MIXING TEST (MX2)', Process::where('erp_id', 6)->sole()->name);
        $mix->update(['standard_hours' => 7]);
        $mix->machines()->updateExistingPivot($machine->id, ['capacity' => 90, 'unit' => 'kg', 'basis' => 'hour']);
        $this->assertSame([0, 0], $sync->run()['counts']['Processes']);
        $this->assertEquals([7, 90], [$mix->fresh()->standard_hours, $mix->machines()->first()->pivot->capacity]);

        $this->as('manager')->post('/admin/erp/sync')->assertForbidden();
        $this->as('admin')->from('/admin/erp')->post('/admin/erp/sync')->assertRedirect('/admin/erp');
        $this->as('admin')->get('/admin/erp')->assertOk()->assertSee('Gamma');
    }

    public function test_capacity_in_different_terms_and_pauses(): void
    {
        $asset = Asset::where('asset_code', 'GRD-01')->first(); // 200 kg in one batch of 8 h
        $process = Process::create(['department_id' => $asset->department_id, 'name' => 'Tablet making', 'is_active' => true]);
        $this->as('admin')->put("/assets/{$asset->id}/processes", ['add' => $process->id])->assertSessionHasNoErrors();
        $this->as('admin')->put("/assets/{$asset->id}/processes", ['p' => [$process->id => ['capacity' => 100, 'unit' => 'pcs', 'basis' => 'minute', 'hours' => null]]])->assertSessionHasNoErrors();
        $this->as('manager')->get('/production')->assertOk()->assertSee('100 pcs every minute', false);

        // 100 a minute = 6000 an hour. Three hours with one hour of pause = two hours of work
        $noon = Carbon::parse(today()->toDateString() . ' 12:00');
        Carbon::setTestNow($noon);
        $this->as('manager')->post('/production/start', ['asset_id' => $asset->id, 'process_id' => $process->id])->assertSessionHasNoErrors();
        $run = CapacityLog::where('is_running', true)->sole();
        Carbon::setTestNow($noon->copy()->addHour());
        $this->as('manager')->post("/production/{$run->id}/pause", ['reason' => 'lunch'])->assertSessionHasNoErrors();
        $this->as('manager')->post("/production/{$run->id}/pause", ['reason' => 'lunch'])->assertSessionHasErrors('run');
        Carbon::setTestNow($noon->copy()->addHours(2));
        $this->assertSame(60, $run->fresh()->workedMinutes());
        $this->as('manager')->post("/production/{$run->id}/resume")->assertSessionHasNoErrors();
        Carbon::setTestNow($noon->copy()->addHours(3));
        $stop = function (array $d) use (&$run) { return $this->as('manager')->post("/production/{$run->id}/stop", $d + ['stop_reason' => 'completed']); };
        $stop(['output_quantity' => 5, 'output_unit' => 'kg'])->assertSessionHasErrors('output_unit');
        $stop(['output_quantity' => 750, 'output_unit' => 'dozen'])->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertEquals([2, 9000, 75, '750 dozen'], [$run->hours_run, $run->output_quantity, $run->efficiency(), $run->outputText()]);
        $m = app(EfficiencyService::class)->measure(collect([$run]));
        $this->assertEquals([75, 75], [$m['efficiency'], $m['capacity_used']]);

        // Stopped while paused: the pause does not count either
        $this->as('manager')->post('/production/start', ['asset_id' => $asset->id])->assertSessionHasNoErrors();
        $run = CapacityLog::where('is_running', true)->sole();
        Carbon::setTestNow($noon->copy()->addHours(5));
        $this->as('manager')->post("/production/{$run->id}/pause", ['reason' => 'power_cut']);
        Carbon::setTestNow($noon->copy()->addHours(6));
        $stop(['output_quantity' => 0.05, 'output_unit' => 'tonne'])->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertEquals([2, 50, 100], [$run->hours_run, $run->output_quantity, $run->efficiency()]);
        Carbon::setTestNow();
    }

    public function test_periods_of_a_day_with_reasons_and_own_hours(): void
    {
        // Can grind 500 kg in 8 hours
        $asset = Asset::where('asset_code', 'GRD-01')->first();
        $asset->update(['rated_capacity' => 500, 'capacity_unit' => 'kg', 'capacity_hours' => 8]);
        CapacityLog::where('asset_id', $asset->id)->delete();
        $process = Process::create(['department_id' => $asset->department_id, 'name' => 'Test grinding', 'is_active' => true]);
        $at = fn (string $time) => Carbon::setTestNow(today()->toDateString() . ' ' . $time);
        $run = fn () => CapacityLog::where('is_running', true)->sole();
        $post = fn (string $url, array $d = []) => $this->as('manager')->post($url, $d);
        Carbon::setTestNow(today()->startOfMonth()->addDays(9)->setTime(9, 0));

        // 9 to 11: 50 kg, then a power cut
        $post('/production/start', ['asset_id' => $asset->id, 'process_id' => $process->id, 'batch_no' => 'G1'])->assertSessionHasNoErrors();
        $at('11:00');
        $post("/production/{$run()->id}/pause", ['reason' => 'power_cut', 'output_quantity' => 50])->assertSessionHasNoErrors();
        $stop = MachineStop::whereNull('ended_at')->sole();
        $this->as('manager')->get('/production')->assertOk()->assertSee('Start again');

        // 11:30 to 3: 100 kg of the same batch
        $at('11:30');
        $post("/production/stops/{$stop->id}/again")->assertSessionHasNoErrors();
        $post("/production/stops/{$stop->id}/again")->assertSessionHasErrors('run');
        $this->assertSame(['G1', $process->id], [$run()->batch_no, $run()->process_id]);
        $at('15:00');
        $post("/production/{$run()->id}/stop", ['output_quantity' => 100, 'stop_reason' => 'completed'])->assertSessionHasNoErrors();

        $day = app(MachineSheetService::class)->days($asset, now())->first();
        $this->assertSame([['run', '09:00', '11:00'], ['stop', '11:00', '11:30'], ['run', '11:30', '15:00']], $day['lines']->map(fn ($l) => [$l['type'], $l['from']->format('H:i'), $l['to']->format('H:i')])->all());
        $this->assertEquals([5.5, 0.5, 150, 343.75, 43.6], [$day['hours'], $day['stopped'], $day['output'], $day['expected'], $day['efficiency']]);

        // The clock says 2 hours, somebody writes 4: 200 of 250 kg = 80 %. Also fewer hours, but never more than a day has
        $post('/production/start', ['asset_id' => $asset->id, 'process_id' => $process->id]);
        $at('17:00');
        $id = $run()->id;
        $post("/production/{$id}/stop", ['output_quantity' => 200, 'hours_run' => 20, 'stop_reason' => 'completed'])->assertSessionHasErrors('hours_run');
        $post("/production/{$id}/stop", ['output_quantity' => 200, 'hours_run' => 4, 'stop_reason' => 'completed'])->assertSessionHasNoErrors();
        $log = CapacityLog::find($id);
        $this->assertEquals([4, 2, 80], [$log->hours_run, $log->clock_hours, $log->efficiency()]);
        $this->as('manager')->put("/production/{$id}", ['asset_id' => $asset->id, 'process_id' => $process->id, 'log_date' => today()->toDateString(), 'start_time' => '15:00', 'stop_time' => '17:00', 'hours_run' => 1, 'output_quantity' => 50])->assertSessionHasNoErrors();
        $this->assertEquals([1, 2, 80], [$log->fresh()->hours_run, $log->fresh()->clock_hours, $log->fresh()->efficiency()]);

        // A stop written afterwards, with its own hours, then corrected
        $at('20:00');
        $post('/production/stops', ['asset_id' => $asset->id, 'started_at' => today()->toDateString() . ' 18:00', 'ended_at' => today()->toDateString() . ' 17:30', 'reason' => 'breakdown'])->assertSessionHasErrors('ended_at');
        $post('/production/stops', ['asset_id' => $asset->id, 'started_at' => today()->toDateString() . ' 17:00', 'ended_at' => today()->toDateString() . ' 19:00', 'hours' => 5, 'reason' => 'breakdown', 'remarks' => 'Belt broke'])->assertSessionHasNoErrors();
        $this->assertEquals(5.5, app(MachineSheetService::class)->days($asset, now())->first()['stopped']);
        $this->as('manager')->get("/production/sheet?asset_id={$asset->id}")->assertOk()->assertSee('Belt broke')->assertSee('Test grinding');
        $this->as('manager')->get("/production/sheet?process_id={$process->id}")->assertOk()->assertSee('GRD-01');
        $csv = $this->as('manager')->get("/production/sheet?asset_id={$asset->id}&export=csv")->streamedContent();
        $this->assertStringContainsString('Power cut', $csv);
        $this->assertStringContainsString('DAY TOTAL', $csv);
        $this->as('manager')->get('/reports/machine-stops')->assertOk()->assertSee('Belt broke');
        $this->as('employee')->get('/production/sheet')->assertStatus($this->as('employee')->get('/production')->getStatusCode());

        // Stopped without an amount: the batch waits, the time in between does not count
        $post('/production/start', ['asset_id' => $asset->id]);
        $at('21:00');
        $post("/production/{$run()->id}/pause", ['reason' => 'lunch'])->assertSessionHasNoErrors();
        $at('21:30');
        $post("/production/{$run()->id}/resume")->assertSessionHasNoErrors();
        $this->assertSame(0, MachineStop::whereNull('ended_at')->count());
        $at('22:30');
        $post("/production/{$run()->id}/stop", ['output_quantity' => 125, 'stop_reason' => 'completed'])->assertSessionHasNoErrors();
        $this->assertEquals([2, 100], [CapacityLog::latest('id')->first()->hours_run, CapacityLog::latest('id')->first()->efficiency()]);
        Carbon::setTestNow();
    }
}
