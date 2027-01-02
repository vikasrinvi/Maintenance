<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Batch;
use App\Models\Entity;
use App\Models\JobStep;
use App\Models\MaintenanceRequest;
use App\Models\Process;
use App\Models\User;
use App\Services\Erp\ErpImportService;
use App\Services\Erp\ErpProductionSync;
use App\Services\FactoryWorkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Production of the ERP: copied right, and what it says about the machines. All data here is made up. */
class FactoryWorkTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;
    protected $erp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.erp' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('erp');
        $this->erp = DB::connection('erp');
        $make = function (string $table, array $columns) {
            Schema::connection('erp')->create($table, function ($t) use ($columns) {
                $t->integer('id');
                foreach ($columns as $c) {
                    $t->string($c)->nullable();
                }
            });
        };
        $make('prod_mast', ['PROD_CODE', 'PROD_NAME']);
        $make('pack_process_eqpt', ['ENTITY_CODE', 'JOB_NO', 'JOB_DATE', 'process_id', 'eqpt_id', 'IS_COMPLETE']);
        $make('prod_process_tran', ['ENTITY_CODE', 'VRNO', 'JOB_ID', 'JOB_DATE', 'ITEM_CODE', 'PROCESS_ID', 'START_DATE', 'END_DATE', 'INPUTQTY', 'OUTPUTQTY', 'UM', 'REASON_FOR_DELAY']);
        $make('process_mast', ['EQPT_MASTER_ID', 'ACTIVE']);
        $make('process_eqpt_mapping', ['process_manage_id', 'eqpt_id', 'eqpt_duration', 'status']);

        $one = Entity::create(['code' => 'AA', 'name' => 'Alpha', 'short_name' => 'A']);
        Asset::query()->update(['entity_id' => $one->id]);
        [$a, $b, $c] = Asset::where('status', 'active')->limit(3)->get();
        foreach ([[$a, 1], [$b, 2], [$c, 3]] as [$m, $id]) {
            $m->update(['erp_id' => $id]);
        }
        // Mixing on one machine, drying on two
        foreach ([[10, 'Mixing', [$a]], [20, 'Drying', [$b, $c]]] as [$id, $name, $machines]) {
            Process::create(['erp_id' => $id, 'name' => $name, 'department_id' => $a->department_id, 'is_active' => true])->machines()->sync(collect($machines)->pluck('id'));
        }
        $this->erp->table('prod_mast')->insert([['id' => 1, 'PROD_CODE' => '100', 'PROD_NAME' => 'Syrup &amp;  Co']]);
        $this->erp->table('process_mast')->insert([['id' => 10, 'EQPT_MASTER_ID' => '1', 'ACTIVE' => 1], ['id' => 20, 'EQPT_MASTER_ID' => '3,2', 'ACTIVE' => 1]]);
        foreach ([1, 2, 3, 4] as $n) {
            $this->erp->table('process_eqpt_mapping')->insert([['id' => $n * 2, 'process_manage_id' => $n, 'eqpt_id' => 2, 'eqpt_duration' => $n === 4 ? 999 : 480, 'status' => 1], ['id' => $n * 2 + 1, 'process_manage_id' => $n, 'eqpt_id' => 3, 'eqpt_duration' => 0, 'status' => 1]]);
        }
        $day = today()->subDays(5)->toDateString();
        $this->erp->table('pack_process_eqpt')->insert([
            ['id' => 1, 'ENTITY_CODE' => 'AA', 'JOB_NO' => 'J1', 'JOB_DATE' => $day, 'process_id' => 10, 'eqpt_id' => '1,', 'IS_COMPLETE' => 1],
            ['id' => 2, 'ENTITY_CODE' => 'AA', 'JOB_NO' => 'J1', 'JOB_DATE' => $day, 'process_id' => 20, 'eqpt_id' => '2,3', 'IS_COMPLETE' => 0],
            ['id' => 3, 'ENTITY_CODE' => 'AA', 'JOB_NO' => 'J0', 'JOB_DATE' => today()->subDays(200)->toDateString(), 'process_id' => 20, 'eqpt_id' => '2,3', 'IS_COMPLETE' => 0],
        ]);
        $this->entry(1, 10, 100, 98, ['REASON_FOR_DELAY' => 'software']);
        $this->entry(2, 20, 100, 60, ['REASON_FOR_DELAY' => 'Steam was not there']);
    }

    protected function entry(int $id, int $process, $in, $out, array $more = []): void
    {
        $at = today()->subDays(5)->setTime(10, 0);
        $this->erp->table('prod_process_tran')->insert($more + ['id' => $id, 'ENTITY_CODE' => 'AA', 'VRNO' => "V$id", 'JOB_ID' => 7, 'JOB_DATE' => $at->toDateString(), 'ITEM_CODE' => 'L100', 'PROCESS_ID' => $process, 'START_DATE' => $at->toDateTimeString(), 'END_DATE' => $at->copy()->addSeconds(5)->toDateTimeString(), 'INPUTQTY' => $in, 'OUTPUTQTY' => $out, 'UM' => 'KGS', 'REASON_FOR_DELAY' => null]);
    }

    protected function as(string $name)
    {
        $this->app->forgetScopedInstances();
        return $this->actingAs(User::where('email', $name . '@plant.com')->firstOrFail());
    }

    protected function work(): FactoryWorkService
    {
        return app(FactoryWorkService::class);
    }

    public function test_entries_are_copied_and_can_be_copied_again(): void
    {
        $sync = app(ErpProductionSync::class);
        $this->assertSame([2, 2], $sync->run()['Process entries']);
        $this->assertStringContainsString('100% of the process entries', $sync->warnings[0]);

        [$mix, $dry] = Batch::orderBy('erp_id')->get();
        $first = Asset::where('erp_id', 1)->value('id');
        $this->assertSame(['Syrup & Co', $first, 'kg', 98.0, null], [$mix->product->name, $mix->asset_id, $mix->unit, $mix->output, $mix->delay_reason]);
        // Two machines were possible: the app does not say which one it was
        $this->assertNull($dry->asset_id);
        $this->assertCount(2, $dry->machines);
        $this->assertSame('Steam was not there', $dry->delay_reason);
        // Planned time comes over as an offer, the standard time stays empty
        $this->assertEquals([8, null], [Process::where('erp_id', 20)->value('erp_hours'), Process::where('erp_id', 20)->value('standard_hours')]);

        $this->erp->table('prod_process_tran')->where('id', 1)->update(['OUTPUTQTY' => '97']);
        $this->erp->table('pack_process_eqpt')->where('id', 2)->update(['IS_COMPLETE' => 1]);
        $this->assertSame([0, 2], app(ErpProductionSync::class)->run()['Process entries']);
        $this->assertSame(97.0, $mix->fresh()->output);
        $this->assertTrue(JobStep::where('erp_id', 2)->first()->is_done);

        $this->as('admin')->post('/processes/erp-times')->assertSessionHasNoErrors();
        $this->assertEquals(8, Process::where('erp_id', 20)->value('standard_hours'));
    }

    public function test_machine_without_replacement_and_who_can_take_over(): void
    {
        app(ErpProductionSync::class)->run();
        [$a, $b, $c] = Asset::whereIn('erp_id', [1, 2, 3])->orderBy('erp_id')->get();
        $this->as('manager');
        $this->assertSame([$a->id], $this->work()->onlyOnes()->pluck('asset.id')->all());

        $w = $this->work()->machine($b);
        $this->assertSame([1, 0, [$c->id]], [$w['waiting'], $w['only']->count(), $w['rows'][0]['free']->pluck('id')->all()]); // the job of 200 days ago was forgotten, it does not wait
        // The other one breaks down too: nobody is free
        MaintenanceRequest::create(['request_no' => 'T-1', 'asset_id' => $c->id, 'department_id' => $c->department_id, 'request_type' => 'breakdown', 'priority' => 'high', 'request_date' => now(), 'problem_description' => 'x', 'machine_stopped' => true, 'status' => 'submitted', 'requested_by' => auth()->id()]);
        $this->assertCount(1, $this->work()->machine($b)['nofree']);
        $r = MaintenanceRequest::create(['request_no' => 'T-2', 'asset_id' => $a->id, 'department_id' => $a->department_id, 'request_type' => 'breakdown', 'priority' => 'high', 'request_date' => now(), 'problem_description' => 'x', 'machine_stopped' => true, 'status' => 'submitted', 'requested_by' => auth()->id()]);
        $this->as('manager')->get("/requests/{$r->id}")->assertOk()->assertSee('No other machine can do');
        $this->as('manager')->get("/assets/{$b->id}")->assertOk()->assertSee('1 jobs are waiting');

        $a->update(['criticality' => 'medium']);
        $this->as('admin')->post('/factory-work/important', ['machines' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame('high', $a->fresh()->criticality);
        $this->assertSame($b->criticality, $b->fresh()->criticality); // has a replacement
        $this->as('employee')->post('/factory-work/important', ['machines' => [$a->id]])->assertForbidden();
    }

    public function test_losses_leave_typing_mistakes_out(): void
    {
        foreach (range(10, 29) as $i) {
            $this->entry($i, 10, 100, 98);
        }
        $this->entry(40, 10, 100, 80);      // 18 more lost than usual
        $this->entry(41, 10, 100, 9800);    // a typing mistake
        app(ErpProductionSync::class)->run();
        $l = $this->work()->losses();
        $this->assertEqualsWithDelta(18, $l['rows'][0]['extra'], .01);
        $this->assertSame([1, 1, 'V41'], [$l['rows'][0]['bad'], $l['odd'], $l['entries'][0]['entry']->entry_no]);

        foreach (['manager', 'depthead', 'employee'] as $who) {
            $this->as($who)->get('/factory-work')->assertOk();
        }
        $this->as('manager')->get('/factory-work?export=csv')->assertOk();
    }

    public function test_page_without_erp_data(): void
    {
        $this->as('manager')->get('/factory-work')->assertOk()->assertSee('No production from the ERP yet');
    }

    public function test_sql_files_fill_the_tables_with_the_same_names(): void
    {
        $this->assertSame([], array_filter(ErpImportService::TABLES, fn ($t) => !Schema::hasTable($t))); // made by migrate
        $this->assertFalse(ErpImportService::sameDatabase()); // the test ERP is another database: never written
        $this->artisan('erp:import', ['folder' => __DIR__])->assertFailed();

        $folder = sys_get_temp_dir() . '/erp_' . uniqid();
        mkdir($folder . '/sub', 0777, true);
        file_put_contents("$folder/sub/prod_mast (1).sql", '');
        file_put_contents("$folder/prod_mast_log.sql", '');
        file_put_contents("$folder/users.sql", '');
        $this->assertSame(['prod_mast'], array_keys(app(ErpImportService::class)->files($folder)));
        \Illuminate\Support\Facades\File::deleteDirectory($folder);
    }
}
