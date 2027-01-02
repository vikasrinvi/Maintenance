<?php

namespace App\Support;

use App\Models\Register;
use App\Models\User;

/**
 * The whole menu in one place. Home, the menu row and the section pages all use it, so a thing
 * has the same name and picture everywhere. Item: [title, what it is for, icon, link, permission].
 */
class Menu
{
    public static function sections(): array
    {
        $registers = Register::where('is_active', true)->orderBy('id')->get()->map(fn ($r) => [$r->name, 'Tick it every day', $r->icon, route('registers.show', $r), 'pm.logs.view'])->all();

        return [
            'repair' => ['Repair', 'Tell about a problem and follow it', 'bi-wrench-adjustable', [
                ['Report a problem', 'Something is broken or not working', 'bi-megaphone', route('requests.create'), 'pm.requests.create'],
                ['Follow requests', 'See where every request is now', 'bi-signpost-split', route('requests.index', ['open' => 1]), 'pm.requests.view'],
                ['Repair jobs', 'Work given to the technicians', 'bi-tools', route('work-orders.index', ['open' => 1]), 'pm.workorders.view'],
            ]],
            'machines' => ['Machines', 'Start, stop, service and efficiency', 'bi-gear-wide-connected', [
                ['Start or stop a machine', 'Write when it ran and what it made', 'bi-power', route('production.index'), 'pm.production.view'],
                ['Monthly machine sheet', 'Every run and stop, day by day', 'bi-table', route('production.sheet'), 'pm.production.view'],
                ['What machines need', 'Slow machines, late service, missing parts', 'bi-heart-pulse', route('machine-needs'), 'pm.assets.view'],
                ['Work of the factory', 'From the ERP: which machines nothing can replace', 'bi-diagram-3', route('factory-work'), 'pm.assets.view'],
                ['By department', 'Machines, tools and labour of every department', 'bi-building-gear', route('by-department'), 'pm.assets.view'],
                ['Machine list', 'All machines and their history', 'bi-card-list', route('assets.index'), 'pm.assets.view'],
                ['Service due', 'Service to be done now', 'bi-calendar-check', route('pm.schedules.index'), 'pm.pm.view'],
                ['Service calendar', 'The whole month on one page', 'bi-calendar3', route('pm.calendar'), 'pm.pm.view'],
                ['Service plans', 'Which machine is serviced how often', 'bi-list-check', route('pm.plans.index'), 'pm.pm.manage'],
            ]],
            'daily' => ['Daily registers', 'AC / AHU, CCTV and other daily checks', 'bi-journal-check', array_merge($registers, [
                ['Report of the day', 'Everything of one day: print, Excel, PDF', 'bi-file-earmark-text', route('registers.report'), 'pm.logs.view'],
                ['Meter, coal and water', 'Readings of meters and fuel', 'bi-speedometer', route('daily-logs.index'), 'pm.logs.view'],
                ['All registers', 'See all, or add a new register', 'bi-journal-plus', route('registers.index'), 'pm.logs.manage'],
            ])],
            'store' => ['Tools and store', 'Give tools, see what is missing', 'bi-box-seam', [
                ['Give or take back a tool', 'Screwdriver, plier, spanner and more', 'bi-screwdriver', route('tools.index'), 'pm.tools.view'],
                ['Tools by department', 'What every department needs, has and misses', 'bi-buildings', route('tools.missing'), 'pm.tools.view'],
                ['What to buy and keep', 'Parts that run out, usual problems, what to stock', 'bi-lightbulb', route('stock-advice'), 'pm.stock.advice'],
                ['Count the tools', 'Check the store and correct the book', 'bi-123', route('tools.count'), 'pm.tools.manage'],
                ['Spare parts', 'Bearings, belts, oil and other parts', 'bi-nut', route('spares.index'), 'pm.stock.view'],
                ['Give spare parts', 'For a repair job', 'bi-box-arrow-up', route('stock.issue'), 'pm.stock.issue'],
            ]],
            'buy' => ['Purchase and suppliers', 'Quotations, orders, AMC contracts', 'bi-cart3', [
                ['Ask to buy', 'Tool, spare part, machine or service', 'bi-cart-plus', route('purchases.create'), 'pm.purchase.ask'],
                ['Purchases and quotations', 'Compare prices, approve, order, receive', 'bi-receipt', route('purchases.index'), 'pm.purchase.ask'],
                ['Material orders', 'Orders and suppliers from the ERP', 'bi-truck', route('material-orders.index'), 'pm.amc.view'],
                ['AMC contracts', 'Yearly service contracts and visits', 'bi-file-earmark-text', route('amc.index'), 'pm.amc.view'],
                ['Suppliers', 'Phone numbers, work and rating', 'bi-telephone', route('vendors.index'), 'pm.amc.view'],
            ]],
            'meetings' => ['Meetings', 'Minutes of every meeting (MOM) in one place', 'bi-people', [
                ['Write meeting notes', 'Repair, AMC, party, new machine, department', 'bi-pencil-square', route('meetings.create'), 'pm.meetings.manage'],
                ['All meeting notes (MOM)', 'Search by machine, party or date', 'bi-people', route('meetings.index'), 'pm.meetings.view'],
            ]],
            'reports' => ['Reports', 'Efficiency, cost and Excel files', 'bi-bar-chart-line', [
                ['Analysis report', 'What the figures say, and what to do about it', 'bi-clipboard-data', route('analysis'), 'pm.dashboard.analytics'],
                ['Future planning', 'What comes in the next weeks and what it costs', 'bi-calendar2-week', route('planning'), 'pm.dashboard.analytics'],
                ['Charts', 'Efficiency, breakdowns and cost', 'bi-graph-up', route('analytics'), 'pm.dashboard.analytics'],
                ['All reports', 'Print, Excel and PDF', 'bi-file-earmark-spreadsheet', route('reports.index'), 'pm.reports.view'],
                ['Make your own report', 'Choose what you want to see', 'bi-sliders', route('reports.build'), 'pm.reports.build'],
            ]],
            'settings' => ['More', 'Safety, users, lists and settings', 'bi-three-dots', [
                ['Users', 'Who can log in', 'bi-person-gear', route('admin.users.index'), 'pm.users.manage'],
                ['Rights', 'What every role may do', 'bi-shield-lock', route('admin.roles.index'), 'pm.roles.manage'],
                ['Process times', 'How long every process should take', 'bi-hourglass-split', route('processes.index'), 'pm.process.manage'],
                ['Departments and lists', 'Departments, teams, kinds', 'bi-diagram-3', route('admin.departments.index'), 'pm.settings.manage'],
                ['Companies and ERP', 'Copy machines from the ERP, demo data', 'bi-building', route('admin.erp.index'), 'pm.settings.manage'],
                ['Excel and PDF look', 'Use your own Excel sheet for all downloads', 'bi-file-earmark-spreadsheet', route('admin.exports.index'), 'pm.settings.manage'],
                ['Excel import', 'Bring lists from Excel', 'bi-upload', route('admin.import.index'), 'pm.import.manage'],
                ['Work permits', 'Permission for dangerous work', 'bi-cone-striped', route('permits.index'), 'pm.safety.view'],
                ['Government inspections', 'Boiler, fire, electrical', 'bi-patch-check', route('compliances.index'), 'pm.compliance.view'],
                ['Instrument calibration', 'Scales, gauges and meters', 'bi-rulers', route('calibrations.index'), 'pm.compliance.view'],
                ['Service checklists', 'Points to check in a service', 'bi-ui-checks', route('pm.checklists.index'), 'pm.pm.manage'],
                ['General settings', 'Target, alerts and company name', 'bi-gear', route('admin.settings.edit'), 'pm.settings.manage'],
                ['Who changed what', 'List of all changes', 'bi-clock-history', route('admin.audit.index'), 'pm.audit.view'],
            ]],
        ];
    }

