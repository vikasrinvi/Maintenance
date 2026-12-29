{{-- Top menu in the style of the main ERP. Links are shown only when the user holds the
     permission; the real check is on the route (permission middleware). --}}
@php
$menu = [
    'Machines' => ['bi-cpu', [
        ['Machine Registry', 'assets.index', 'pm.assets.view', ['assets.index', 'assets.show', 'assets.create', 'assets.edit']],
        ['Machine Hierarchy', 'assets.tree', 'pm.assets.view', 'assets.tree'],
    ]],
    'Maintenance' => ['bi-tools', [
        ['Requests / Complaints', 'requests.index', 'pm.requests.view', 'requests.*'],
        ['Work Orders', 'work-orders.index', 'pm.workorders.view', 'work-orders.*'],
        ['PM Plans', 'pm.plans.index', 'pm.pm.view', 'pm.plans.*'],
        ['PM Calendar', 'pm.calendar', 'pm.pm.view', 'pm.calendar'],
        ['PM Schedules & Logs', 'pm.schedules.index', 'pm.pm.view', ['pm.schedules.*', 'pm.logs.*']],
        ['Checklists', 'pm.checklists.index', 'pm.pm.view', 'pm.checklists.*'],
        ['Safety: PTW & LOTO', 'permits.index', 'pm.safety.view', 'permits.*'],
    ]],
    'Production' => ['bi-stopwatch', [
        ['Machine Running Log', 'production.index', 'pm.production.view', 'production.*'],
        ['Department Processes', 'processes.index', 'pm.process.manage', 'processes.*'],
        ['Daily Plant Logs', 'daily-logs.index', 'pm.logs.view', 'daily-logs.*'],
        ['Shift Handover', 'handovers.index', 'pm.handover.view', 'handovers.*'],
    ]],
    'Store' => ['bi-box-seam', [
        ['Spare Parts', 'spares.index', 'pm.stock.view', 'spares.*'],
        ['Stock Ledger', 'stock.ledger', 'pm.stock.view', 'stock.ledger'],
        ['Issue / Return', 'stock.issue', 'pm.stock.issue', 'stock.issue'],
        ['Purchase Requisitions', 'purchase-requests.index', 'pm.purchase.view', 'purchase-requests.*'],
    ]],
    'Contracts' => ['bi-file-earmark-text', [
        ['AMC Contracts', 'amc.index', 'pm.amc.view', 'amc.*'],
        ['Vendors', 'vendors.index', 'pm.amc.view', 'vendors.*'],
        ['Statutory Compliance', 'compliances.index', 'pm.compliance.view', 'compliances.*'],
        ['Calibration', 'calibrations.index', 'pm.compliance.view', 'calibrations.*'],
    ]],
    'Reports' => ['bi-file-earmark-bar-graph', [
        ['All Reports', 'reports.index', 'pm.reports.view', ['reports.index', 'reports.show', 'reports.custom.view']],
        ['Build a Report', 'reports.build', 'pm.reports.build', 'reports.build'],
    ]],
    'Admin' => ['bi-gear', [
        ['Users', 'admin.users.index', 'pm.users.manage', 'admin.users.*'],
        ['Roles & Permissions', 'admin.roles.index', 'pm.roles.manage', 'admin.roles.*'],
        ['Masters', 'admin.departments.index', 'pm.settings.manage', ['admin.plants.*', 'admin.departments.*', 'admin.categories.*', 'admin.shifts.*', 'admin.teams.*', 'admin.log-types.*']],
        ['Companies & ERP Data', 'admin.erp.index', 'pm.settings.manage', 'admin.erp.*'],
        ['Excel Import', 'admin.import.index', 'pm.import.manage', 'admin.import.*'],
        ['Settings', 'admin.settings.edit', 'pm.settings.manage', 'admin.settings.*'],
        ['Audit Trail', 'admin.audit.index', 'pm.audit.view', 'admin.audit.*'],
    ]],
];
$context = app(\App\Services\EntityContext::class);
$companies = $context->options();
$picked = (int) session('entity_id');
@endphp
<nav class="navbar navbar-expand-xl navbar-dark navbar-erp sticky-top">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand" href="{{ route('dashboard') }}">Maintenance<small>Plant &amp; Machine Efficiency</small></a>

        <div class="d-flex align-items-center gap-1 order-xl-3 ms-auto ms-xl-0">
            @if($companies->count() > 1)
            <form method="POST" action="{{ route('entity.switch') }}">@csrf
                <select name="entity_id" class="form-select form-select-sm company-select" data-autosubmit aria-label="Company">
                    <option value="">All companies</option>
                    @foreach($companies as $c)<option value="{{ $c->id }}" @selected($picked === $c->id)>{{ $c->label }}</option>@endforeach
                </select>
            </form>
            @elseif($companies->count() === 1)
            <span class="small text-white-50 d-none d-md-inline">{{ $companies->first()->label }}</span>
            @endif
            @include('partials.header')
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#erpNavbar" aria-controls="erpNavbar" aria-label="Menu"><span class="navbar-toggler-icon"></span></button>
        </div>

        <div class="collapse navbar-collapse order-xl-2" id="erpNavbar">
            <ul class="navbar-nav me-auto ms-xl-3">
                @can('pm.dashboard.view')
                <li class="nav-item"><a class="nav-link {{ is_active_route('dashboard') }}" href="{{ route('dashboard') }}">Dashboard</a></li>
                @endcan
                @foreach($menu as $title => [$icon, $items])
                @php $items = array_filter($items, fn ($i) => auth()->user()->hasPermission($i[2])); @endphp
                @if($items)
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle {{ request()->routeIs(...collect($items)->pluck(3)->flatten()->all()) ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">{{ $title }}</a>
                    <ul class="dropdown-menu">
                        @foreach($items as [$label, $route, $permission, $pattern])
                        <li><a href="{{ route($route) }}" class="dropdown-item {{ is_active_route($pattern) }}">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </li>
                @endif
                @endforeach
            </ul>
        </div>
    </div>
</nav>
