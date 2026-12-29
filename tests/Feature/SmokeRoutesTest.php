<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Opens every main screen as the super admin and checks it renders (HTTP 200).
 * Runs against the seeded demo data so real relationships are exercised.
 *
 *   php artisan test --filter=SmokeRoutesTest
 */
class SmokeRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_every_page_renders_for_super_admin(): void
    {
        $admin = User::where('email', 'admin@plant.com')->firstOrFail();

        $pages = [
            '/', '/profile', '/notifications',
            '/assets', '/assets/tree', '/assets/create', '/assets/1', '/assets/1/edit', '/assets/scan/CMP-01',
            '/requests', '/requests/create', '/requests/1', '/requests/2', '/requests/3', '/requests/4', '/requests/5', '/requests/6', '/requests/1/edit',
            '/work-orders', '/work-orders/create', '/work-orders/1', '/work-orders/2', '/work-orders/1/print',
            '/pm/plans', '/pm/plans/create', '/pm/plans/1', '/pm/plans/1/edit', '/pm/schedules', '/pm/logs', '/pm/checklists', '/pm/checklists/create', '/pm/checklists/1/edit',
            '/permits', '/permits/create', '/permits/create?work_order_id=1',
            '/spares', '/spares/create', '/spares/1', '/spares/1/edit', '/stock/ledger', '/stock/issue',
            '/purchase-requests', '/purchases', '/purchases/create', '/purchases/create?from=missing-tools', '/purchases/create?from=low-stock', '/purchases/create?spare_id=1', '/purchases/create?kind=machine&title=x',
            '/tools', '/tools/missing', '/tools/count', '/tools/create', '/meetings', '/meetings/create', '/meetings/create?amc_id=1', '/machine-needs', '/analytics',
            '/registers', '/registers/ac', '/registers/cctv?date=2026-01-02', '/registers/machines/month', '/go/repair', '/go/machines', '/go/daily', '/go/store', '/go/buy', '/go/reports', '/go/settings',
            '/daily-logs', '/daily-logs/create', '/daily-logs/create?log_type_id=1', '/registers/report', '/registers/report?export=csv', '/registers/report?export=pdf', '/registers/ac/lines', '/planning', '/planning?days=90', '/planning?export=csv', '/menu', '/production/runs', '/production/sheet', '/production/sheet?asset_id=2&month=2026-01', '/production/sheet?export=csv',
            '/amc', '/amc/create', '/amc/1', '/amc/1/edit', '/vendors', '/vendors/create', '/vendors/1', '/vendors/1/edit',
            '/compliances', '/compliances/create', '/compliances/1', '/compliances/1/edit',
            '/calibrations', '/calibrations/create', '/calibrations/1', '/calibrations/1/edit',
            '/reports', '/production', '/production/1/edit', '/processes', '/admin/erp', '/reports/build', '/requests/create?subject_type=building', '/requests?subject_type=general', '/pm/calendar', '/pm/calendar?month=2026-02', '/admin/import', '/admin/import/template/machines',
            '/analytics?from=2026-01-01&to=2026-01-20', '/analytics?department_id=1',
            '/reports/machine-efficiency?group=day', '/reports/department-efficiency?group=week', '/reports/reliability?department_id=2',
            '/admin/users', '/admin/users/create', '/admin/users/2/edit', '/admin/roles', '/admin/roles/create', '/admin/roles/2/edit',
            '/admin/plants', '/admin/departments', '/admin/categories', '/admin/categories?type=spare', '/admin/teams',
            '/admin/log-types', '/admin/log-types/create', '/admin/log-types/1/edit', '/admin/settings', '/admin/audit',
        ];

        foreach (array_keys(\App\Http\Controllers\ReportController::REPORTS) as $report) {
            $pages[] = '/reports/' . $report;
        }

        $failures = [];
        foreach ($pages as $page) {
            $response = $this->actingAs($admin)->get($page);
            if (!in_array($response->getStatusCode(), [200, 302])) {
                $failures[] = $page . ' => ' . $response->getStatusCode();
            }
        }

        $this->assertSame([], $failures, 'Pages that failed: ' . implode(', ', $failures));
    }

    public function test_reports_export_csv_and_pdf(): void
    {
        $admin = User::where('email', 'admin@plant.com')->firstOrFail();

        $csv = $this->actingAs($admin)->get('/reports/machine-capacity?export=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('content-type'));

        $pdf = $this->actingAs($admin)->get('/reports/stock?export=pdf');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/assets')->assertRedirect('/login');
    }
}
