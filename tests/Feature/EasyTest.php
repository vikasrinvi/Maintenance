<?php

namespace Tests\Feature;

use App\Http\Middleware\TranslatePage;
use App\Models\AmcContract;
use App\Models\Entity;
use App\Models\MaintenanceRequest;
use App\Models\Meeting;
use App\Models\Purchase;
use App\Models\Register;
use App\Models\RegisterEntry;
use App\Models\Spare;
use App\Models\Tool;
use App\Models\ToolMove;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tool store, purchase with quotations, daily registers, meeting notes, home page, language. */
class EasyTest extends TestCase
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

    public function test_tools_are_given_returned_lost_and_counted(): void
    {
        $this->as('store')->post('/tools/common')->assertRedirect('/tools/count');
        $this->assertSame(count(Tool::COMMON), Tool::count());
        $this->as('store')->post('/tools/common'); // twice does not double the list
        $this->assertSame(count(Tool::COMMON), Tool::count());

        $plier = Tool::where('name', 'Combination plier')->first(); // needs 4
        $this->as('store')->post('/tools/count', ['found' => [$plier->id => 4]])->assertRedirect('/tools/missing');
        $this->as('store')->post("/tools/{$plier->id}/give", ['quantity' => 5, 'person' => 'Ramesh'])->assertSessionHasErrors('quantity');
        $this->as('store')->post("/tools/{$plier->id}/give", ['quantity' => 3, 'person' => ''])->assertSessionHasErrors('person');
        $this->as('store')->post("/tools/{$plier->id}/give", ['quantity' => 3, 'person' => 'Ramesh'])->assertSessionHasNoErrors();
        $this->assertSame([4, 3, 1], [$plier->fresh()->owned_qty, $plier->fresh()->out_qty, $plier->fresh()->in_store]);
        $give = ToolMove::where('type', 'give')->sole();

        $this->travel(2)->days();
        $this->as('store')->get('/')->assertSee('Tools not returned in time');
        $this->as('store')->get('/tools/missing')->assertSee('Ramesh')->assertSee('2 days late');
        $this->as('store')->post("/tools/moves/{$give->id}/back", ['good' => 1, 'gone' => 1])->assertSessionHasErrors('reason');
        $this->as('store')->post("/tools/moves/{$give->id}/back", ['good' => 3, 'gone' => 1, 'reason' => 'lost'])->assertSessionHasErrors('good');
        $this->as('store')->post("/tools/moves/{$give->id}/back", ['good' => 1, 'gone' => 1, 'reason' => 'broken'])->assertSessionHasNoErrors();
        $this->assertSame([3, 1, 2], [$plier->fresh()->owned_qty, $plier->fresh()->out_qty, $plier->fresh()->in_store]);

        // Counting finds one less
        $this->as('store')->post('/tools/count', ['found' => [$plier->id => 1]]);
        $this->assertSame([2, 1, 1], [$plier->fresh()->owned_qty, $plier->fresh()->out_qty, $plier->fresh()->in_store]);

        $missing = $this->as('store')->get('/tools/missing')->assertOk()->assertSee('Never bought');
        $row = $missing->viewData('short')->firstWhere('id', $plier->id);
        $this->assertSame([2, true], [$row->short, in_array($row->why, ['Broken', 'Not found when counting'])]);
        $this->as('technician')->post("/tools/{$plier->id}/give", ['quantity' => 1, 'person' => 'x'])->assertForbidden();
        $this->as('employee')->get('/tools')->assertForbidden();
    }

    public function test_purchase_goes_from_missing_tool_to_stock(): void
    {
        $tool = Tool::create(['name' => 'Screwdriver set', 'needed_qty' => 4]);
        $spare = Spare::first();
        $stock = (float) $spare->current_stock;
        $this->as('store')->get('/purchases/create?from=missing-tools')->assertOk()->assertSee('Screwdriver set');
        $this->as('store')->post('/purchases', ['kind' => 'tool', 'title' => 'Tools', 'items' => [['name' => '', 'quantity' => '']]])->assertSessionHasErrors('items');
        $this->as('store')->post('/purchases', ['kind' => 'tool', 'title' => 'Tools', 'items' => [['name' => 'Screwdriver set', 'quantity' => 4, 'tool_id' => $tool->id], ['name' => $spare->name, 'quantity' => 2.5, 'spare_id' => $spare->id], ['name' => 'Free text', 'quantity' => 1]]])->assertSessionHasNoErrors();
        $p = Purchase::sole();
        $this->assertSame(['asked', 3], [$p->status, $p->items()->count()]);

        $quote = fn (array $d) => $this->as('store')->post("/purchases/{$p->id}/quotes", $d);
        $quote(['amount' => 900])->assertSessionHasErrors('vendor_id');
        $quote(['new_vendor' => 'Gupta Tools', 'new_vendor_phone' => '12345', 'amount' => 900, 'delivery_days' => 3, 'attachments' => [UploadedFile::fake()->image('quote.jpg')]])->assertSessionHasNoErrors();
        $quote(['vendor_id' => Vendor::where('code', 'VND-001')->value('id'), 'amount' => 700, 'delivery_days' => 9])->assertSessionHasNoErrors();
        $this->assertSame('12345', Vendor::where('name', 'Gupta Tools')->value('phone'));
        $dear = $p->quotes()->where('amount', 900)->first();
        $file = $dear->attachments()->sole();
        $this->as('approver')->get("/attachments/{$file->id}/view")->assertOk();
        $this->as('employee')->get("/attachments/{$file->id}/view")->assertForbidden();

        $this->as('store')->post("/purchases/{$p->id}/approve", ['quote_id' => $dear->id])->assertForbidden();
        $this->as('approver')->get('/')->assertSee('Quotations to choose from');
        $this->as('approver')->post("/purchases/{$p->id}/approve", [])->assertSessionHasErrors('quote_id');
        $this->as('approver')->post("/purchases/{$p->id}/approve", ['quote_id' => $dear->id])->assertSessionHasErrors('decision_note'); // not the lowest price
        $this->as('approver')->post("/purchases/{$p->id}/approve", ['quote_id' => $dear->id, 'decision_note' => 'Comes faster'])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'Gupta Tools', 900.0], [$p->fresh()->status, $p->fresh()->vendor->name, (float) $p->fresh()->amount]);
        $quote(['new_vendor' => 'Late', 'amount' => 5])->assertSessionHasErrors('status');

        $this->as('store')->post("/purchases/{$p->id}/order", [])->assertSessionHasNoErrors();
        $this->as('store')->get("/purchases/{$p->id}/print")->assertOk()->assertSee('Gupta Tools');
        [$a, $b, $c] = $p->items()->orderBy('id')->pluck('id')->all();
        $this->as('store')->post("/purchases/{$p->id}/receive", ['received' => [$a => 5]])->assertSessionHasErrors("received.{$a}");
        $this->as('store')->post("/purchases/{$p->id}/receive", ['received' => [$a => 3, $b => 2.5]])->assertSessionHasNoErrors();
        $this->assertSame(['ordered', 3, $stock + 2.5], [$p->fresh()->status, $tool->fresh()->owned_qty, (float) $spare->fresh()->current_stock]);
        $this->as('store')->post("/purchases/{$p->id}/receive", ['received' => [$a => 1, $c => 1]])->assertSessionHasNoErrors();
        $this->assertSame(['received', 4], [$p->fresh()->status, $tool->fresh()->owned_qty]);
        $this->as('admin')->get("/purchases/{$p->id}")->assertOk();
        $this->as('admin')->get('/vendors/' . $p->fresh()->vendor_id)->assertOk()->assertSee($p->purchase_no);
    }

    public function test_nobody_approves_their_own_purchase_or_above_the_limit(): void
    {
        $this->as('approver')->post('/purchases', ['kind' => 'machine', 'title' => 'New mixer', 'items' => [['name' => 'Mixer', 'quantity' => 1]]]);
        $own = Purchase::latest('id')->first();
        $this->as('approver')->post("/purchases/{$own->id}/approve", ['amount' => 100])->assertSessionHasErrors('approve');
        \App\Models\Role::where('slug', 'budget-approver')->update(['approval_limit' => 1000]);
        $this->as('store')->post('/purchases', ['kind' => 'other', 'title' => 'Paint', 'items' => [['name' => 'Paint', 'quantity' => 1]]]);
        $p = Purchase::latest('id')->first();
        $this->as('approver')->post("/purchases/{$p->id}/approve", ['amount' => 5000])->assertSessionHasErrors('approve');
        $this->as('approver')->post("/purchases/{$p->id}/reject", ['reject_note' => 'Not now'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $p->fresh()->status);
    }

    public function test_daily_register(): void
    {
        $r = Register::where('code', 'cctv')->first();
        $this->as('operator')->post('/registers/cctv/points', ['name' => 'Camera 1', 'place' => 'Main gate'])->assertSessionHasNoErrors();
        $this->as('operator')->post('/registers/cctv/points', ['name' => 'Camera 2']);
        [$one, $two] = $r->points()->orderBy('id')->pluck('id')->all();
        $this->as('operator')->get('/')->assertSee('Not filled today: CCTV cameras');
        $this->as('operator')->post('/registers/cctv/entries', ['date' => today()->toDateString(), 'e' => [$one => ['note' => '']]])->assertSessionHasErrors('e');
        $save = fn (array $e, string $date) => $this->as('operator')->post('/registers/cctv/entries', ['date' => $date, 'e' => $e]);
        $save([$one => ['ok' => '1', 'r' => ['days' => '30', 'evil' => 'x']], $two => ['note' => 'No picture']], today()->toDateString())->assertSessionHasNoErrors();
        $save([$one => ['ok' => '1', 'had' => '1', 'r' => ['days' => '29']], $two => ['had' => '0']], today()->toDateString()); // corrected, not doubled
        $save([$one => ['ok' => '1']], today()->addDay()->toDateString())->assertSessionHasErrors('date');
        $this->assertSame(2, RegisterEntry::count());
        $this->assertSame(['days' => '29'], RegisterEntry::where('point_id', $one)->sole()->readings);
        $this->as('operator')->get('/')->assertDontSee('Not filled today: CCTV cameras');
        $this->as('operator')->get('/registers/cctv')->assertOk()->assertSee('Send a repair request')->assertSee('No picture');
        $this->as('operator')->get('/requests/create?subject_type=it&subject=Camera+2&problem=No+picture')->assertOk()->assertSee('Camera 2')->assertSee('No picture');
        // Tick taken away on a line that was filled: cleared. "Off today" counts as filled in
        $save([$one => ['had' => '1']], today()->toDateString())->assertSessionHasNoErrors();
        $this->assertSame(1, RegisterEntry::count());
        $save([$one => ['off' => '1', 'ok' => '1']], today()->toDateString());
        $this->assertSame('off', RegisterEntry::where('point_id', $one)->sole()->status);
        $this->as('operator')->get('/registers/report')->assertOk()->assertSee('Camera 2')->assertSee('No picture');
        $this->assertStringContainsString('No picture', $this->as('operator')->get('/registers/report?export=csv')->streamedContent());
        $this->as('operator')->get('/registers/report?export=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->as('operator')->put('/registers/cctv/lines', ['p' => [$one => ['name' => 'Gate camera', 'place' => 'Gate']]])->assertSessionHasNoErrors();
        $this->as('operator')->get('/registers/cctv')->assertSee('Gate camera');
        $this->as('operator')->get('/registers/cctv/month')->assertOk();
        $this->as('manager')->get('/reports/daily-register')->assertOk()->assertSee('No picture');

        $this->as('operator')->post('/registers', ['name' => 'Water pumps', 'point_name' => 'Pump', 'fields' => ['Pressure', '', '']])->assertSessionHasNoErrors();
        $this->as('operator')->get('/registers/water-pumps')->assertOk();
        $this->as('employee')->get('/registers/cctv')->assertForbidden();
    }

    public function test_meeting_notes_with_action_points(): void
    {
        $amc = AmcContract::first();
        $this->as('manager')->post('/meetings', ['kind' => 'amc', 'title' => 'Renew AMC', 'held_at' => now()->format('Y-m-d\TH:i'), 'people' => "Mahesh\nBhavna", 'decision' => 'Renew', 'amc_id' => $amc->id, 'vendor_id' => $amc->vendor_id,
            'actions' => [['task' => 'Call the supplier', 'person' => 'Mahesh', 'due_date' => today()->toDateString()], ['task' => '']]])->assertSessionHasNoErrors();
        $m = Meeting::sole();
        $this->assertSame(1, $m->actions()->count());
        $this->as('manager')->get('/')->assertSee('Meeting points to finish');
        $this->as('manager')->get("/amc/{$amc->id}")->assertOk()->assertSee('Renew AMC');
        $this->as('manager')->get("/meetings/{$m->id}/print")->assertOk()->assertSee('MINUTES OF MEETING');
        $this->as('manager')->post('/meetings/actions/' . $m->actions()->value('id') . '/done')->assertRedirect();
        // Changing the notes keeps what is done
        $this->as('manager')->put("/meetings/{$m->id}", ['kind' => 'amc', 'title' => 'Renew AMC', 'held_at' => now()->format('Y-m-d\TH:i'), 'people' => 'Mahesh', 'actions' => [['task' => 'New point']]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['Call the supplier', 'New point'], $m->actions()->pluck('task')->all());
        $this->as('employee')->get('/meetings')->assertForbidden();

        // A contract can be written together with a new supplier
        $this->as('manager')->post('/amc', ['new_vendor' => 'Cool Air Service', 'new_vendor_phone' => '999', 'name' => 'AC service', 'start_date' => today()->toDateString(), 'end_date' => today()->addYear()->toDateString(), 'status' => 'active', 'service_frequency' => 'quarterly'])->assertSessionHasNoErrors();
        $this->assertSame('Cool Air Service', AmcContract::latest('id')->first()->vendor->name);
    }

    public function test_companies_stay_apart_in_the_new_parts(): void
    {
        $one = Entity::create(['code' => 'AA', 'name' => 'Alpha Foods', 'short_name' => 'Alpha']);
        $two = Entity::create(['code' => 'BB', 'name' => 'Beta Foods', 'short_name' => 'Beta']);
        $tool = Tool::create(['name' => 'Beta hammer', 'entity_id' => $two->id, 'needed_qty' => 2]);
        $point = Register::where('code', 'ac')->first()->points()->create(['name' => 'Beta AC', 'entity_id' => $two->id]);
        $p = Purchase::create(['purchase_no' => 'PR-X', 'title' => 'Beta purchase', 'entity_id' => $two->id]);
        $quote = $p->quotes()->create(['vendor_id' => Vendor::first()->id, 'amount' => 5]);

        $this->as('manager')->get('/')->assertSee('Alpha + Beta')->assertSee('Both companies');
        $this->as('manager')->post('/entity', ['entity_id' => $two->id]);
        $this->app->forgetScopedInstances();
        $this->get('/')->assertSee('Beta Foods has no machines');
        $this->app->forgetScopedInstances();
        $this->post('/tools', ['name' => 'Saw', 'kind' => 'hand', 'needed_qty' => 1, 'have' => 1])->assertSessionHasNoErrors(); // the picked company is used
        $this->assertSame($two->id, Tool::where('name', 'Saw')->value('entity_id'));

        User::where('email', 'manager@plant.com')->first()->entities()->sync([$one->id]);
        $this->flushSession();
        $this->as('manager')->get('/tools')->assertOk()->assertDontSee('Beta hammer');
        $this->as('manager')->get('/tools/missing')->assertDontSee('Beta hammer');
        $this->as('manager')->get("/tools/{$tool->id}")->assertNotFound();
        $this->as('manager')->get("/purchases/{$p->id}")->assertNotFound();
        $this->as('manager')->delete("/purchases/quotes/{$quote->id}")->assertNotFound();
        $this->as('manager')->get('/registers/ac')->assertOk()->assertDontSee('Beta AC');
        $this->as('manager')->delete("/registers/points/{$point->id}")->assertNotFound();
        $this->as('manager')->post('/tools', ['name' => 'X', 'kind' => 'hand', 'needed_qty' => 1, 'entity_id' => $two->id])->assertSessionHasErrors('entity_id');
        $this->as('manager')->get('/')->assertSee('Alpha Foods')->assertDontSee('Change company');
    }

    public function test_hindi_and_login_with_employee_code(): void
    {
        $this->post('/language', ['language' => 'xx'])->assertSessionHasErrors('language');
        $this->as('employee')->post('/language', ['language' => 'hi'])->assertRedirect();
        $this->as('employee')->get('/')->assertOk()->assertSee('समस्या बताएँ')->assertDontSee('Report a problem')->assertSee('lang="hi"', false);
        $r = MaintenanceRequest::where('requested_by', User::where('email', 'employee@plant.com')->value('id'))->first();
        $this->as('employee')->get("/requests/{$r->id}")->assertOk()->assertSee($r->problem_description); // what people wrote stays
        $this->as('manager')->get('/')->assertSee('Report a problem');

        // Scripts, typed text and marked tags are left alone; numbers come back in order
        $html = TranslatePage::translate('<script>var a = ">Save<";</script><textarea>Save</textarea><p data-no-translate>Save</p><b> Save </b><i>12 days late</i><input placeholder="Search">');
        $this->assertSame('<script>var a = ">Save<";</script><textarea>Save</textarea><p data-no-translate>Save</p><b> सेव करें </b><i>12 दिन देर</i><input placeholder="खोजें">', $html);

        $this->assertSame('<b>देर हो गई, 24 दिसंबर 2026 को आना था</b><i>28 दिसंबर 2026 01:04 PM</i><u>Ramesh, 5 May</u>', TranslatePage::translate('<b>Late, was due on 24 Dec 2026</b><i>28 Dec 2026 01:04 PM</i><u>Ramesh, 5 May</u>'));

        $this->post('/logout');
        $this->post('/login', ['email' => 'EMP-003', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs(User::where('email', 'inspector@plant.com')->first());
        $this->post('/logout');
        $this->post('/login', ['email' => 'EMP-999', 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_machine_needs_name_the_reason(): void
    {
        $this->as('manager')->get('/machine-needs')->assertOk()->assertSee('machines need something');
        $rows = $this->as('manager')->get('/machine-needs')->viewData('rows');
        $this->assertGreaterThan(0, $rows->total());
        $this->assertTrue(collect($rows->items())->every(fn ($r) => $r['needs'] !== []));
    }

    public function test_shifts_are_gone(): void
    {
        foreach (['/production', '/production/runs', '/registers/ac', '/requests/create', '/daily-logs', '/daily-logs/create', '/go/daily', '/go/settings', '/menu', '/reports/running-time', '/assets/1'] as $page) {
            $this->as('admin')->get($page)->assertOk()->assertDontSee('shift');
        }
    }

    public function test_future_planning(): void
    {
        $asset = \App\Models\Asset::where('asset_code', 'GRD-01')->first();
        \App\Models\PmPlan::query()->update(['is_active' => false]);
        $plan = app(\App\Services\PreventiveMaintenanceService::class)->createPlan(['asset_id' => $asset->id, 'name' => 'Oil change', 'trigger_type' => 'calendar', 'frequency' => 'custom', 'interval_days' => 10, 'last_done_date' => today()->subDays(5)->toDateString(), 'estimated_cost' => 500, 'is_active' => true]);
        $manager = User::where('email', 'manager@plant.com')->first();
        $planning = app(\App\Services\PlanningService::class);
        $mine = $planning->items(30, $manager)->where('kind', 'service');
        $this->assertSame([5, 15, 25], $mine->map(fn ($i) => (int) today()->diffInDays($i['date']))->values()->all());
        $this->assertSame($planning->items(27, $manager)->count(), collect($planning->weeks($planning->items(27, $manager), 27))->sum(fn ($w) => $w['service'] + $w['other']));

        // Three breakdowns 20 days apart, the last 15 days ago: the next one is likely in 5 days
        MaintenanceRequest::where('asset_id', $asset->id)->delete();
        foreach ([55, 35, 15] as $ago) {
            MaintenanceRequest::create(['request_no' => 'T-' . $ago, 'asset_id' => $asset->id, 'department_id' => $asset->department_id, 'request_type' => 'breakdown', 'status' => 'closed', 'priority' => 'high', 'problem_description' => 'x', 'request_date' => today()->subDays($ago), 'requested_by' => $manager->id]);
        }
        $risk = $planning->risks(30)->firstWhere('asset.id', $asset->id);
        $this->assertSame([20, 5], [$risk['gap'], (int) today()->diffInDays($risk['next'])]);
        $this->as('manager')->get('/')->assertOk()->assertSee('Future planning')->assertSee('How are we doing?');
        $this->as('technician')->get('/')->assertOk()->assertDontSee('Future planning');
        $this->as('technician')->get('/planning')->assertForbidden();
    }
}
