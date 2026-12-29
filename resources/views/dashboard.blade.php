@extends('layouts.app')
@section('title', 'Dashboard')
@section('page-title', 'Maintenance Dashboard')

@section('content')
@php
$ranges = [
    'This month' => [today()->startOfMonth(), today()], 'Last 3 months' => [today()->subMonthsNoOverflow(3), today()],
    'Last 6 months' => [today()->subMonths(5)->startOfMonth(), today()], 'Last 12 months' => [today()->subMonths(11)->startOfMonth(), today()],
];
$pct = fn ($v) => $v === null ? '–' : $v . '%';
$q = ['from' => $from, 'to' => $to] + array_filter(['department_id' => $departmentId]);
$canReport = auth()->user()->hasPermission('pm.reports.view');
$kpis = [
    ['Machine efficiency', $pct($kpi['efficiency']), 'Target ' . ($target + 0) . '%', $kpi['efficiency'] === null ? '' : ($kpi['efficiency'] >= $target ? 'good' : 'bad'), 'machine-efficiency'],
    ['Capacity used', $pct($kpi['capacity_used']), 'Output ÷ machine capacity', '', 'machine-efficiency'],
    ['Running hours', number_format($kpi['hours'], 0) . ' h', 'From the running log', '', 'running-time'],
    ['Downtime', number_format($kpi['downtime'], 1) . ' h', 'From closed work orders', '', 'downtime-register'],
    ['MTBF', $kpi['mtbf'] === null ? '–' : number_format($kpi['mtbf'], 0) . ' h', 'Between breakdowns', '', 'reliability'],
    ['MTTR', $kpi['mttr'] === null ? '–' : $kpi['mttr'] . ' h', 'Average repair time', '', 'reliability'],
    ['Request closing time', \App\Services\RequestTrackingService::human($kpi['turnaround']), 'Average, raised to closed', '', 'request-turnaround'],
    ['PM done on time', $pct($kpi['pm_on_time']), 'Within 3 days of due date', '', 'pm-compliance'],
];
$now = [
    ['Machines', $cards['total_assets'], 'bi-cpu', 'primary', 'pm.assets.view', route('assets.index')],
    ['In breakdown', $cards['breakdown_assets'], 'bi-exclamation-triangle', 'danger', 'pm.assets.view', route('assets.index', ['status' => 'breakdown'])],
    ['Open requests', $cards['open_requests'], 'bi-exclamation-octagon', 'info', 'pm.requests.view', route('requests.index', ['open' => 1])],
    ['Open work orders', $cards['open_work_orders'], 'bi-clipboard-check', 'primary', 'pm.workorders.view', route('work-orders.index', ['open' => 1])],
    ['Overdue work orders', $cards['overdue_work_orders'], 'bi-alarm', 'danger', 'pm.workorders.view', route('work-orders.index', ['overdue' => 1])],
    ['PM due (7 days)', $cards['pm_due'], 'bi-calendar-check', 'info', 'pm.pm.view', route('pm.plans.index', ['due' => 'upcoming'])],
    ['PM overdue', $cards['pm_overdue'], 'bi-calendar-x', 'danger', 'pm.pm.view', route('pm.plans.index', ['due' => 'overdue'])],
    ['Low stock items', $cards['low_stock'], 'bi-box-seam', 'warning', 'pm.stock.view', route('spares.index', ['low' => 1])],
    ['AMC expiring', $cards['amc_expiring'], 'bi-file-earmark-text', 'warning', 'pm.amc.view', route('amc.index', ['expiring' => 1])],
    ['Compliance due', $cards['compliance_due'], 'bi-patch-check', 'danger', 'pm.compliance.view', route('compliances.index', ['due' => 1])],
    ['Calibration overdue', $cards['calibration_overdue'], 'bi-rulers', 'danger', 'pm.compliance.view', route('calibrations.index', ['status' => 'overdue'])],
];
@endphp

<form method="GET" class="filter-bar d-flex flex-wrap gap-2 align-items-center">
    @foreach($ranges as $label => [$a, $b])
    <a href="{{ route('dashboard', ['from' => $a->toDateString(), 'to' => $b->toDateString()] + request()->only(['department_id', 'plant_id'])) }}" class="btn btn-sm {{ $from === $a->toDateString() && $to === $b->toDateString() ? 'btn-primary' : 'btn-light border' }}">{{ $label }}</a>
    @endforeach
    <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm" style="width:145px" aria-label="From">
    <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm" style="width:145px" aria-label="To">
    @if(!$locked)
    @if($plants->count() > 1)<select name="plant_id" class="form-select form-select-sm" style="width:150px" aria-label="Plant"><option value="">All plants</option>@foreach($plants as $p)<option value="{{ $p->id }}" @selected($plantId == $p->id)>{{ $p->name }}</option>@endforeach</select>@endif
    <select name="department_id" class="form-select form-select-sm" style="width:170px" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($departmentId == $d->id)>{{ $d->name }}</option>@endforeach</select>
    @else
    <span class="badge text-bg-light border">{{ $departments->firstWhere('id', $departmentId)?->name ?? 'No department set for your account' }}</span>
    @endif
    <button class="btn btn-sm btn-primary">Apply</button>
