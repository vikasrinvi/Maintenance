@extends('layouts.app')
@section('title', 'Maintenance')
@section('page-title', 'Charts')
@section('content')
@include('dashboard._bar')
<div class="now-strip">@foreach($cards as [$label, $n, $permission, $url])@can($permission)<a href="{{ $url }}" class="{{ $n ? '' : 'zero' }}"><strong>{{ $n }}</strong>{{ $label }}</a>@endcan @endforeach</div>

<div class="kpis four">
    @include('dashboard._kpi', ['title' => 'Running time between breakdowns', 'value' => $now['mtbf'], 'was' => $old['mtbf'], 'unit' => ' h', 'up' => 'good'])
    @include('dashboard._kpi', ['title' => 'Average repair time', 'value' => $now['mttr'], 'was' => $old['mttr'], 'unit' => ' h', 'up' => 'bad'])
    @include('dashboard._kpi', ['title' => 'Time to close a request', 'value' => $now['closing'], 'was' => $old['closing'], 'unit' => ' h', 'up' => 'bad'])
    @include('dashboard._kpi', ['title' => 'Services done on time', 'value' => $now['pm'], 'was' => $old['pm'], 'unit' => '%', 'up' => 'good'])
</div>

@can('pm.requests.view') @include('dashboard._pipeline') @endcan

<div class="row g-3 mb-3">
    <div class="col-xl-6"><div class="card h-100"><div class="card-header">Breakdowns and planned services by {{ $group === 'month' ? 'month' : 'week' }}</div><div class="card-body chart-box"><canvas id="cBreak" role="img" aria-label="Breakdowns and planned services"></canvas></div></div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-header">Maintenance cost ({{ setting('pm.currency_symbol', '₹') }})</div><div class="card-body chart-box"><canvas id="cCost" role="img" aria-label="Maintenance cost"></canvas></div></div></div>
    @foreach([['cDown', 'Downtime by machine (hours)', $downtime, 'No downtime in this period.'], ['cProb', 'Most common problems', $problems, 'No requests in this period.'], ['cSpare', 'Spare parts used most', $spares, 'No spare parts issued in this period.']] as [$id, $title, $rows, $none])
    @if($rows !== null)<div class="col-xl-{{ $spares === null ? 6 : 4 }}"><div class="card h-100"><div class="card-header">{{ $title }}</div><div class="card-body chart-box">@if($rows->isEmpty())<p class="text-muted mb-0">{{ $none }}</p>@else<canvas id="{{ $id }}" role="img" aria-label="{{ $title }}"></canvas>@endif</div></div></div>@endif
    @endforeach

    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Urgent requests</span><a href="{{ route('requests.index', ['open' => 1]) }}" class="small">All open</a></div><div class="table-responsive"><table class="table mb-0">
        <tbody>@forelse($critical as $r)<tr class="row-{{ $r->priority }}"><td><a href="{{ route('requests.show', $r) }}">{{ $r->asset->name }}</a><div class="text-muted small">{{ $r->request_no }}</div></td><td class="small">{{ \App\Services\RequestTrackingService::pendingWith($r) }}</td><td class="small text-end">{{ $r->stage_changed_at?->diffForHumans(null, true) }}</td></tr>
        @empty<tr><td class="text-muted text-center py-3">No urgent request open</td></tr>@endforelse</tbody></table></div></div></div>
    @can('pm.pm.view')<div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Next planned services</span><a href="{{ route('pm.calendar') }}" class="small">Calendar</a></div><div class="table-responsive"><table class="table mb-0">
        <tbody>@forelse($due as $p)<tr><td><a href="{{ route('pm.plans.show', $p) }}">{{ $p->asset->name }}</a><div class="text-muted small">{{ $p->name }}</div></td><td class="text-end {{ $p->next_due_date->lt(today()) ? 'text-danger fw-semibold' : '' }}">{{ show_date($p->next_due_date) }}</td></tr>
        @empty<tr><td class="text-muted text-center py-3">No service plans yet</td></tr>@endforelse</tbody></table></div></div></div>@endcan
</div>
@endsection
@push('scripts')
@include('dashboard._charts')
<script>
dash.bars('cBreak', @json($labels), [{ label: 'Breakdowns', data: @json($breakdowns), color: '#d9730d' }, { label: 'Planned services', data: @json($planned), color: '#206bc4' }], '');
dash.bars('cCost', @json($labels), [{ data: @json($costs) }], '');
dash.bars('cDown', @json($downtime->keys()->map(fn ($n) => str($n)->limit(26))), [{ data: @json($downtime->values()) }], ' h', true);
dash.bars('cProb', @json($problems->keys()), [{ data: @json($problems->values()) }], ' requests', true);
@if($spares !== null) dash.bars('cSpare', @json($spares->keys()), [{ data: @json($spares->values()) }], '', true); @endif
</script>
@endpush
