{{-- Two rows like the main ERP: green bar with the company, white menu below it. Links are shown only
     when the user holds the permission; the real check is on the route (permission middleware).
     Daily work has its own link, everything else is under More and Settings. --}}
@php
$menu = [
    ['Home', 'bi-house', 'dashboard', 'pm.dashboard.view', ['dashboard']],
    ['Requests', 'bi-chat-left-text', 'requests.index', 'pm.requests.view', ['requests.*']],
    ['Work Orders', 'bi-tools', 'work-orders.index', 'pm.workorders.view', ['work-orders.*']],
    ['Running Log', 'bi-stopwatch', 'production.index', 'pm.production.view', ['production.*']],
    ['Machines', 'bi-cpu', 'assets.index', 'pm.assets.view', ['assets.*']],
    ['Planned Service', 'bi-calendar-check', [
        ['Calendar', 'pm.calendar', 'pm.pm.view', 'pm.calendar'],
        ['Due and done', 'pm.schedules.index', 'pm.pm.view', ['pm.schedules.*', 'pm.logs.*']],
        ['Service plans', 'pm.plans.index', 'pm.pm.view', 'pm.plans.*'],
        ['Checklists', 'pm.checklists.index', 'pm.pm.view', 'pm.checklists.*'],
    ]],
    ['Store', 'bi-box-seam', [
        ['Spare parts', 'spares.index', 'pm.stock.view', 'spares.*'],
        ['Issue / return', 'stock.issue', 'pm.stock.issue', 'stock.issue'],
        ['Stock ledger', 'stock.ledger', 'pm.stock.view', 'stock.ledger'],
        ['Purchase requests', 'purchase-requests.index', 'pm.purchase.view', 'purchase-requests.*'],
    ]],
    ['Reports', 'bi-bar-chart', [
        ['All reports', 'reports.index', 'pm.reports.view', ['reports.index', 'reports.show', 'reports.custom.view']],
        ['Build a report', 'reports.build', 'pm.reports.build', 'reports.build'],
    ]],
    ['More', 'bi-grid', [
        ['Daily plant logs', 'daily-logs.index', 'pm.logs.view', 'daily-logs.*'],
        ['Shift handover', 'handovers.index', 'pm.handover.view', 'handovers.*'],
        ['Work permits', 'permits.index', 'pm.safety.view', 'permits.*'],
        ['Inspections', 'compliances.index', 'pm.compliance.view', 'compliances.*'],
        ['Calibration', 'calibrations.index', 'pm.compliance.view', 'calibrations.*'],
        ['Service contracts', 'amc.index', 'pm.amc.view', 'amc.*'],
        ['Vendors', 'vendors.index', 'pm.amc.view', 'vendors.*'],
    ]],
    ['Settings', 'bi-gear', [
        ['Processes and standard times', 'processes.index', 'pm.process.manage', 'processes.*'],
        ['Users', 'admin.users.index', 'pm.users.manage', 'admin.users.*'],
        ['Roles and permissions', 'admin.roles.index', 'pm.roles.manage', 'admin.roles.*'],
        ['Departments and lists', 'admin.departments.index', 'pm.settings.manage', ['admin.plants.*', 'admin.departments.*', 'admin.categories.*', 'admin.shifts.*', 'admin.teams.*', 'admin.log-types.*']],
        ['Companies and ERP data', 'admin.erp.index', 'pm.settings.manage', 'admin.erp.*'],
        ['Excel import', 'admin.import.index', 'pm.import.manage', 'admin.import.*'],
        ['General settings', 'admin.settings.edit', 'pm.settings.manage', 'admin.settings.*'],
        ['Audit trail', 'admin.audit.index', 'pm.audit.view', 'admin.audit.*'],
    ]],
];
$context = app(\App\Services\EntityContext::class);
$companies = $context->options();
$picked = (int) session('entity_id');
$user = auth()->user();
@endphp
<header class="erp-head">
    <div class="erp-bar">
        <button class="menu-btn" type="button" data-bs-toggle="collapse" data-bs-target="#erpMenu" aria-controls="erpMenu" aria-expanded="false" aria-label="Menu"><i class="bi bi-list"></i></button>
        <a class="erp-brand" href="{{ route('dashboard') }}">Maintenance</a>
        <div class="erp-company">
            @if($companies->count() > 1)
            <form method="POST" action="{{ route('entity.switch') }}">@csrf
                <select name="entity_id" data-autosubmit data-plain aria-label="Company"><option value="">ALL COMPANIES</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($picked === $c->id)>{{ strtoupper($c->name) }}</option>@endforeach</select>
            </form>
            @else{{ strtoupper($context->label()) }}@endif
        </div>
        @if($user->hasPermission('pm.assets.view') || $user->hasPermission('pm.requests.view'))
        <form method="GET" action="{{ route('search') }}" class="erp-search" role="search"><i class="bi bi-search"></i><input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" placeholder="Search machine or number…" aria-label="Search"></form>
        @endif
        <div class="erp-tools">@include('partials.header')</div>
    </div>
    <nav class="navbar navbar-expand-lg erp-menu" aria-label="Main menu"><div class="collapse navbar-collapse" id="erpMenu"><ul class="navbar-nav">
        @foreach($menu as $entry)
        @if(is_string($entry[2]))
            @if($user->hasPermission($entry[3]))<li class="nav-item"><a href="{{ route($entry[2]) }}" class="nav-link {{ is_active_route($entry[4]) }}"><i class="bi {{ $entry[1] }}"></i>{{ $entry[0] }}</a></li>@endif
        @else
            @php $items = array_filter($entry[2], fn ($i) => $user->hasPermission($i[2])); @endphp
            @if($items)
            <li class="nav-item dropdown"><a class="nav-link dropdown-toggle {{ request()->routeIs(...collect($items)->pluck(3)->flatten()->all()) ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi {{ $entry[1] }}"></i>{{ $entry[0] }}</a>
                <ul class="dropdown-menu">@foreach($items as [$label, $route, $permission, $pattern])<li><a href="{{ route($route) }}" class="dropdown-item {{ is_active_route($pattern) }}">{{ $label }}</a></li>@endforeach</ul></li>
            @endif
        @endif
        @endforeach
    </ul></div></nav>
</header>
@if(\App\Services\Demo\ShowcaseService::active())
<div class="demo-note"><strong>Demo data.</strong> The machines are yours, the work and figures are samples.@can('pm.settings.manage') <a href="{{ route('admin.erp.index') }}#demo">Remove it</a>@endcan</div>
@endif
