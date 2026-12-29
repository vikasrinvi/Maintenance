@extends('layouts.app')
@section('title', $title)
@section('page-title', $title)
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('reports.index') }}">Reports</a></li><li class="breadcrumb-item active">{{ $title }}</li>@endsection
@section('page-actions')
<a href="{{ route('reports.show', ['report' => $report] + request()->query() + ['export' => 'csv']) }}" class="btn btn-outline-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i> Excel / CSV</a>
<a href="{{ route('reports.show', ['report' => $report] + request()->query() + ['export' => 'pdf']) }}" class="btn btn-outline-danger btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i> PDF</a>
<button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button>
@endsection
@section('content')
<p class="text-muted small no-print">{{ $description }}</p>
@php
$ranges = [
    'Today' => [today(), today()], 'This week' => [today()->startOfWeek(), today()], 'This month' => [today()->startOfMonth(), today()],
    'Last month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
    'Last 3 months' => [today()->subMonthsNoOverflow(3), today()], 'Last 12 months' => [today()->subYearNoOverflow(), today()],
];
@endphp
<div class="d-flex flex-wrap gap-1 mb-2 no-print">
    @foreach($ranges as $label => [$a, $b])
    <a href="{{ route('reports.show', ['report' => $report, 'from' => $a->toDateString(), 'to' => $b->toDateString()] + request()->only(['department_id', 'asset_id', 'group', 'entity_id'])) }}" class="btn btn-sm {{ $filters['from'] === $a->toDateString() && $filters['to'] === $b->toDateString() ? 'btn-primary' : 'btn-light border' }}">{{ $label }}</a>
    @endforeach
</div>
<form class="filter-bar row g-2 align-items-end no-print" method="GET">
    @if($grouped)<div class="col-md-2"><label class="form-label small">Show by</label><select name="group" class="form-select" data-autosubmit>@foreach(\App\Services\EfficiencyService::GROUPS as $k => $v)<option value="{{ $k }}" @selected($filters['group'] === $k)>{{ $v }}</option>@endforeach</select></div>@endif
    @php $companies = app(\App\Services\EntityContext::class)->options(); @endphp
    @if($companies->count() > 1)<div class="col-md-2"><label class="form-label small" for="fEnt">Company</label><select name="entity_id" id="fEnt" class="form-select"><option value="">All</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(app(\App\Services\EntityContext::class)->selected() === $c->id)>{{ $c->label }}</option>@endforeach</select></div>@endif
    <div class="col-md-2"><label class="form-label small">From</label><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"></div>
    <div class="col-md-2"><label class="form-label small">To</label><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"></div>
    <div class="col-md-{{ $grouped ? 2 : 3 }}"><label class="form-label small">Department</label><select name="department_id" class="form-select"><option value="">All</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($filters['department_id'] == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
    <div class="col-md-{{ $grouped ? 2 : 3 }}"><label class="form-label small">Machine</label><select name="asset_id" class="form-select"><option value="">All</option>@foreach($assets as $a)<option value="{{ $a->id }}" @selected($filters['asset_id'] == $a->id)>{{ $a->asset_code }} - {{ $a->name }}</option>@endforeach</select></div>
    <div class="col-md-2 d-flex gap-1"><button class="btn btn-primary"><i class="bi bi-funnel me-1"></i> Apply</button><a href="{{ route('reports.show', $report) }}" class="btn btn-light"><i class="bi bi-x"></i></a></div>
</form>

@if($report === 'machine-capacity')
<div class="alert alert-light border small"><strong>How to read:</strong> Rated / hr = rated capacity ÷ rated hours (200 kg / 8 h = 25 kg/h). Expected output = rated/hr × hours run (25 × 5 = 125 kg). Actual / hr = actual output ÷ hours run (100 ÷ 5 = 20 kg/h). Efficiency = actual ÷ expected (100 ÷ 125 = <strong>80%</strong>). The totals block shows the overall output capacity per machine for the period.</div>
@endif

@if($grouped)
<div class="alert alert-light border small"><strong>How it is worked out:</strong> a machine rated 200 kg in 8 h should make 25 kg/h. If it ran 5 h and made 100 kg, that output needed 100 ÷ 25 = 4 standard hours, so efficiency = 4 ÷ 5 = <strong>80%</strong>. Using hours lets a department be added up even when its machines produce in different units. <strong>Capacity used</strong> = how full the machine was (output ÷ its capacity), averaged over the runs; it needs no standard time. Availability = hours run ÷ (hours run + downtime). Downtime comes from closed repair jobs. Runs longer than 24 hours are shared out over the days they ran.</div>
@elseif($report === 'reliability')
<div class="alert alert-light border small"><strong>MTBF</strong> = operating hours ÷ breakdowns. <strong>MTTR</strong> = downtime of closed breakdown repairs ÷ number of those repairs. Operating hours come from the running log; machines without one use calendar hours minus downtime.</div>
@elseif($report === 'request-turnaround')
<div class="alert alert-light border small">Hours spent at each step, nights and holidays included. For an open request the current step counts up to now.</div>
@endif

<div class="card">
    <div class="card-header"><span>{{ $title }} <small class="text-muted fw-normal">{{ app(\App\Services\EntityContext::class)->label() }} · {{ show_date($filters['from']) }} – {{ show_date($filters['to']) }}</small></span><span class="badge text-bg-light border">{{ count($rows) }} rows</span></div>
    <div class="table-responsive"><table class="table table-sm table-hover mb-0">
        <thead><tr>@foreach($columns as $key => $label)<th class="{{ in_array($key, ['estimated', 'approved', 'actual_cost', 'cost', 'value', 'stock', 'in', 'out', 'balance', 'qty', 'hours', 'downtime', 'labour', 'expected', 'actual', 'rated_hr', 'actual_hr', 'efficiency', 'availability', 'runs', 'machines', 'standard', 'breakdowns', 'mtbf', 'mttr', 'repairs', 'inspection', 'assessment', 'approval', 'assignment', 'repair', 'verification', 'total']) ? 'text-end' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($rows as $row)
        <tr>@foreach($columns as $key => $label)@php $v = $row[$key] ?? ''; @endphp<td class="{{ is_numeric($v) || str_ends_with((string) $v, '%') ? 'text-end' : '' }}">{{ is_float($v) || (is_numeric($v) && str_contains((string) $v, '.')) ? number_format((float) $v, 2) : $v }}</td>@endforeach</tr>
        @empty
        <tr><td colspan="{{ count($columns) }}">@include('partials.empty', ['message' => 'No data for the selected filters.'])</td></tr>
        @endforelse
        </tbody>
        @if($totals)
        <tfoot class="table-light fw-semibold">@foreach($totals as $row)<tr>@foreach($columns as $key => $label)@php $v = $row[$key] ?? ''; @endphp<td class="{{ is_numeric($v) || str_ends_with((string) $v, '%') ? 'text-end' : '' }}">{{ is_float($v) || (is_numeric($v) && str_contains((string) $v, '.')) ? number_format((float) $v, 2) : $v }}</td>@endforeach</tr>@endforeach</tfoot>
        @endif
    </table></div>
</div>
@endsection
