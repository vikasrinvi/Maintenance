@extends('layouts.app')
@section('title', 'Future planning')
@section('page-title', 'Future planning')
@section('page-actions')<a href="{{ route('planning', ['days' => $days, 'export' => 'csv']) }}" class="btn btn-success"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a> <button type="button" class="btn btn-light border" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>@endsection
@section('content')
@php $kinds = \App\Services\PlanningService::KINDS; $late = $items->where('late', true); $cost = collect($costs)->sum(fn ($c) => $c['planned'] + $c['repairs']); @endphp
<div class="chips no-print">@foreach(\App\Http\Controllers\PlanningController::DAYS as $k => $v)<a href="{{ route('planning', ['days' => $k]) }}" class="{{ $days === $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
<div class="kpis four">
    <div class="kpi"><span class="kpi-label">Planned work</span><span class="kpi-value">{{ $items->count() }}</span><span class="kpi-note {{ $late->count() ? 'is-bad' : '' }}">{{ $late->count() }} already late</span></div>
    <div class="kpi"><span class="kpi-label">Machines that may stop</span><span class="kpi-value">{{ $risks->count() }}</span><span class="kpi-note">Check them before</span></div>
    <div class="kpi"><span class="kpi-label">Spare parts to buy</span><span class="kpi-value">{{ $parts->count() }}</span><span class="kpi-note">{{ money($parts->sum('cost'), 0) }}</span></div>
    <div class="kpi"><span class="kpi-label">Expected cost</span><span class="kpi-value">{{ setting('pm.currency_symbol', '₹') }} {{ money_short($cost) }}</span><span class="kpi-note">Without spare parts to buy</span></div>
</div>
<div class="row g-3 mb-3">
    <div class="col-xl-7"><div class="card h-100"><div class="card-header">Work in the coming weeks</div><div class="card-body chart-box"><canvas id="cWeeks" role="img" aria-label="Work in the coming weeks"></canvas></div></div></div>
    <div class="col-xl-5"><div class="card h-100"><div class="card-header">What it may cost</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Days</th><th class="text-end">Planned</th><th class="text-end">Usual repairs</th><th class="text-end">Total</th></tr></thead><tbody>@foreach($costs as $c)<tr><td>{{ $c['label'] }}</td><td class="text-end">{{ money($c['planned'], 0) }}</td><td class="text-end">{{ money($c['repairs'], 0) }}</td><td class="text-end fw-semibold">{{ money($c['planned'] + $c['repairs'], 0) }}</td></tr>@endforeach</tbody></table></div><div class="card-body py-2 kpi-note">Planned = services, contracts to renew and orders. Usual repairs = average of the last 90 days.</div></div></div>
</div>
<div class="row g-3 mb-3">
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Machines that may stop</span></div>@if($risks->isEmpty())<p class="card-body text-muted mb-0">No machine breaks down again and again.</p>@else<div class="list-rows">@foreach($risks->take(8) as $r)<div class="list-row"><span class="grow"><a href="{{ route('assets.show', $r['asset']) }}" class="fw-semibold" data-no-translate>{{ $r['asset']->name }}</a><small class="d-block text-muted"><span>{{ $r['times'] }} breakdowns in a year</span>, <span>about every {{ $r['gap'] }} days</span></small></span><span class="text-end"><small class="d-block text-muted">Likely around</small><strong>{{ $r['next']->isToday() ? 'Now' : show_date($r['next']) }}</strong></span></div>@endforeach</div>@endif</div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>Spare parts to buy</span>@can('pm.purchase.manage')<a href="{{ route('purchases.create') }}" class="small">Ask to buy</a>@endcan</div>@if($parts->isEmpty())<p class="card-body text-muted mb-0">There are enough spare parts.</p>@else<div class="list-rows">@foreach($parts->take(8) as $p)<div class="list-row"><span class="grow"><strong data-no-translate>{{ $p['spare']->name }}</strong><small class="d-block text-muted"><span>{{ $p['stock'] + 0 }} in store</span>, <span>{{ $p['month'] + 0 }} used in a month</span></small></span><span class="text-end">@if($p['left'] !== null)<small class="d-block {{ $p['left'] <= 14 ? 'text-danger' : 'text-muted' }}">Enough for {{ $p['left'] }} days</small>@endif<strong>Buy {{ $p['order'] }}</strong></span></div>@endforeach</div>@endif</div></div>
</div>
@foreach($items->groupBy(fn ($i) => $i['late'] ? '0' : $i['date']->copy()->startOfWeek()->toDateString())->sortKeys() as $week => $rows)
<div class="card"><div class="card-header"><span class="{{ $week === 0 || $week === '0' ? 'text-danger' : '' }}">{{ $week == '0' ? 'Already late' : 'Week from ' . \Carbon\Carbon::parse($week)->max(today())->format('d M Y') }}</span><span class="badge text-bg-light border">{{ $rows->count() }}</span></div><div class="list-rows">
    @foreach($rows as $n => $i)<a href="{{ $i['url'] }}" class="list-row plan-row"><i class="bi {{ $kinds[$i['kind']][1] }}"></i><span class="grow"><strong data-no-translate>{{ $i['title'] }}</strong><small class="d-block text-muted"><span>{{ $kinds[$i['kind']][0] }}</span>@if($i['detail'])<span data-no-translate> · {{ $i['detail'] }}</span>@endif</small></span>@if($i['cost'])<span>{{ money($i['cost'], 0) }}</span>@endif<strong class="{{ $i['late'] ? 'text-danger' : '' }}">{{ show_date($i['date']) }}</strong></a>@endforeach</div></div>
@endforeach
@endsection
@push('scripts')
@include('dashboard._charts')
<script>dash.stack('cWeeks', @json(array_column($weeks, 'label')).map(dash.t), [{ label: dash.t('Service and repair'), data: @json(array_column($weeks, 'service')) }, { label: dash.t('Other'), data: @json(array_column($weeks, 'other')), color: '#206bc4' }]);</script>
@endpush
