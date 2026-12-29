<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Services\Demo\ShowcaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dashboard pages, search box and the demo data that can be loaded and removed. */
class ShowcaseTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function as(string $name)
    {
        $this->app->forgetScopedInstances();
        return $this->actingAs(User::where('email', $name . '@plant.com')->firstOrFail());
    }

    public function test_dashboard_pages_open_for_every_period(): void
    {
        $department = Department::where('code', 'PROD')->value('id');
        foreach (['overview', 'efficiency', 'maintenance', 'nonsense'] as $view) {
            foreach (['period=30d', 'period=3m', 'period=12m', 'from=2026-01-01&to=2026-01-05', "period=6m&department_id={$department}"] as $query) {
                $this->as('manager')->get("/analytics?view={$view}&{$query}")->assertOk()->assertDontSee(['@if', '@else', '@endif', '@can', '@foreach'], false);
            }
            $this->as('depthead')->get("/analytics?view={$view}")->assertOk()->assertViewHas('departmentId', $department);
        }
        $this->as('manager')->get('/analytics?from=2026-05-01&to=2026-04-01')->assertSessionHasErrors('to');
    }

    public function test_numbers_are_compared_with_the_period_before(): void
    {
        CapacityLog::query()->delete();
        $asset = Asset::where('asset_code', 'GRD-01')->first(); // 200 kg in 8 h
        foreach ([[2, 200], [40, 100]] as [$ago, $output]) {
            CapacityLog::create(['asset_id' => $asset->id, 'log_date' => today()->subDays($ago)->toDateString(), 'hours_run' => 8, 'output_quantity' => $output, 'rated_capacity' => 200, 'capacity_hours' => 8, 'unit' => 'kg']);
        }
        $page = $this->as('manager')->get('/analytics?period=30d')->assertOk()->assertSee('went up 50 points to 100%');
        $this->assertEquals([100, 0, 50, 4], [$page->viewData('now')['efficiency'], $page->viewData('now')['lost'], $page->viewData('old')['efficiency'], $page->viewData('old')['lost']]);
    }

    public function test_search_opens_a_number_or_lists_machines(): void
    {
        $r = MaintenanceRequest::first();
        $asset = Asset::where('asset_code', 'GRD-01')->first();
        $this->as('manager')->get('/search?q=' . $r->request_no)->assertRedirect(route('requests.show', $r));
        $this->as('manager')->get('/search?q=GRD-01')->assertRedirect(route('assets.show', $asset));
        $this->as('manager')->get('/search?q=grind')->assertRedirect(route('assets.index', ['q' => 'grind']));
        $this->as('manager')->get('/assets?q=grind')->assertOk()->assertSee('Grinding Machine');
    }

    public function test_demo_data_never_touches_real_work_and_can_be_removed(): void
    {
        // Real work present: nothing is added and nothing is removed
        $this->artisan('demo:showcase')->assertFailed();
        $this->artisan('demo:clear', ['--force' => true])->assertFailed();
        $this->as('admin')->delete('/admin/erp/demo')->assertNotFound();
        $this->assertGreaterThan(0, MaintenanceRequest::count());

        Setting::updateOrCreate(['key' => 'pm.demo_data'], ['value' => '1']);
        $this->as('manager')->delete('/admin/erp/demo')->assertForbidden();
        $this->as('admin')->delete('/admin/erp/demo')->assertRedirect();
        $this->assertSame([0, 0, false], [MaintenanceRequest::count(), CapacityLog::count(), ShowcaseService::active()]);

        // A second company without machines gets samples, which go away again
        \App\Models\Entity::create(['code' => 'AA', 'name' => 'Alpha Foods', 'short_name' => 'Alpha']);
        Asset::query()->update(['entity_id' => \App\Models\Entity::value('id')]);
        \App\Models\Entity::create(['code' => 'BB', 'name' => 'Beta Foods', 'short_name' => 'Beta']);
        $own = \App\Models\Process::create(['erp_id' => 77, 'name' => 'Mixing', 'is_active' => true]);
        $machines = Asset::orderBy('id')->get(['id', 'asset_code', 'name', 'rated_capacity', 'department_id'])->toArray();
        $this->as('admin')->post('/admin/erp/demo')->assertSessionHasNoErrors()->assertRedirect('/');
        $this->assertGreaterThan(300, CapacityLog::count());
        $this->assertGreaterThan(0, Asset::where('is_demo', true)->count());
        $this->assertNotNull($own->fresh()->standard_hours);
        $this->assertEqualsCanonicalizing(['submitted', 'assessment_pending', 'approval_pending', 'sent_back', 'approved', 'work_order_created', 'in_progress', 'verification_pending', 'closed', 'rejected', 'cancelled'], MaintenanceRequest::distinct()->pluck('status')->all());
        foreach (\App\Models\Entity::pluck('id') as $entity) {
            $this->assertCount(6, \App\Models\Purchase::where('entity_id', $entity)->distinct()->pluck('status'));
        }
        $this->assertSame(0, CapacityLog::where('stopped_at', '>', now())->count());
        $this->assertGreaterThan(50, MaintenanceRequest::where('status', 'closed')->count());
        foreach (['overview', 'efficiency', 'maintenance'] as $view) {
            $this->as('admin')->get('/analytics?view=' . $view)->assertOk()->assertSee('Demo data.');
        }
        foreach (['/production', '/requests', '/work-orders', '/pm/calendar', '/spares', '/reports/efficiency-comparison', '/', '/tools', '/tools/missing', '/purchases?show=all', '/meetings', '/registers', '/registers/ac', '/registers/cctv/month', '/machine-needs', '/reports/missing-tools', '/planning', '/registers/report', '/production/runs', '/permits', '/daily-logs'] as $page) {
            $this->as('admin')->get($page)->assertOk();
        }

        $this->artisan('demo:clear', ['--force' => true])->assertSuccessful();
        $this->as('admin')->get('/')->assertOk()->assertDontSee('Demo data.');
        $this->assertSame(0, CapacityLog::count() + MaintenanceRequest::count());
        $this->assertNull($own->fresh()->standard_hours);
        $this->assertSame($machines, Asset::orderBy('id')->get(['id', 'asset_code', 'name', 'rated_capacity', 'department_id'])->toArray());
    }
}
