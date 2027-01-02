<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\Department;
use App\Models\ExportFormat;
use App\Models\ExportSetup;
use App\Models\MaterialOrder;
use App\Models\Process;
use App\Models\Tool;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\Export\ExportService;
use App\Services\Export\SheetFormat;
use App\Services\Import\SheetReader;
use App\Support\Lists;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Dates, Excel and PDF on every list, own Excel sheets as format, labour, and the department page. */
class ExportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected const PAGES = ['requests', 'work-orders', 'assets', 'spares', 'stock/ledger', 'tools', 'tools/missing', 'vendors', 'material-orders', 'amc', 'purchases', 'meetings', 'calibrations', 'compliances', 'permits', 'pm/plans', 'pm/schedules', 'pm/logs', 'pm/calendar',
        'daily-logs', 'production/runs', 'production/sheet', 'processes', 'factory-work', 'machine-needs', 'by-department', 'what-to-buy', 'planning', 'analysis', 'analytics', 'registers/report', 'registers/ac/month', 'reports/labour-used', 'reports/machine-efficiency', 'reports/build?dataset=runs',
        'notifications', 'admin/users', 'admin/audit', 'admin/departments', 'admin/categories', 'admin/plants', 'admin/teams', 'admin/log-types', 'admin/roles', 'pm/checklists'];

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

    /** @return array rows of an Excel answer */
    protected function rows($response): array
    {
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $response->getContent());
        $rows = SheetReader::rows($file, 'xlsx');
        unlink($file);
        return $rows;
    }

    /** A sheet as a company would have it: top, names in row 5, old data that must not stay. */
    protected function sheet(array $names, string $top = 'ALPHA FOODS'): UploadedFile
    {
        $bytes = SheetFormat::plain()->fill(4, [['columns' => array_map(fn ($n) => [$n, $n], $names), 'rows' => [array_combine($names, array_map(fn ($n) => 'OLD ' . $n, $names))]]], ['words' => ['{company}' => $top, '{title}' => 'Old title', '{info}' => 'Old info']]);
        return UploadedFile::fake()->createWithContent('Store report.xlsx', $bytes);
    }

    public function test_every_page_has_dates_excel_and_pdf(): void
    {
        \App\Models\Batch::create(['erp_id' => 1, 'process_id' => Process::create(['name' => 'Mixing', 'is_active' => true])->id, 'machines' => [], 'started_at' => '2026-06-01 10:00:00', 'input' => 5, 'output' => 5, 'unit' => 'kg']);
        foreach (self::PAGES as $page) {
            $url = '/' . $page . (str_contains($page, '?') ? '&' : '?');
            $this->as('admin')->get($url . 'from=2026-01-01&to=2026-12-31')->assertOk()->assertSee('page-tools', false)->assertSee('Choose format');
            $xlsx = $this->as('admin')->get($url . 'export=xlsx&from=2026-01-01&to=2026-12-31');
            $this->assertSame(200, $xlsx->status(), $page);
            $xlsx->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertGreaterThan(3, count($this->rows($xlsx)), $page);
            $this->assertSame('%PDF', substr($this->as('admin')->get($url . 'export=pdf')->assertOk()->getContent(), 0, 4), $page);
        }
    }

    public function test_dates_narrow_a_list(): void
    {
        $order = WorkOrder::first();
        WorkOrder::query()->update(['created_at' => '2026-03-10 23:30:00']);
        $order->forceFill(['created_at' => '2026-05-02 08:00:00'])->save();
        $this->as('admin')->get('/work-orders?from=2026-05-01&to=2026-05-31')->assertOk()->assertViewHas('workOrders', fn ($l) => $l->total() === 1);
        $this->as('admin')->get('/work-orders?from=2026-03-10&to=2026-03-10')->assertViewHas('workOrders', fn ($l) => $l->total() === WorkOrder::count() - 1);
        $this->as('admin')->get('/work-orders?from=abc')->assertSessionHasErrors('from');
        $rows = $this->rows($this->as('admin')->get('/work-orders?export=xlsx&from=2026-05-01&to=2026-05-31'));
        $this->assertSame($order->wo_no, end($rows)[0]);
    }

    public function test_own_sheet_gives_columns_and_look(): void
    {
        $this->as('admin')->post('/admin/exports', ['sheet' => $this->sheet(['Sr. No.', 'Equipment Name', 'Equipment Code', 'Dept', 'Signature'])])->assertSessionHasNoErrors();
        $f = ExportFormat::sole();
        $this->assertSame([4, ['A' => 'Sr. No.', 'B' => 'Equipment Name', 'C' => 'Equipment Code', 'D' => 'Dept', 'E' => 'Signature']], [$f->header_row, $f->headings]);
        foreach (\App\Support\MiniZip::read(Storage::disk('local')->path($f->file)) as $part) {
            $this->assertStringNotContainsString('OLD ', $part); // none of the old data is kept
        }
        // The old title is replaced by a word that changes
        $this->as('admin')->put("/admin/exports/{$f->id}", ['name' => 'Store', 'texts' => ['A1' => 'ALPHA FOODS', 'A2' => '{title} {from}', 'A3' => '']])->assertSessionHasNoErrors();
        $this->as('admin')->put('/admin/exports/all', ['format_id' => $f->id, 'sign' => 'Prepared by | Manager'])->assertSessionHasNoErrors();

        $a = Asset::orderBy('asset_code')->first();
        $rows = $this->rows($this->as('admin')->get('/assets?export=xlsx&from=2026-01-01&to=2026-01-31'));
        $this->assertSame(['ALPHA FOODS', 'Machine list 01 Jan 2026'], [$rows[1][0], $rows[2][0]]);
        $this->assertSame(['Sr. No.', 'Equipment Name', 'Equipment Code', 'Dept', 'Signature'], $rows[4]);
        $this->assertSame(['1', $a->name, $a->asset_code, (string) $a->department?->name], array_slice($rows[5], 0, 4));
        $this->assertSame('Prepared by', end($rows)[0]);
        // A list it does not fit to keeps its own columns; the simple table can still be asked for
        $this->assertSame('Date', $this->rows($this->as('admin')->get('/admin/audit?export=xlsx'))[4][0]);
        $this->assertSame('Code', $this->rows($this->as('admin')->get('/assets?export=xlsx&format=0'))[4][0]);
        $this->as('admin')->get('/assets?export=pdf')->assertOk();

        $this->as('admin')->delete("/admin/exports/{$f->id}");
        Storage::disk('local')->assertMissing($f->file);
        $this->assertNull(ExportSetup::where('list', '*')->value('format_id'));
    }

    public function test_choosing_while_downloading(): void
    {
        $post = fn ($who, $data) => $this->as($who)->post('/exports/choose', $data + ['back' => '/assets?status=active&export=xlsx', 'list' => 'assets', 'type' => 'xlsx', 'was' => 'code,name']);
        $to = $post('employee', ['sheet' => $this->sheet(['Machine', 'Status']), 'cols' => ['code', 'name'], 'remember' => 1])->assertRedirect()->headers->get('location');
        $f = ExportFormat::sole();
        $this->assertFalse($f->is_shared); // only for the person, and nothing is set for others
        $this->assertSame(0, ExportSetup::count());
        $this->assertStringContainsString("format={$f->id}", $to);
        $this->assertStringContainsString('status=active', $to);
        $this->assertSame(['Machine', 'Status'], $this->rows($this->as('employee')->get($to))[4]);
        $this->assertSame('Code', $this->rows($this->as('manager')->get($to))[4][0]); // not visible to others

        $to = $post('admin', ['format' => 0, 'cols' => ['name'], 'remember' => 1])->headers->get('location');
        $this->assertSame(['Machine'], $this->rows($this->as('admin')->get($to))[4]);
        $this->assertSame(['Machine'], $this->rows($this->as('employee')->get('/assets?export=xlsx'))[4]);

        $post('employee', ['back' => 'https://evil.test/x'])->assertSessionHasErrors('back');
        $post('employee', ['back' => '//evil.test/x'])->assertSessionHasErrors('back');
        $this->as('employee')->post('/exports/choose', ['back' => '/assets', 'list' => 'assets', 'type' => 'xlsx', 'sheet' => UploadedFile::fake()->createWithContent('a.xlsx', 'not excel')])->assertSessionHasErrors('sheet');
        $this->as('employee')->get('/admin/exports')->assertForbidden();
    }

    public function test_columns_of_one_list_can_be_set(): void
    {
        $this->as('admin')->get('/admin/exports')->assertOk()->assertSee('Machine list');
        foreach (array_keys(Lists::all()) as $key) {
            $this->as('admin')->get("/admin/exports/lists/{$key}")->assertOk();
        }
        $this->as('admin')->put('/admin/exports/lists/assets', ['numbered' => 1, 'orientation' => 'landscape', 'c' => [['key' => 'name', 'label' => 'Name of machine'], ['key' => '', 'label' => 'Gone'], ['key' => 'empty', 'label' => 'Checked'], ['key' => 'code', 'label' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(['Sr. No.', 'Name of machine', 'Checked', 'Code'], $this->rows($this->as('admin')->get('/assets?export=xlsx'))[4]);
        $this->as('admin')->put('/admin/exports/lists/assets', ['c' => [['key' => '', 'label' => 'x']]])->assertSessionHasErrors('c');
        $this->as('admin')->put('/admin/exports/lists/assets', ['reset' => 1]);
        $this->assertSame(0, ExportSetup::count());
    }

    public function test_words_of_a_sheet_are_understood(): void
    {
        $e = app(ExportService::class);
        $c = Lists::get('work-orders')['columns'];
        $this->assertSame(['#', 'machine', 'technician', 'hours', null], array_map(fn ($n) => $e->match($n, $c), ['S.No', 'Name of Machine', 'Attended By', 'Labour hours', 'Something else']));
    }

    public function test_labour_on_runs_and_repairs(): void
    {
        $asset = Asset::where('asset_code', 'GRD-01')->first();
        $process = Process::create(['department_id' => $asset->department_id, 'name' => 'Hand work', 'standard_labour' => 5, 'is_active' => true]);
        $this->as('operator')->post('/production/start', ['asset_id' => $asset->id, 'process_id' => $process->id, 'labour_count' => 4, 'started_at' => now()->subHours(3)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $run = CapacityLog::where('is_running', true)->where('asset_id', $asset->id)->latest('id')->first();
        $this->assertSame(4, (int) $run->labour_count);
        $this->as('operator')->post("/production/{$run->id}/stop", ['output_quantity' => 60, 'hours_run' => 2, 'labour_count' => 6, 'stop_reason' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame(6, (int) $run->fresh()->labour_count);
        $rows = collect($this->rows($this->as('admin')->get('/reports/labour-used?export=xlsx')));
        $line = $rows->first(fn ($r) => ($r[1] ?? '') === 'Hand work');
        $this->assertSame(['6', '12', '60', '5'], [$line[4], $line[7], $line[8], $line[10]]); // 6 people x 2 h, 60 kg: 5 kg in an hour of one person

        $wo = WorkOrder::whereNotIn('status', ['closed', 'cancelled'])->first();
        $this->as('admin')->post("/work-orders/{$wo->id}/labour", ['name' => 'Helpers', 'people' => 3, 'work_date' => today()->toDateString(), 'hours' => 2, 'rate' => 100])->assertSessionHasNoErrors();
        $this->assertSame([600.0, 'Helpers'], [$wo->fresh()->load('labour')->labour->where('name', 'Helpers')->sum(fn ($l) => $l->hours * $l->people * $l->rate), $wo->labour()->where('people', 3)->first()->who]);
        $this->as('admin')->post("/work-orders/{$wo->id}/labour", ['work_date' => today()->toDateString(), 'hours' => 2])->assertSessionHasErrors('user_id');
        $this->as('admin')->get("/work-orders/{$wo->id}")->assertOk()->assertSee('Helpers');
    }

    public function test_department_page_and_material_orders(): void
    {
        $asset = Asset::where('asset_code', 'GRD-01')->first();
        Tool::create(['name' => 'Spanner', 'kind' => 'hand', 'department_id' => $asset->department_id, 'needed_qty' => 5, 'owned_qty' => 2]);
        $this->as('admin')->get('/by-department')->assertOk()->assertViewHas('rows', fn ($r) => $r->firstWhere('id', $asset->department_id)['short'] === 3 && $r->firstWhere('id', $asset->department_id)['machines'] > 0);
        $this->as('admin')->get("/by-department/{$asset->department_id}")->assertOk()->assertSee('GRD-01')->assertSee('Spanner');
        $head = User::where('email', 'depthead@plant.com')->first();
        $other = Department::where('id', '!=', $head->department_id)->value('id');
        $this->as('depthead')->get("/by-department/{$other}")->assertForbidden();
        $this->as('depthead')->get('/by-department')->assertOk()->assertViewHas('rows', fn ($r) => $r->where('id', '!=', $head->department_id)->isEmpty());

        $v = Vendor::create(['code' => 'X1', 'erp_code' => 'X1', 'name' => 'Real Party', 'is_active' => true]);
        $o = MaterialOrder::create(['erp_id' => 1, 'vendor_id' => $v->id, 'order_no' => 'PO-1', 'order_date' => '2026-05-05', 'amount' => 500]);
        $o->lines()->create(['erp_id' => 1, 'item_code' => 'RM1', 'quantity' => 5, 'rate' => 100, 'amount' => 500]);
        $this->as('admin')->get('/material-orders?from=2026-05-05&to=2026-05-05')->assertOk()->assertSee('Real Party');
        $this->as('admin')->get('/material-orders?from=2026-05-06')->assertDontSee('PO-1');
        $this->as('admin')->get("/material-orders/{$o->id}")->assertOk()->assertSee('RM1');
        $this->as('admin')->get("/vendors/{$v->id}")->assertOk()->assertSee('PO-1');
        $this->as('technician')->get('/vendors?kind=material')->assertStatus($this->as('technician')->get('/vendors')->status());
    }

    public function test_logo_of_a_company(): void
    {
        $e = \App\Models\Entity::create(['code' => 'LG', 'name' => 'Logo Foods', 'is_active' => true]);
        $png = UploadedFile::fake()->image('l.png', 120, 40);
        $this->as('employee')->post("/admin/erp/companies/{$e->id}/logo", ['logo' => $png])->assertForbidden();
        $this->as('admin')->post("/admin/erp/companies/{$e->id}/logo", ['logo' => UploadedFile::fake()->createWithContent('x.png', '<svg/>')])->assertSessionHasErrors('logo');
        $this->as('admin')->post("/admin/erp/companies/{$e->id}/logo", ['logo' => $png])->assertSessionHasNoErrors();
        $this->as('admin')->get('/admin/erp')->assertOk()->assertSee("/logo/{$e->id}");
        $x = $this->as('admin')->get('/assets?export=xlsx');
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'x'), $x->getContent());
        $this->assertArrayHasKey('xl/media/logo.png', \App\Support\MiniZip::read($file));
        unlink($file);
        $this->assertSame('Code', $this->rows($x)[5][0]); // one row lower, below the logo
        $this->as('admin')->get('/assets?export=pdf')->assertOk();
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('login-logo');
        $this->get("/logo/{$e->id}")->assertOk()->assertHeader('content-type', 'image/png');
        $this->as('admin')->delete("/admin/erp/companies/{$e->id}/logo")->assertSessionHasNoErrors();
        $this->get("/logo/{$e->id}")->assertNotFound();
    }
}