</form>

<div class="row g-3 mb-3">
    @foreach($kpis as [$label, $value, $note, $state, $report])
    <div class="col-6 col-md-3">
        @if($canReport)<a href="{{ route('reports.show', ['report' => $report] + $q) }}" class="kpi-card">@else<div class="kpi-card">@endif
            <span class="kpi-label">{{ $label }}</span>
            <span class="kpi-value">{{ $value }}</span>
            <span class="kpi-note">@if($state === 'good')<i class="bi bi-check-circle-fill text-success"></i> On target · @elseif($state === 'bad')<i class="bi bi-exclamation-circle-fill text-danger"></i> Below · @endif{{ $note }}</span>
        @if($canReport)</a>@else</div>@endif
    </div>
    @endforeach
</div>

@if($running->isNotEmpty() && auth()->user()->hasPermission('pm.production.view'))
<div class="card"><div class="card-header"><span>Running now ({{ $running->count() }})</span><a href="{{ route('production.index') }}" class="small">Running log</a></div><div class="table-responsive"><table class="table mb-0">
    <thead><tr><th>Machine</th><th>Process</th><th>Item / batch</th><th>Since</th><th class="text-end">Running for</th></tr></thead>
    <tbody>@foreach($running->take(8) as $run)@php $m = (int) $run->started_at->diffInMinutes(now()); @endphp<tr><td>{{ $run->asset->asset_code }} – {{ $run->asset->name }}</td><td>{{ $run->process?->name ?? '-' }}</td><td class="small">{{ collect([$run->item_name, $run->batch_no])->filter()->join(' · ') ?: '-' }}</td><td class="small">{{ show_datetime($run->started_at) }}</td><td class="text-end">{{ \App\Services\RequestTrackingService::human($m) }}@if($run->capacity_hours > 0 && $m > $run->capacity_hours * 60) <span class="badge text-bg-warning">Over standard</span>@endif</td></tr>@endforeach</tbody></table></div></div>
@endif

<div class="card"><div class="card-header">Where open requests are waiting</div><div class="card-body">
    <div class="pipeline">
        @foreach($pipeline as $p)
        <a href="{{ route('requests.index', ['stage' => $p['statuses']]) }}" class="pipeline-step {{ $p['count'] ? '' : 'empty' }}"><strong>{{ $p['count'] }}</strong><span>{{ $p['label'] }}</span><small>{{ $p['oldest'] ? 'Oldest ' . $p['oldest'] : 'Nothing waiting' }}</small></a>
        @endforeach
    </div>
</div></div>

