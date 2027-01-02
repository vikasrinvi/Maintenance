<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AmcContract;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Meeting;
use App\Models\Purchase;
use App\Models\Register;
use App\Models\Setting;
use App\Models\Spare;
use App\Models\Tool;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Models\WorkOrderHold;
use App\Services\AnalysisService;
use App\Services\StockAdviceService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Files with names everywhere, meetings linked to machines, tools by department, what to buy, analysis report. */
class DepartmentAndFilesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function as(string $name)
    {
        $this->app->forgetScopedInstances();
        return $this->actingAs(User::where('email', $name . '@plant.com')->firstOrFail());
    }

    protected function machine(): Asset
    {
        return Asset::whereNotNull('department_id')->where('status', 'active')->firstOrFail();
    }

    protected function ask(array $more = []): MaintenanceRequest
    {
        $this->as('employee')->post('/requests', $more + ['subject_type' => 'machine', 'asset_id' => $this->machine()->id, 'request_type' => 'breakdown', 'priority' => 'high', 'problem_description' => 'Makes a loud noise'])->assertSessionHasNoErrors();
        return MaintenanceRequest::latest('id')->first();
    }

    protected function job(): WorkOrder
    {
        $r = $this->ask();
        $this->as('approver')->post("/requests/{$r->id}/emergency", ['emergency_reason' => 'Production has stopped'])->assertSessionHasNoErrors();
        return $r->fresh()->workOrder;
    }

    public function test_every_file_gets_its_own_name_and_kind(): void
    {
        $r = $this->ask(['attachments' => [UploadedFile::fake()->image('IMG_001.jpg'), UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf'), UploadedFile::fake()->image('c.png')],
            'file_names' => ['attachments' => ['Broken belt', '', 'Name plate']], 'file_types' => ['attachments' => ['photo', 'bill', 'nonsense']], 'doc_type' => 'photo']);
        $files = $r->attachments()->reorder('id')->get();
        $this->assertSame([['Broken belt', 'photo'], ['scan', 'bill'], ['Name plate', 'photo']], $files->map(fn ($f) => [$f->title, $f->category])->all());
        $this->as('employee')->get("/requests/{$r->id}")->assertOk()->assertSee('Broken belt');

        // Rename: the person who added it, not somebody else
        $this->as('technician')->put("/attachments/{$files[0]->id}", ['title' => 'x'])->assertForbidden();
        $this->as('employee')->put("/attachments/{$files[0]->id}", ['title' => 'Belt, front side', 'category' => 'report'])->assertSessionHasNoErrors();
        $this->assertSame(['Belt, front side', 'report'], [$files[0]->fresh()->title, $files[0]->fresh()->category]);

        // Two upload fields in one form keep their names apart
        $order = $this->job();
        $this->as('supervisor')->post("/work-orders/{$order->id}/start");
        $this->as('supervisor')->post("/work-orders/{$order->id}/complete", ['actual_problem_found' => 'Belt', 'work_performed' => 'Changed',
            'before_photos' => [UploadedFile::fake()->image('1.jpg')], 'after_photos' => [UploadedFile::fake()->image('2.jpg'), UploadedFile::fake()->image('3.jpg')], 'attachments' => [UploadedFile::fake()->create('b.pdf', 9, 'application/pdf')],
            'file_names' => ['before_photos' => ['Old belt'], 'after_photos' => ['New belt', 'Cover closed'], 'attachments' => ['Shop bill']], 'file_types' => ['attachments' => ['bill']]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([['Old belt', 'before_photo'], ['New belt', 'after_photo'], ['Cover closed', 'after_photo'], ['Shop bill', 'bill']], $order->attachments()->get()->map(fn ($f) => [$f->title, $f->category])->all());
    }

    public function test_files_can_be_added_to_every_kind_of_record(): void
    {
        $this->job();
        $this->as('manager')->post('/meetings', ['kind' => 'other', 'title' => 'Talk', 'held_at' => now()->toDateTimeString(), 'people' => 'A'])->assertSessionHasNoErrors();
        $this->as('store')->post('/purchases', ['kind' => 'other', 'title' => 'Fan', 'items' => [['name' => 'Fan', 'quantity' => 1]]])->assertSessionHasNoErrors();
        Tool::create(['name' => 'Plier', 'needed_qty' => 1]);
        $done = 0;
        foreach (Attachment::OWNERS as $key => [$class]) {
            $model = $class::latest('id')->first();
            if (!$model) {
                continue;
            }
            $post = ['attachments' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')], 'file_names' => ['attachments' => ["One $key", "Two $key"]], 'stage' => today()->toDateString()];
            $this->as('admin')->post("/papers/$key/{$model->id}", $post)->assertSessionHasNoErrors()->assertRedirect();
            $this->assertEqualsCanonicalizing(["One $key", "Two $key"], $model->attachments()->latest('id')->limit(2)->pluck('title')->all());
            $this->as('admin')->get('/attachments/' . $model->attachments()->latest('id')->value('id') . '/view')->assertOk();
            $done++;
        }
        $this->assertGreaterThanOrEqual(13, $done);
        $this->as('admin')->post('/papers/machine/' . $this->machine()->id, [])->assertSessionHasErrors('attachments');
        $this->as('admin')->post('/papers/user/1', $post)->assertNotFound();
        $this->as('employee')->post('/papers/supplier/' . Vendor::first()->id, $post)->assertForbidden();
        $this->as('admin')->get('/registers/' . Register::latest('id')->value('code'))->assertSee('One register');
        $this->as('admin')->get('/registers/' . Register::latest('id')->value('code') . '?date=' . today()->subDay()->toDateString())->assertDontSee('One register');
    }

    public function test_meeting_is_written_from_a_repair_and_shows_on_the_machine(): void
    {
        $order = $this->job();
        $form = $this->as('manager')->get("/meetings/create?work_order_id={$order->id}")->assertOk();
        $this->assertSame(['repair', $order->request_id, [$order->asset_id]], [$form->viewData('m')->kind, $form->viewData('m')->request_id, $form->viewData('picked')]);
        $this->as('manager')->post('/meetings', ['kind' => 'repair', 'title' => 'Why it breaks', 'held_at' => now()->toDateTimeString(), 'people' => 'Mahesh', 'work_order_id' => $order->id, 'request_id' => $order->request_id, 'machines' => [$order->asset_id, 999999],
            'next_on' => today()->addWeek()->toDateString(), 'actions' => [['task' => 'Order the part', 'person' => 'Sunil', 'due_date' => today()->toDateString()]]])->assertSessionHasNoErrors();
        $m = Meeting::latest('id')->first();
        $this->assertSame([$order->asset_id], $m->assets->modelKeys());
        foreach (["/assets/{$order->asset_id}", "/work-orders/{$order->id}", "/requests/{$order->request_id}", '/meetings', "/meetings?asset_id={$order->asset_id}", '/meetings?q=' . urlencode($order->asset->asset_code)] as $page) {
            $this->as('manager')->get($page)->assertOk()->assertSee('Why it breaks');
        }
        $this->as('manager')->get('/meetings?kind=amc')->assertDontSee('Why it breaks</strong>', false);

        // A contract brings its machines and its supplier along; a supplier meeting only the supplier
        $amc = AmcContract::whereHas('assets')->firstOrFail();
        $form = $this->as('manager')->get("/meetings/create?amc_id={$amc->id}")->assertOk();
        $this->assertSame(['amc', $amc->vendor_id, $amc->assets->modelKeys()], [$form->viewData('m')->kind, $form->viewData('m')->vendor_id, $form->viewData('picked')]);
        $this->assertSame('supplier', $this->as('manager')->get('/meetings/create?vendor_id=' . $amc->vendor_id)->assertOk()->viewData('m')->kind);
    }

    public function test_department_keeps_its_own_tools_purchases_and_meetings(): void
    {
        $head = User::where('email', 'depthead@plant.com')->first();
        $other = Department::where('id', '!=', $head->department_id)->first();
        $common = Tool::create(['name' => 'Ladder', 'needed_qty' => 1]);
        $theirs = Tool::create(['name' => 'Oscilloscope', 'needed_qty' => 1, 'department_id' => $other->id]);

        $this->as('depthead')->post('/tools', ['name' => 'Scraper', 'kind' => 'hand', 'needed_qty' => 3, 'have' => 1, 'department_id' => $other->id])->assertSessionHasNoErrors();
        $own = Tool::where('name', 'Scraper')->first();
        $this->assertSame($head->department_id, $own->department_id); // never for another department
        $this->as('depthead')->get('/tools')->assertSee('Scraper')->assertSee('Ladder')->assertDontSee('Oscilloscope');
        $this->as('depthead')->get("/tools/{$theirs->id}")->assertForbidden();
        $this->as('depthead')->post("/tools/{$common->id}/give", ['quantity' => 1, 'person' => 'x'])->assertForbidden();
        $this->as('depthead')->post("/tools/{$own->id}/give", ['quantity' => 1, 'person' => 'Ramesh'])->assertSessionHasNoErrors();
        $this->as('depthead')->post('/tools/count', ['found' => [$theirs->id => 5, $own->id => 1]])->assertSessionHasNoErrors();
        $this->assertSame([0, 2], [$theirs->fresh()->owned_qty, $own->fresh()->owned_qty]);
        $this->as('store')->get('/tools?department_id=' . $other->id)->assertSee('Oscilloscope')->assertDontSee('Scraper');
        $this->as('store')->get('/tools?department_id=0')->assertSee('Ladder')->assertDontSee('Scraper');
        $row = $this->as('store')->get('/tools/missing')->assertOk()->viewData('groups')->firstWhere('id', $own->department_id);
        $this->assertSame([3, 2, 1], [$row['needed'], $row['have'], $row['short']]);

        // Asks to buy, sees only the own ones, does not buy
        $this->as('store')->post('/purchases', ['kind' => 'other', 'title' => 'Store thing', 'items' => [['name' => 'x', 'quantity' => 1]]]);
        $this->as('depthead')->post('/purchases', ['kind' => 'other', 'title' => 'Trolley', 'items' => [['name' => 'Trolley', 'quantity' => 1]]])->assertSessionHasNoErrors();
        $p = Purchase::where('title', 'Trolley')->first();
        $this->assertSame($head->department_id, $p->department_id);
        $this->as('depthead')->get('/purchases')->assertSee('Trolley')->assertDontSee('Store thing');
        $this->as('depthead')->get('/purchases/' . Purchase::where('title', 'Store thing')->value('id'))->assertForbidden();
        $this->as('depthead')->post("/purchases/{$p->id}/quotes", ['new_vendor' => 'A', 'amount' => 5])->assertForbidden();

        Meeting::create(['meeting_no' => 'M-1', 'title' => 'Secret of others', 'held_at' => now(), 'people' => 'x', 'department_id' => $other->id]);
        $this->as('depthead')->post('/meetings', ['kind' => 'department', 'title' => 'Our plan', 'held_at' => now()->toDateTimeString(), 'people' => 'x'])->assertSessionHasNoErrors();
        $this->as('depthead')->get('/meetings')->assertSee('Our plan')->assertDontSee('Secret of others');
        $this->as('depthead')->get('/meetings/' . Meeting::where('meeting_no', 'M-1')->value('id'))->assertForbidden();
    }

    public function test_small_repair_needs_no_approval_only_when_it_is_allowed(): void
    {
        $r = $this->ask();
        $send = fn ($r, $cost) => $this->as('inspector')->post("/requests/{$r->id}/inspection", ['actual_problem' => 'Loose screw', 'recommendation' => 'direct', 'small_cost' => $cost]);
        $send($r, 100)->assertSessionHasErrors();
        $this->assertSame('submitted', $r->fresh()->status);
        Setting::set('pm.small_repair_limit', '500');
        $send($r, 501)->assertSessionHasErrors('small_cost');
        $send($r, 300)->assertSessionHasNoErrors();
        $this->assertSame(['work_order_created', 300.0], [$r->fresh()->status, (float) $r->fresh()->approved_cost]);
        $this->assertSame('open', $r->fresh()->workOrder->status);
        $this->as('employee')->get("/requests/{$r->id}")->assertOk();
    }

    public function test_waiting_time_of_a_repair_is_counted(): void
    {
        $order = $this->job();
        $this->as('supervisor')->post("/work-orders/{$order->id}/start")->assertSessionHasNoErrors();
        $this->as('supervisor')->post("/work-orders/{$order->id}/hold", ['waiting_for' => 'part', 'spare_id' => Spare::first()->id])->assertSessionHasNoErrors();
        $this->travel(5)->hours();
        $this->as('supervisor')->post("/work-orders/{$order->id}/start")->assertSessionHasNoErrors();
        $hold = WorkOrderHold::latest('id')->first();
        $this->assertSame(['part', 5.0], [$hold->reason, $hold->hours()]);
        $d = app(StockAdviceService::class)->delays()->firstWhere('key', 'part');
        $this->assertSame([5.0, Spare::first()->name], [$d['hours'], $d['parts']->first()]);
    }

    public function test_what_to_buy_comes_from_use_and_waiting_time(): void
    {
        $this->as('admin');
        Setting::set('pm.part_wait_days', '20');
        $s = Spare::create(['code' => 'T-1', 'name' => 'Test bearing', 'uom' => 'Nos', 'reorder_level' => 0, 'unit_cost' => 10]);
        $ledger = app(StockLedgerService::class);
        \App\Models\StockTransaction::query()->update(['transaction_date' => today()->subDays(20)->toDateString()]);
        $ledger->record(['spare_id' => $s->id, 'type' => 'opening', 'quantity' => 100, 'transaction_date' => today()->subDays(89)->toDateString()]);
        foreach ([80, 60, 40, 20, 10, 5] as $ago) { // 90 pieces in 90 days
            $ledger->record(['spare_id' => $s->id, 'type' => 'issue', 'quantity' => 15, 'transaction_date' => today()->subDays($ago)->toDateString()]);
        }
        $row = app(StockAdviceService::class)->parts()->first(fn ($r) => $r['spare']->id === $s->id);
        // 1 a day x 20 days x 1.5 = 30 to keep; 10 are left; buy up to 30 + one month
        $this->assertSame([30, 50, 10, 'now'], [$row['keep'], $row['buy'], $row['left'], $row['level']]);
        $this->as('store')->get('/what-to-buy')->assertOk()->assertSee('Test bearing');
        $this->as('store')->get('/purchases/create?from=advice')->assertOk()->assertSee('Test bearing');
        $this->as('store')->post('/what-to-buy/levels', ['parts' => [$s->id]])->assertSessionHasNoErrors();
        $this->assertSame(30.0, (float) $s->fresh()->reorder_level);
        $this->as('technician')->get('/what-to-buy')->assertForbidden();

        // Ordered ones are not asked for twice
        $this->as('store')->post('/purchases', ['kind' => 'spare', 'title' => 'B', 'items' => [['name' => 'Test bearing', 'quantity' => 50, 'spare_id' => $s->id]]]);
        $row = app(StockAdviceService::class)->parts()->first(fn ($r) => $r['spare']->id === $s->id);
        $this->assertSame(['coming', 0], [$row['level'], $row['buy']]);
    }

    public function test_analysis_report_opens_and_its_statistics_are_right(): void
    {
        $a = app(AnalysisService::class);
        $this->assertSame([3.0, 4.6], [$a->percentile(collect([1, 2, 3, 4, 5]), 50), $a->percentile(collect([1, 2, 3, 4, 5]), 90)]);
        $this->assertNull($a->trend(collect([1, 2, 3])));
        $this->assertTrue($a->trend(collect([1, 2.1, 2.9, 4.2, 5, 5.9, 7.1, 8]))['clear']);
        $this->assertFalse($a->trend(collect([5, 9, 4, 8, 6, 7, 5, 8]))['clear']);
        $n = $a->normalRange(collect([10, 12, 10, 12]));
        $this->assertSame([11.0, 5.7, 16.3], [$n['mean'], $n['low'], $n['high']]);

        foreach (['', '?period=12m', '?from=2020-01-01&to=2020-02-01', '?department_id=' . $this->machine()->department_id] as $q) {
            $this->as('manager')->get('/analysis' . $q)->assertOk()->assertSee('What the figures say');
        }
        $this->as('manager')->get('/analysis?export=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->as('depthead')->get('/analysis')->assertOk();
        $this->as('employee')->get('/analysis')->assertForbidden();
    }
}
