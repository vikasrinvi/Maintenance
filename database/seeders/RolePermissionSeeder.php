<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Creates every permission and the standard roles with their permission sets.
 * Safe to re-run on a live system: a role that already exists keeps the permissions the
 * administrator gave it, and only receives permissions that are new in this version.
 *
 * Add a new permission here, run `php artisan db:seed --class=RolePermissionSeeder`
 * and it becomes available in Settings > Roles.
 */
class RolePermissionSeeder extends Seeder
{
    /** What the head of any department can do in his own department, besides requests and machine times. */
    public const DEPARTMENT_WORK = ['pm.tools.view', 'pm.tools.manage', 'pm.meetings.view', 'pm.meetings.manage', 'pm.logs.view', 'pm.logs.manage', 'pm.purchase.ask', 'pm.stock.advice'];

    /** module => [permission => label] */
    public static function permissions(): array
    {
        return [
            'dashboard' => [
                'pm.dashboard.view'      => 'View dashboard',
                'pm.dashboard.analytics' => 'View analytics on the dashboard (cost, efficiency, downtime)',
            ],
            'assets' => [
                'pm.assets.view'     => 'View assets',
                'pm.assets.create'   => 'Create assets',
                'pm.assets.edit'     => 'Edit assets',
                'pm.assets.delete'   => 'Delete assets',
                'pm.assets.readings' => 'Record running hours / capacity logs',
            ],
            'requests' => [
                'pm.requests.view'      => 'View own maintenance requests',
                'pm.requests.view_department' => 'View requests of own department',
                'pm.requests.view_all'  => 'View requests of all departments',
                'pm.requests.create'    => 'Raise maintenance requests',
                'pm.requests.manage'    => 'Edit / cancel any request',
                'pm.requests.inspect'   => 'Record inspection',
                'pm.requests.assess'    => 'Record technical assessment',
                'pm.requests.approve'   => 'Approve / reject / send back (budget)',
                'pm.requests.escalation' => 'Receive escalation when a request is not attended in time',
                'pm.requests.emergency' => 'Authorise emergency maintenance',
            ],
            'production' => [
                'pm.production.view'   => 'View machine running log & efficiency',
                'pm.process.manage'    => 'Manage department processes and standard times',
                'pm.production.manage' => 'Record / correct machine running log',
            ],
            'workorders' => [
                'pm.workorders.view'    => 'View work orders',
                'pm.workorders.create'  => 'Create manual work orders',
                'pm.workorders.assign'  => 'Assign work orders',
                'pm.workorders.execute' => 'Execute work orders (technician)',
                'pm.workorders.verify'  => 'Verify and close work orders',
                'pm.workorders.cancel'  => 'Cancel work orders',
            ],
            'preventive' => [
                'pm.pm.view'    => 'View PM plans & schedules',
                'pm.pm.manage'  => 'Manage PM plans & checklists',
                'pm.pm.execute' => 'Complete PM checklists',
            ],
            'safety' => [
                'pm.safety.view'    => 'View permits & LOTO',
                'pm.safety.manage'  => 'Create permits & LOTO records',
                'pm.safety.approve' => 'Approve / close permits',
            ],
            'stock' => [
                'pm.stock.view'    => 'View spares & stock',
                'pm.stock.manage'  => 'Manage spare master & BOM',
                'pm.stock.receive' => 'Receive stock',
                'pm.stock.issue'   => 'Issue / return stock',
                'pm.stock.adjust'  => 'Stock adjustments',
                'pm.stock.advice'    => 'See what to buy and what to keep in stock',
                'pm.purchase.view'   => 'See purchases and quotations',
                'pm.purchase.ask'    => 'Ask to buy something (people of a department see only their own)',
                'pm.purchase.manage' => 'Ask to buy, add quotations, order and receive',
                'pm.purchase.approve' => 'Approve purchases',
                'pm.tools.view'      => 'See the tool store',
                'pm.tools.manage'    => 'Give, take back and count tools',
                'pm.meetings.view'   => 'See meeting notes (MOM)',
                'pm.meetings.manage' => 'Write meeting notes (MOM)',
            ],
            'logs' => [
                'pm.logs.view'       => 'View daily plant logs',
                'pm.logs.manage'     => 'Create / edit daily plant logs',
            ],
            'amc' => [
                'pm.amc.view'       => 'View AMC contracts',
                'pm.amc.manage'     => 'Manage AMC contracts & vendor services',
                'pm.vendors.manage' => 'Manage vendors',
            ],
            'compliance' => [
                'pm.compliance.view'   => 'View compliance & calibration',
                'pm.compliance.manage' => 'Manage compliance & calibration',
            ],
            'reports' => [
                'pm.reports.view'  => 'View & export reports',
                'pm.reports.build' => 'Build and save own reports',
            ],
            'admin' => [
                'pm.users.manage'    => 'Manage users',
                'pm.roles.manage'    => 'Manage roles & permissions',
                'pm.settings.manage' => 'Manage masters & settings',
                'pm.import.manage'   => 'Import machines, spares and running logs from Excel',
                'pm.audit.view'      => 'View audit trail',
            ],
        ];
    }