<div class="row g-3">
    <div class="col-xl-7"><div class="card h-100"><div class="card-header">{{ $measure === 'efficiency' ? 'Efficiency' : 'Capacity used' }} trend by {{ $group }} (%)</div><div class="card-body chart-box">@if($trend->isEmpty())<p class="text-muted small mb-0">No machine runs recorded in this period.</p>@else<canvas id="cTrend" role="img" aria-label="Machine efficiency trend"></canvas>@endif</div></div></div>
    <div class="col-xl-5"><div class="card h-100"><div class="card-header">{{ $measure === 'efficiency' ? 'Efficiency' : 'Capacity used' }} by machine, lowest first (%)</div><div class="card-body chart-box">@if($machines->isEmpty())<p class="text-muted small mb-0">Record machine runs to see this.</p>@else<canvas id="cMachines" role="img" aria-label="Efficiency by machine"></canvas>@endif</div></div></div>

    <div class="col-12"><div class="card"><div class="card-header"><span>Department-wise running time</span>@if($canReport)<a class="small" href="{{ route('reports.show', ['report' => 'department-efficiency'] + $q) }}">Full report</a>@endif</div><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Department</th><th class="text-end">Machines</th><th class="text-end">Hours run</th><th class="text-end">Downtime</th><th class="text-end">Availability</th><th style="min-width:180px">{{ $measure === 'efficiency' ? 'Efficiency' : 'Capacity used' }}</th></tr></thead>
        <tbody>@forelse($byDepartment as $d)<tr><td>{{ $d['department'] }}</td><td class="text-end">{{ $d['machines'] }}</td><td class="text-end">{{ number_format($d['hours'], 1) }}</td><td class="text-end">{{ number_format($d['downtime'], 1) }}</td><td class="text-end">{{ $pct($d['availability']) }}</td>
            <td>@if($d[$measure] !== null)<div class="d-flex align-items-center gap-2"><div class="meter"><span style="width:{{ min(100, $d[$measure]) }}%"></span>@if($measure === 'efficiency')<i style="left:{{ min(100, $target) }}%" title="Target {{ $target + 0 }}%"></i>@endif</div><span>{{ $d[$measure] }}%</span></div>@else<span class="text-muted small">{{ $d['runs'] ? 'Capacity not set' : 'No running log' }}</span>@endif</td></tr>
        @empty<tr><td colspan="6" class="text-muted text-center py-3">No running time or downtime in this period</td></tr>@endforelse</tbody></table></div></div></div>

    <div class="col-xl-6"><div class="card h-100"><div class="card-header">Breakdowns per month</div><div class="card-body chart-box"><canvas id="cBreak" role="img" aria-label="Breakdowns per month"></canvas></div></div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-header">Maintenance cost per month ({{ setting('pm.currency_symbol', '₹') }})</div><div class="card-body chart-box"><canvas id="cCost" role="img" aria-label="Maintenance cost per month"></canvas></div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Downtime by machine (hours)</div><div class="card-body chart-box">@if($downtime->isEmpty())<p class="text-muted small mb-0">No downtime in this period.</p>@else<canvas id="cDown" role="img" aria-label="Downtime by machine"></canvas>@endif</div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Most common problems</div><div class="card-body chart-box">@if($problems->isEmpty())<p class="text-muted small mb-0">No requests in this period.</p>@else<canvas id="cProb" role="img" aria-label="Most common problems"></canvas>@endif</div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Spares used most (quantity)</div><div class="card-body chart-box">@if($spares->isEmpty())<p class="text-muted small mb-0">{{ $departmentId || $plantId || $locked ? 'Shown for the whole plant only.' : 'No spares issued in this period.' }}</p>@else<canvas id="cSpare" role="img" aria-label="Spares used most"></canvas>@endif</div></div></div>
</div>

<h2 class="h6 mt-4 mb-2">Right now</h2>
<div class="row g-3 mb-3">
    @foreach($now as [$label, $value, $icon, $color, $perm, $link])
    @can($perm)<div class="col-6 col-md-4 col-xl-2"><a href="{{ $link }}" class="stat-card"><span class="stat-icon bg-soft-{{ $color }}"><i class="bi {{ $icon }}"></i></span><span><span class="stat-value d-block">{{ $value }}</span><span class="stat-label">{{ $label }}</span></span></a></div>@endcan
    @endforeach
</div>

