<?php

namespace Tests\Feature;

use App\Mail\AlertMail;
use App\Models\Asset;
use App\Models\Attachment;
use App\Models\CapacityLog;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Spare;
use App\Models\User;
use App\Services\EfficiencyService;
use App\Services\Import\SheetReader;
use App\Services\RequestTrackingService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as MailNotification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Request tracking, files, efficiency, roles, alerts and Excel import. */
class UpgradeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    protected function user(string $name): User
    {
        return User::where('email', $name . '@plant.com')->firstOrFail();
    }

    protected function pdf(string $name = 'bill.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }

    /** New request by the employee on the grinder, taken up to budget approval. */
    protected function requestAtApproval(float $cost = 5000): MaintenanceRequest
    {
        $asset = Asset::where('asset_code', 'GRD-01')->first();
        $this->actingAs($this->user('employee'))->post('/requests', ['asset_id' => $asset->id, 'request_type' => 'breakdown', 'priority' => 'high',
            'problem_description' => 'Grinder making loud noise.', 'machine_stopped' => 1, 'attachments' => [UploadedFile::fake()->image('noise.jpg')], 'doc_type' => 'photo'])->assertSessionHasNoErrors();
        $r = MaintenanceRequest::latest('id')->first();
        $this->travel(2)->hours();
        $this->actingAs($this->user('inspector'))->post("/requests/{$r->id}/inspection", ['inspection_date' => now(), 'actual_problem' => 'Bearing', 'safety_risk' => 'low',
            'production_impact' => 'full', 'recommendation' => 'proceed', 'attachments' => [$this->pdf('inspection.pdf')], 'doc_type' => 'report'])->assertSessionHasNoErrors();
        $this->travel(3)->hours();
        $this->actingAs($this->user('expert'))->post("/requests/{$r->id}/assessment", ['assessment_date' => now(), 'failure_nature' => 'Bearing', 'action_required' => 'replace',
            'estimated_labour_cost' => $cost, 'attachments' => [$this->pdf('quote.pdf')], 'doc_type' => 'quotation'])->assertSessionHasNoErrors();
        $this->travel(1)->hours();
        return $r->fresh();
    }

    public function test_request_is_tracked_and_takes_files_at_every_step(): void
    {
        $r = $this->requestAtApproval();
        $asset = $r->asset;
        $this->actingAs($this->user('approver'))->post("/requests/{$r->id}/approval", ['action' => 'approved', 'remarks' => 'Go ahead', 'attachments' => [$this->pdf('approval.pdf')], 'doc_type' => 'document'])->assertSessionHasNoErrors();
        $wo = $r->fresh()->workOrder;
        $tech = $this->user('technician');
        $this->actingAs($this->user('supervisor'))->post("/work-orders/{$wo->id}/assign", ['assigned_to' => $tech->id, 'planned_start' => today()->toDateString(), 'planned_end' => today()->toDateString(), 'attachments' => [$this->pdf('plan.pdf')]])->assertSessionHasNoErrors();
        $this->travel(1)->hours();
        $this->actingAs($tech)->post("/work-orders/{$wo->id}/start")->assertSessionHasNoErrors();
        $this->travel(4)->hours();
        $this->actingAs($tech)->post("/work-orders/{$wo->id}/complete", ['actual_problem_found' => 'Bearing worn', 'work_performed' => 'Bearing changed', 'downtime_hours' => 4,
            'before_photos' => [UploadedFile::fake()->image('before.jpg')], 'attachments' => [$this->pdf('vendor-bill.pdf')], 'doc_type' => 'bill'])->assertSessionHasNoErrors();

        // Sent back once: the request follows its work order
        $this->actingAs($this->user('supervisor'))->post("/work-orders/{$wo->id}/verify", ['decision' => 'sent_back', 'remarks' => 'Guard is loose'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $r->fresh()->status);
        $this->actingAs($tech)->post("/work-orders/{$wo->id}/complete", ['actual_problem_found' => 'Guard', 'work_performed' => 'Guard tightened', 'downtime_hours' => 4]);
        $this->actingAs($this->user('supervisor'))->post("/work-orders/{$wo->id}/verify", ['decision' => 'approved', 'remarks' => 'All good', 'machine_operation_ok' => 1, 'safety_ok' => 1, 'repair_quality_ok' => 1, 'attachments' => [$this->pdf('test.pdf')], 'doc_type' => 'report'])->assertSessionHasNoErrors();

        // Late bill after closing
        $this->actingAs($this->user('employee'))->post("/requests/{$r->id}/notes", ['note' => 'Bill received', 'attachments' => [$this->pdf('late.pdf')], 'doc_type' => 'bill'])->assertSessionHasNoErrors();

        $r = MaintenanceRequest::find($r->id);
        $this->assertSame('closed', $r->status);
        $this->assertSame('active', $asset->fresh()->status);
        $stages = RequestTrackingService::stages($r);
        $this->assertSame(['done'], collect($stages)->pluck('state')->unique()->values()->all());
        $this->assertSame([120, 180, 60, 60, 240], [$stages['inspection']['minutes'], $stages['assessment']['minutes'], $stages['approval']['minutes'], $stages['assignment']['minutes'], $stages['repair']['minutes']]);
        $this->assertSame('Imran Inspector', $stages['inspection']['by']);
        $this->assertSame(
            ['raised' => 1, 'inspection' => 1, 'assessment' => 1, 'approval' => 1, 'assignment' => 1, 'repair' => 2, 'verification' => 1, 'closed' => 1],
            collect($stages)->map(fn ($s) => $s['files']->count())->all()
        );
        $this->actingAs($this->user('employee'))->get("/requests/{$r->id}")->assertOk()->assertSee('late.pdf')->assertSee('Bill / Invoice');
    }

    public function test_files_open_only_for_people_who_may_see_the_request(): void
    {
        $r = $this->requestAtApproval();
        $file = $r->attachments()->first();
        Storage::disk('local')->assertExists($file->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->actingAs($this->user('operator'))->get("/attachments/{$file->id}/download")->assertForbidden();
        $this->actingAs($this->user('operator'))->get("/attachments/{$file->id}/view")->assertForbidden();
        $this->actingAs($this->user('operator'))->post("/requests/{$r->id}/notes", ['note' => 'hello'])->assertForbidden();
        $this->actingAs($this->user('employee'))->get("/attachments/{$file->id}/view")->assertOk();
        $this->actingAs($this->user('approver'))->get("/attachments/{$file->id}/download")->assertOk();

        $bad = UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;');
        $this->actingAs($this->user('employee'))->post("/requests/{$r->id}/notes", ['attachments' => [$bad]])->assertSessionHasErrors('attachments.0');
    }

    public function test_old_public_files_are_moved_to_private_storage(): void
    {
        Storage::disk('public')->put('pm/old.pdf', 'x');
        $r = MaintenanceRequest::first();
        $file = $r->attachments()->create(['file_name' => 'old.pdf', 'file_path' => 'pm/old.pdf', 'disk' => 'public']);
        $this->artisan('pm:secure-files')->assertSuccessful();
        Storage::disk('local')->assertExists('pm/old.pdf');
        Storage::disk('public')->assertMissing('pm/old.pdf');
        $this->assertSame('local', $file->fresh()->disk);
    }

    public function test_cancelled_work_order_releases_machine_and_request(): void
    {
        $r = $this->requestAtApproval();
        $this->actingAs($this->user('approver'))->post("/requests/{$r->id}/approval", ['action' => 'approved', 'remarks' => 'Go ahead']);
        $first = $r->fresh()->workOrder;
        $this->assertSame('under_maintenance', $r->asset->fresh()->status);

        $this->actingAs($this->user('supervisor'))->post("/work-orders/{$first->id}/cancel", ['reason' => 'Wrong team'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $r->fresh()->status);
        $this->assertSame('breakdown', $r->asset->fresh()->status, 'The machine is still stopped by the open request');
        $this->get("/requests/{$r->id}")->assertSee('Create new work order');

        $this->post("/requests/{$r->id}/work-order")->assertRedirect();
        $this->assertSame('work_order_created', $r->fresh()->status);
        $this->post("/requests/{$r->id}/work-order")->assertStatus(422);

        $second = MaintenanceRequest::find($r->id)->workOrder;
        $this->assertNotSame($first->id, $second->id);
        $this->post("/work-orders/{$second->id}/cancel", ['reason' => 'Not needed']);
        $this->actingAs($this->user('employee'))->post("/requests/{$r->id}/cancel", ['reason' => 'Machine is fine now'])->assertRedirect();
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame('active', $r->asset->fresh()->status);
    }

    public function test_approval_limit_and_own_request_rules(): void
    {
        $r = $this->requestAtApproval(12000);
        Role::where('slug', 'budget-approver')->update(['approval_limit' => 10000]);
        $url = "/requests/{$r->id}/approval";

        $this->actingAs($this->user('approver'))->post($url, ['action' => 'approved', 'approved_cost' => 100, 'remarks' => 'try lower'])->assertSessionHasErrors('action');
        $this->assertSame('approval_pending', $r->fresh()->status);
        $this->actingAs($this->user('approver'))->post($url, ['action' => 'sent_back', 'remarks' => 'Please check cost'])->assertSessionHasNoErrors();

        // Only the requester or the expert may answer
        $this->actingAs($this->user('operator'))->post("/requests/{$r->id}/resubmit", ['remarks' => 'not mine'])->assertForbidden();
        $this->actingAs($this->user('employee'))->post("/requests/{$r->id}/resubmit", ['remarks' => 'Checked'])->assertSessionHasNoErrors();

        $r->update(['requested_by' => $this->user('manager')->id]);
        $this->actingAs($this->user('manager'))->post($url, ['action' => 'approved', 'remarks' => 'my own'])->assertSessionHasErrors('action');
        $r->update(['requested_by' => $this->user('employee')->id]);
        $this->actingAs($this->user('manager'))->post($url, ['action' => 'approved', 'remarks' => 'Fine'])->assertSessionHasNoErrors();
        $this->assertSame('work_order_created', $r->fresh()->status);
    }

    public function test_department_head_is_limited_to_own_department(): void
    {
        $head = $this->user('depthead'); // Production
        $util = Department::where('code', 'UTIL')->value('id');
        $other = MaintenanceRequest::where('department_id', $util)->firstOrFail();
        $own = MaintenanceRequest::where('department_id', $head->department_id)->firstOrFail();
        $boiler = Asset::where('asset_code', 'BLR-01')->first();

        $this->actingAs($head)->get("/requests/{$own->id}")->assertOk();
        $this->get("/requests/{$other->id}")->assertForbidden();
        $this->get('/requests')->assertOk()->assertSee($own->request_no)->assertDontSee($other->request_no);
        $this->get('/production?department_id=' . $util)->assertOk()->assertDontSee('Steam Boiler');
        $this->post('/production', ['asset_id' => $boiler->id, 'log_date' => today()->toDateString(), 'hours_run' => 5, 'output_quantity' => 5])->assertForbidden();
        $this->get('/analytics?department_id=' . $util)->assertOk()->assertDontSee('Utilities')->assertViewHas('departmentId', $head->department_id);

        $head->update(['department_id' => null]);
        $this->actingAs($head->fresh())->get('/analytics')->assertOk()->assertViewHas('now', fn ($k) => $k['hours'] == 0);
        $this->get('/production')->assertOk()->assertViewHas('machines', fn ($l) => $l->total() === 0);
        $this->get('/production/runs')->assertOk()->assertViewHas('logs', fn ($l) => $l->total() === 0);
    }

    public function test_every_role_can_open_its_dashboard_and_menu(): void
    {
        foreach (User::all() as $user) {
            $html = $this->actingAs($user)->get('/')->assertOk()->getContent();
            preg_match_all('/<a href="([^"]+)" class="(?:tile|big-report|urgent|dropdown-item|active|")/', $html, $m);
            $this->assertNotEmpty($m[1]);
            // and everything one step further, on the section pages
            foreach (preg_grep('~/go/~', $m[1]) as $go) {
                preg_match_all('/<a href="([^"]+)" class="tile/', $this->get($go)->assertOk()->getContent(), $more);
                $m[1] = array_merge($m[1], $more[1]);
            }
            foreach (array_unique($m[1]) as $link) {
                $this->assertSame(200, $this->get(html_entity_decode($link))->getStatusCode(), $user->email . ' cannot open ' . $link);
            }
        }
    }

    public function test_only_super_admin_manages_super_admins_and_seeder_keeps_custom_roles(): void
    {
        $it = User::factory()->create(['is_active' => true]);
        $it->roles()->sync([Role::where('slug', 'system-administrator')->value('id')]);
        $super = Role::where('slug', 'super-admin')->value('id');
        $data = ['name' => $it->name, 'email' => $it->email, 'roles' => [$super]];
        $this->actingAs($it)->put("/admin/users/{$it->id}", $data)->assertForbidden();
        $this->actingAs($it)->post('/admin/users/' . $this->user('admin')->id . '/toggle')->assertForbidden();

        $role = Role::where('slug', 'employee')->first();
        $role->permissions()->sync([Permission::where('name', 'pm.requests.view')->value('id')]);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->assertSame(['pm.requests.view'], $role->permissions()->pluck('name')->all());
    }

    public function test_efficiency_uses_rated_capacity_and_running_time(): void
    {
        CapacityLog::query()->delete();
        $grinder = Asset::where('asset_code', 'GRD-01')->first(); // 200 kg / 8 h
        $grinder->update(['rated_capacity' => 200, 'capacity_hours' => 8, 'capacity_unit' => 'kg']);
        $this->actingAs($this->user('operator'));
        $day = today()->subDay()->toDateString();
        $run = ['asset_id' => $grinder->id, 'log_date' => $day, 'output_quantity' => 100];

        $this->post('/production', $run + ['start_time' => '06:00', 'stop_time' => '11:00'])->assertSessionHasNoErrors();
        $log = CapacityLog::first();
        $this->assertEquals(5, $log->hours_run);
        $this->assertEquals(125, $log->expectedOutput());
        $this->assertEquals(80, $log->efficiency());

        // Overlap, too many hours and missing time are refused; a run over midnight is fine
        $this->post('/production', $run + ['start_time' => '10:00', 'stop_time' => '12:00'])->assertSessionHasErrors('start_time');
        $this->post('/production', $run + ['hours_run' => 20])->assertSessionHasErrors('hours_run');
        $this->post('/production', $run)->assertSessionHasErrors('hours_run');
        $this->post('/production', ['output_quantity' => 160] + $run + ['start_time' => '22:00', 'stop_time' => '06:00'])->assertSessionHasNoErrors();
        $this->assertEquals(8, CapacityLog::latest('id')->first()->hours_run);

        // A new rating does not change old runs
        $grinder->update(['rated_capacity' => 400]);
        $this->assertEquals(80, $log->fresh()->efficiency());

        // A machine in another unit still adds up: (4 + 6.4 + 6) standard hours of 21 run
        $packer = Asset::where('asset_code', 'PKG-01')->first();
        $this->post('/production', ['asset_id' => $packer->id, 'log_date' => $day, 'hours_run' => 8, 'output_quantity' => $packer->ratedPerHour() * 6])->assertSessionHasNoErrors();
        $f = ['from' => $day, 'to' => $day];
        $row = app(EfficiencyService::class)->byDepartment($f, 'day')->firstWhere('department', 'Production');
        $this->assertEquals(21, $row['hours']);
        $this->assertEquals(78.1, $row['efficiency']);

        $this->actingAs($this->user('management'))->get("/reports/machine-efficiency?from={$day}&to={$day}&group=day")->assertOk()->assertSee('Below target');
        $this->get("/reports/department-efficiency?from={$day}&to={$day}&export=csv")->assertOk();
    }

    public function test_grouped_reports_show_values(): void
    {
        $this->actingAs($this->user('admin'))->get('/reports/department-downtime?from=' . now()->subMonths(6)->toDateString())->assertOk()->assertSee('Utilities')->assertSee('11.00');
        $rel = app(EfficiencyService::class)->reliability(['from' => now()->subMonths(6)->toDateString(), 'to' => today()->toDateString()]);
        $grinder = $rel->first(fn ($r) => $r['asset']->asset_code === 'GRD-01');
        $this->assertSame(3, $grinder['breakdowns']);
        $this->assertEquals(5, $grinder['mttr']); // 6, 5 and 4 hours
        $this->assertEquals(round($grinder['hours'] / 3, 1), $grinder['mtbf']);
    }

    public function test_late_requests_are_escalated_once_and_emailed(): void
    {
        Mail::fake();
        Setting::set('pm.email_alerts', '1');
        MaintenanceRequest::query()->update(['stage_changed_at' => now()]);
        $r = MaintenanceRequest::where('priority', 'critical')->where('status', 'submitted')->firstOrFail();

        $this->artisan('pm:run-schedulers --only=escalation')->assertSuccessful();
        $this->assertSame(0, Notification::where('type', 'escalation')->count());
        $this->travel(31)->minutes();
        $this->artisan('pm:run-schedulers --only=escalation');
        $this->artisan('pm:run-schedulers --only=escalation');
        $to = Notification::where('type', 'escalation')->pluck('user_id')->sort()->values()->all();
        $this->assertSame(collect(['admin', 'supervisor', 'manager'])->map(fn ($u) => $this->user($u)->id)->sort()->values()->all(), $to);
        $this->assertStringContainsString($r->request_no, Notification::where('type', 'escalation')->first()->title);
        Mail::assertQueued(AlertMail::class, 3);
        $this->assertStringContainsString($r->request_no, (new AlertMail('Late ' . $r->request_no, 'x', 'http://x'))->render());
    }

    public function test_login_limit_and_password_reset(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'admin@plant.com', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'admin@plant.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        MailNotification::fake();
        $user = $this->user('employee');
        $this->post('/forgot-password', ['email' => 'nobody@plant.com'])->assertSessionHas('status');
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        $token = null;
        MailNotification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) { $token = $n->token; return true; });
        $this->get("/reset-password/{$token}?email={$user->email}")->assertOk();
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'new-secret-1'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_excel_import_saves_all_or_nothing(): void
    {
        $this->actingAs($this->user('admin'));
        $csv = fn (string $text) => UploadedFile::fake()->createWithContent('data.csv', $text);

        $this->post('/admin/import', ['type' => 'machines', 'file' => $csv("Machine Code,Machine Name,Department,Rated Capacity,Rated Hours\nNEW-01,New Mill,Production,300,8\nNEW-02,Bad Mill,No Such Dept,1,8\n")])
            ->assertSessionHas('import', fn ($r) => array_keys($r['errors']) === [3]);
        $this->assertNull(Asset::where('asset_code', 'NEW-01')->first());

        $this->post('/admin/import', ['type' => 'machines', 'file' => $csv("Machine Code,Machine Name,Department,Rated Capacity,Rated Hours\nNEW-01,New Mill,Production,300,8\nGRD-01,Grinder One,,,\n")])
            ->assertSessionHas('import', fn ($r) => $r['created'] === 1 && $r['updated'] === 1);
        $this->assertEquals(37.5, Asset::where('asset_code', 'NEW-01')->first()->ratedPerHour());
        $this->assertNotNull(Asset::where('asset_code', 'GRD-01')->first()->rated_capacity, 'Empty cells keep the old value');

        $this->post('/admin/import', ['type' => 'spares', 'file' => $csv("Spare Code,Spare Name,Unit,Unit Cost,Opening Stock\nSP-900,Test Belt,Nos,50,7\n")]);
        $this->assertEquals(7, Spare::where('code', 'SP-900')->first()->current_stock);

        $date = today()->subDay()->format('d-m-Y');
        $this->post('/admin/import', ['type' => 'runs', 'file' => $csv("Machine Code,Date,Start Time,Stop Time,Output\nNEW-01,{$date},6:00,2:00 PM,240\n")])->assertSessionHas('import', fn ($r) => $r['errors'] === []);
        $this->assertEquals(80, CapacityLog::latest('id')->first()->efficiency());

        $this->actingAs($this->user('manager'))->get('/admin/import')->assertForbidden();
    }

    public function test_reads_a_real_excel_file(): void
    {
        $file = base_path('tests/Fixtures/machines.xlsx');
        $rows = SheetReader::rows($file, 'xlsx');
        $this->assertSame(['Machine Code', 'Machine Name', 'Rated Capacity', 'Rated Hours'], $rows[1]);
        $this->assertSame(['XL-01', 'Excel Mill & Co', '200.5', '8'], $rows[2]);
        $this->assertSame(['XL-02', '', '150', '8'], $rows[4], 'Row numbers and empty cells are kept');
    }
}