    /** role slug => [name, description, permissions] ('*' = everything) */
    public static function roles(): array
    {
        $view = ['pm.dashboard.view', 'pm.stock.advice', 'pm.dashboard.analytics', 'pm.requests.view_all', 'pm.production.view', 'pm.assets.view', 'pm.requests.view', 'pm.workorders.view', 'pm.pm.view',
                 'pm.safety.view', 'pm.stock.view', 'pm.purchase.view', 'pm.logs.view', 
                 'pm.amc.view', 'pm.compliance.view', 'pm.tools.view', 'pm.meetings.view'];

        return [
            'super-admin' => ['Super Admin', 'Full access to everything', ['*']],
            'employee' => ['Employee / Requester', 'Raise and view own requests',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.requests.view', 'pm.requests.create']],
            'department-head' => ['Department Head', 'Requests, running time and efficiency of own department',
                ['pm.dashboard.view', 'pm.dashboard.analytics', 'pm.assets.view', 'pm.requests.view', 'pm.requests.view_department', 'pm.requests.create', 'pm.production.view', 'pm.production.manage', 'pm.process.manage', ...self::DEPARTMENT_WORK]],
            'department-user' => ['Department User', 'Daily work of any department: report problems, machine times, registers, tools, ask to buy',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.requests.view', 'pm.requests.view_department', 'pm.requests.create', 'pm.production.view', 'pm.production.manage', 'pm.tools.view', 'pm.logs.view', 'pm.logs.manage', 'pm.meetings.view', 'pm.purchase.ask']],
            'maintenance-inspector' => ['Maintenance Inspector', 'Inspect maintenance requests',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.requests.view', 'pm.requests.create', 'pm.requests.inspect', 'pm.workorders.view']],
            'technical-expert' => ['Technical Expert', 'Technical assessment of requests',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.requests.view', 'pm.requests.create', 'pm.requests.assess', 'pm.workorders.view', 'pm.stock.view']],
            'maintenance-supervisor' => ['Maintenance Supervisor', 'Assign and manage work orders',
                array_merge($view, ['pm.assets.create', 'pm.assets.edit', 'pm.assets.readings', 'pm.requests.create', 'pm.requests.manage',
                    'pm.workorders.create', 'pm.workorders.assign', 'pm.workorders.execute', 'pm.workorders.verify', 'pm.workorders.cancel',
                    'pm.requests.escalation', 'pm.production.manage', 'pm.process.manage', 'pm.reports.build', 'pm.pm.manage', 'pm.pm.execute', 'pm.safety.manage', 'pm.purchase.manage', 'pm.purchase.ask', 'pm.reports.view', 'pm.tools.manage', 'pm.meetings.manage', 'pm.logs.manage'])],
            'technician' => ['Technician', 'Execute assigned maintenance',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.assets.readings', 'pm.requests.view', 'pm.requests.create', 'pm.workorders.view',
                 'pm.workorders.execute', 'pm.pm.view', 'pm.pm.execute', 'pm.safety.view', 'pm.safety.manage', 'pm.stock.view', 'pm.tools.view', 'pm.logs.view', 'pm.logs.manage']],
            'budget-approver' => ['Budget / Admin Approver', 'Approve or reject expenditure',
                ['pm.dashboard.view', 'pm.dashboard.analytics', 'pm.production.view', 'pm.assets.view', 'pm.requests.view', 'pm.requests.approve', 'pm.requests.emergency', 'pm.workorders.view', 'pm.purchase.view', 'pm.purchase.manage', 'pm.purchase.ask', 'pm.stock.advice', 'pm.purchase.approve', 'pm.meetings.view', 'pm.meetings.manage', 'pm.amc.view', 'pm.tools.view', 'pm.reports.view', 'pm.reports.build']],
            'safety-officer' => ['Safety Officer', 'PTW and LOTO control',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.workorders.view', 'pm.safety.view', 'pm.safety.manage', 'pm.safety.approve']],
            'store-manager' => ['Store Manager', 'Spare stock and material issue',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.workorders.view', 'pm.stock.view', 'pm.stock.manage', 'pm.stock.receive', 'pm.stock.issue',
                 'pm.stock.adjust', 'pm.purchase.view', 'pm.purchase.manage', 'pm.purchase.ask', 'pm.stock.advice', 'pm.vendors.manage', 'pm.reports.view', 'pm.tools.view', 'pm.tools.manage', 'pm.amc.view', 'pm.meetings.view']],
            'plant-operator' => ['Plant Operator', 'Daily plant logs',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.assets.readings', 'pm.requests.view', 'pm.requests.create', 'pm.production.view', 'pm.production.manage', 'pm.logs.view', 'pm.logs.manage', ]],
            'compliance-officer' => ['Compliance Officer', 'Statutory and calibration records',
                ['pm.dashboard.view', 'pm.assets.view', 'pm.compliance.view', 'pm.compliance.manage', 'pm.amc.view', 'pm.reports.view']],
            'maintenance-manager' => ['Maintenance Manager', 'Overall maintenance supervision',
                ['*except-admin*']],
            'management' => ['Management', 'Dashboard and reports',
                array_merge($view, ['pm.reports.view', 'pm.reports.build'])],
            'system-administrator' => ['System Administrator', 'Configuration and access control',
                ['pm.dashboard.view', 'pm.users.manage', 'pm.roles.manage', 'pm.settings.manage', 'pm.audit.view', 'pm.import.manage', 'pm.vendors.manage']],
        ];
    }

    public function run(): void
    {
        $all = [];
        $new = [];
        foreach (self::permissions() as $module => $perms) {
            foreach ($perms as $name => $label) {
                $permission = Permission::updateOrCreate(['name' => $name], ['module' => $module, 'label' => $label]);
                if ($permission->wasRecentlyCreated) {
                    $new[] = $name;
                }
                $all[] = $name;
            }
        }

        $adminPerms = array_keys(self::permissions()['admin']);

        foreach (self::roles() as $slug => [$name, $description, $perms]) {
            $role = Role::firstOrCreate(['slug' => $slug], [
                'name'        => $name,
                'description' => $description,
                'is_system'   => true,
            ]);

            if ($perms === ['*']) {
                $names = $all;
            } elseif ($perms === ['*except-admin*']) {
                $names = array_diff($all, $adminPerms);
            } else {
                $names = $perms;
            }

            if ($role->wasRecentlyCreated) {
                $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id'));
            } else {
                $role->permissions()->syncWithoutDetaching(Permission::whereIn('name', array_intersect($names, $new))->pluck('id'));
            }
        }
    }
}