<div class="row g-3">
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Critical open requests</span><a href="{{ route('requests.index', ['priority' => 'critical', 'open' => 1]) }}" class="small">View all</a></div><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Request</th><th>Machine</th><th>Pending with</th><th>Waiting</th></tr></thead>
        <tbody>@forelse($lists['critical'] as $r)<tr class="row-critical"><td><a href="{{ route('requests.show', $r) }}">{{ $r->request_no }}</a></td><td>{{ $r->asset->name }}</td><td class="small">{{ \App\Services\RequestTrackingService::pendingWith($r) }}</td><td class="small">{{ $r->stage_changed_at?->diffForHumans(null, true) }}</td></tr>
        @empty<tr><td colspan="4" class="text-center text-muted py-3">No critical requests open</td></tr>@endforelse</tbody></table></div></div></div>
    @can('pm.workorders.view')
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Overdue work orders</span><a href="{{ route('work-orders.index', ['overdue' => 1]) }}" class="small">View all</a></div><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>WO</th><th>Machine</th><th>Technician</th><th>Planned end</th></tr></thead>
        <tbody>@forelse($lists['overdue'] as $w)<tr><td><a href="{{ route('work-orders.show', $w) }}">{{ $w->wo_no }}</a></td><td>{{ $w->asset->name }}</td><td>{{ $w->technician?->name ?? '-' }}</td><td class="text-danger">{{ show_date($w->planned_end) }}</td></tr>
        @empty<tr><td colspan="4" class="text-center text-muted py-3">Nothing overdue</td></tr>@endforelse</tbody></table></div></div></div>
    @endcan
    @can('pm.pm.view')
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Upcoming preventive maintenance</span><a href="{{ route('pm.calendar') }}" class="small">Calendar</a></div><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Plan</th><th>Machine</th><th>Due</th></tr></thead>
        <tbody>@forelse($lists['pm'] as $p)<tr><td><a href="{{ route('pm.plans.show', $p) }}">{{ $p->name }}</a></td><td>{{ $p->asset->name }}</td><td class="{{ $p->next_due_date->lt(today()) ? 'text-danger fw-semibold' : '' }}">{{ show_date($p->next_due_date) }}</td></tr>
        @empty<tr><td colspan="3" class="text-center text-muted py-3">No PM plans</td></tr>@endforelse</tbody></table></div></div></div>
    @endcan
    @can('pm.compliance.view')
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Compliance due / overdue</span><a href="{{ route('compliances.index') }}" class="small">View all</a></div><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Inspection</th><th>Machine</th><th>Due</th><th>Status</th></tr></thead>
        <tbody>@forelse($lists['compliance'] as $c)<tr><td><a href="{{ route('compliances.show', $c) }}">{{ $c->inspection_name }}</a></td><td>{{ $c->asset?->name }}</td><td>{{ show_date($c->next_due_date) }}</td><td>{!! status_badge($c->status) !!}</td></tr>
        @empty<tr><td colspan="4" class="text-center text-muted py-3">All compliance up to date</td></tr>@endforelse</tbody></table></div></div></div>
    @endcan
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    if (!window.Chart) return;
    Chart.defaults.font.family = 'system-ui, sans-serif';
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#5b6472';
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.plugins.legend.display = false;
    const blue = '#257de0', grid = '#eef0f4', target = {{ $target }};

    // Dashed target line, drawn on top of the efficiency charts
    const targetLine = { id: 'targetLine', afterDatasetsDraw(chart) {
        const horizontal = chart.options.indexAxis === 'y', a = chart.chartArea, c = chart.ctx;
        const at = (horizontal ? chart.scales.x : chart.scales.y).getPixelForValue(target);
        c.save(); c.strokeStyle = '#5b6472'; c.setLineDash([4, 4]); c.beginPath();
        if (horizontal) { c.moveTo(at, a.top); c.lineTo(at, a.bottom); } else { c.moveTo(a.left, at); c.lineTo(a.right, at); }
        c.stroke(); c.fillStyle = '#5b6472'; c.font = '11px system-ui, sans-serif';
        c.textAlign = 'right';
        c.fillText('Target ' + target + '%', horizontal ? at - 4 : a.right, horizontal ? a.top + 9 : at + 14);
        c.restore();
    } };
    const make = (id, config) => { const el = document.getElementById(id); if (el) new Chart(el, config); };
    const bar = (id, labels, data, sideways, unit, extra) => make(id, {
        type: 'bar',
        data: { labels, datasets: [{ data, backgroundColor: blue, borderRadius: 4, maxBarThickness: 22 }] },
        options: {
            indexAxis: sideways ? 'y' : 'x',
            plugins: { tooltip: { callbacks: { label: c => c.formattedValue + unit } } },
            scales: { [sideways ? 'x' : 'y']: Object.assign({ beginAtZero: true, grid: { color: grid }, ticks: { precision: 0 } }, (extra || {}).value), [sideways ? 'y' : 'x']: { grid: { display: false } } }
        },
        plugins: (extra || {}).plugins || []
    });

    make('cTrend', {
        type: 'line',
        data: { labels: @json($trend->pluck('label')), datasets: [{ data: @json($trend->pluck('value')), borderColor: blue, backgroundColor: blue, borderWidth: 2, pointRadius: 4, tension: 0, spanGaps: true }] },
        options: { interaction: { mode: 'index', intersect: false }, plugins: { tooltip: { callbacks: { label: c => c.formattedValue + '%' } } }, scales: { y: { suggestedMin: 50, suggestedMax: 100, grid: { color: grid } }, x: { grid: { display: false } } } },
        plugins: [targetLine]
    });
    bar('cMachines', @json($machines->pluck('name')), @json($machines->pluck('value')), true, '%', { value: { suggestedMax: 100 }, plugins: {{ $measure === 'efficiency' ? '[targetLine]' : '[]' }} });
    bar('cBreak', @json($monthly['labels']), @json($monthly['breakdowns']), false, ' breakdown(s)');
    bar('cCost', @json($monthly['labels']), @json($monthly['costs']), false, '');
    bar('cDown', @json($downtime->keys()), @json($downtime->values()), true, ' h');
    bar('cProb', @json($problems->keys()), @json($problems->values()), true, ' request(s)');
    bar('cSpare', @json($spares->keys()), @json($spares->values()), true, '');
})();
</script>
@endpush