    /** Which section a page belongs to, by route name. */
    protected const PAGES = [
        'repair' => ['requests.*', 'work-orders.*'], 'machines' => ['production.*', 'machine-needs', 'factory-work', 'by-department', 'by-department.*', 'assets.*', 'pm.schedules.*', 'pm.logs.*', 'pm.calendar', 'pm.plans.*'],
        'daily' => ['registers.*', 'daily-logs.*'], 'store' => ['tools.*', 'spares.*', 'stock.*', 'stock-advice'], 'buy' => ['purchases.*', 'material-orders.*', 'amc.*', 'vendors.*'], 'meetings' => ['meetings.*'],
        'reports' => ['analytics', 'analysis', 'planning', 'reports.*'], 'settings' => ['admin.*', 'processes.*', 'permits.*', 'compliances.*', 'calibrations.*', 'pm.checklists.*'],
    ];

    /** Only what this user may open: key => [title, hint, icon, items]. */
    public static function for(User $user): array
    {
        $out = [];
        foreach (self::sections() as $key => [$title, $hint, $icon, $items]) {
            $items = array_values(array_filter($items, fn ($i) => $user->hasPermission($i[4])));
            if ($items) {
                $out[$key] = [$title, $hint, $icon, $items];
            }
        }
        return $out;
    }

    /** The things done every day, as buttons on top of Home. */
    public static function quick(User $user): array
    {
        return array_values(array_filter([
            ['Report a problem', 'bi-megaphone-fill', route('requests.create'), 'pm.requests.create'],
            ['Start or stop a machine', 'bi-power', route('production.index'), 'pm.production.view'],
            ['Daily registers', 'bi-check2-square', route('registers.index'), 'pm.logs.view'],
            ['Tools', 'bi-screwdriver', route('tools.index'), 'pm.tools.view'],
            ['Ask to buy', 'bi-cart-plus', route('purchases.create'), 'pm.purchase.ask'],
            ['Write meeting notes', 'bi-people', route('meetings.create'), 'pm.meetings.manage'],
        ], fn ($q) => $user->hasPermission($q[3])));
    }

    public static function current(): ?string
    {
        if (request()->routeIs('section')) {
            return request()->route('section');
        }
        foreach (self::PAGES as $key => $patterns) {
            if (request()->routeIs(...$patterns)) {
                return $key;
            }
        }
        return null;
    }
}
