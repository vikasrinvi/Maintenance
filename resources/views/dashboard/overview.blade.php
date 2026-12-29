@extends('layouts.app')
@section('title', 'Charts')
@section('page-title', 'Charts')
@section('content')
@include('dashboard._bar')
@php
$report = fn ($name) => auth()->user()->hasPermission('pm.reports.view') ? route('reports.show', ['report' => $name, 'from' => $from, 'to' => $to] + array_filter(['department_id' => $departmentId])) : null;
$isEff = $measure === 'efficiency';
@endphp

@if($insights)
<div class="card insight-card"><div class="card-header">What needs your attention</div><ul class="insights">
    @foreach($insights as [$level, $text, $link])
    <li class="{{ $level }}"><i class="bi {{ ['good' => 'bi-arrow-up-circle-fill', 'bad' => 'bi-exclamation-circle-fill', 'warn' => 'bi-clock-fill'][$level] }}"></i><span>{{ $text }}</span>@if($link)<a href="{{ $link }}">Open</a>@endif</li>
    @endforeach
</ul></div>
@endif

<div class="kpis">
    @include('dashboard._kpi', ['title' => $isEff ? 'Machine efficiency' : 'Capacity used', 'value' => $now[$measure], 'was' => $old[$measure], 'unit' => '%', 'up' => 'good', 'points' => $series['efficiency'], 'link' => $report('machine-efficiency')])
    @include('dashboard._kpi', ['title' => 'Hours lost to slow running', 'value' => $isEff ? $now['lost'] : null, 'was' => $isEff ? $old['lost'] : null, 'unit' => ' h', 'up' => 'bad', 'points' => $isEff ? $series['lost'] : [], 'link' => $report('process-efficiency')])
    @include('dashboard._kpi', ['title' => 'Breakdowns', 'value' => $now['breakdowns'], 'was' => $old['breakdowns'], 'unit' => '', 'up' => 'bad', 'points' => $series['breakdowns'], 'link' => $report('breakdown-register')])
    @include('dashboard._kpi', ['title' => 'Downtime', 'value' => $now['downtime'], 'was' => $old['downtime'], 'unit' => ' h', 'up' => 'bad', 'points' => $series['downtime'], 'link' => $report('downtime-register')])
    @include('dashboard._kpi', ['title' => 'Maintenance cost', 'value' => $now['cost'], 'was' => $old['cost'], 'unit' => '₹', 'up' => 'bad', 'points' => $series['cost'], 'link' => $report('repair-cost')])
    @include('dashboard._kpi', ['title' => 'Services done on time', 'value' => $now['pm_on_time'], 'was' => $old['pm_on_time'], 'unit' => '%', 'up' => 'good', 'points' => [], 'link' => $report('pm-compliance')])
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7"><div class="card h-100"><div class="card-header"><span>{{ $isEff ? 'Efficiency' : 'Capacity used' }} by {{ $group }}</span></div><div class="card-body chart-box">@if(collect($trend['now'])->filter()->isEmpty())<p class="text-muted mb-0">No machine runs in this period.</p>@else<canvas id="cTrend" role="img" aria-label="Efficiency in this period and the one before"></canvas>@endif</div></div></div>
    <div class="col-xl-5"><div class="card h-100"><div class="card-header"><span>By department</span>@if($report('x'))<a class="small" href="{{ $report('department-efficiency') }}">Full report</a>@endif</div><div class="card-body">
        @forelse($departmentRows as $d)
        <div class="rank"><span class="rank-name">{{ $d['department'] }}</span><span class="meter"><span class="{{ $isEff && $d[$measure] < $target ? 'low' : '' }}" style="width:{{ min(100, $d[$measure]) }}%"></span>@if($isEff)<i style="left:{{ min(100, $target) }}%"></i>@endif</span><strong>{{ $d[$measure] }}%</strong></div>
        @empty<p class="text-muted mb-0">No machine runs in this period.</p>@endforelse
        @if($isEff && $departmentRows->isNotEmpty())<p class="kpi-note mt-2 mb-0">Black line = target {{ $target + 0 }}%. Orange = below target.</p>@endif
    </div></div></div>
</div>

@can('pm.requests.view') @include('dashboard._pipeline') @endcan

@if($running->isNotEmpty() && auth()->user()->hasPermission('pm.production.view'))
<div class="card"><div class="card-header"><span>Running now: {{ $running->count() }} machine{{ $running->count() > 1 ? 's' : '' }}</span><a href="{{ route('production.index') }}" class="small">See all</a></div><div class="table-responsive"><table class="table mb-0">
    <thead><tr><th>Machine</th><th class="d-none d-md-table-cell">Process</th><th class="d-none d-md-table-cell">Batch</th><th style="width:34%;min-width:120px">Time used</th></tr></thead>
    <tbody>@foreach($running->sortByDesc(fn ($r) => $r->capacity_hours > 0 ? $r->started_at->diffInMinutes(now()) / $r->capacity_hours : 0)->take(6) as $run)
    @php $m = (int) $run->started_at->diffInMinutes(now()); $std = $run->capacity_hours * 60; @endphp
    <tr><td>{{ $run->asset->name }}<div class="text-muted small">{{ $run->asset->asset_code }}<span class="d-md-none"> · {{ $run->process?->name }}</span></div></td><td class="d-none d-md-table-cell">{{ $run->process?->name ?? '-' }}</td><td class="d-none d-md-table-cell">{{ $run->batch_no ?: '-' }}</td>
        <td>@if($std > 0)<div class="meter"><span class="{{ $m > $std ? 'late' : '' }}" style="width:{{ min(100, round($m / $std * 100)) }}%"></span></div>@endif<span class="small {{ $std > 0 && $m > $std ? 'text-danger' : 'text-muted' }}">{{ \App\Services\RequestTrackingService::human($m) }}{{ $std > 0 ? ' of ' . \App\Services\RequestTrackingService::human((int) $std) : '' }}</span></td></tr>
    @endforeach</tbody></table></div></div>
@endif
@endsection
@push('scripts')
@include('dashboard._charts')
<script>dash.line('cTrend', @json($trend['labels']), @json($trend['now']), @json($trend['before']), {{ $isEff ? $target : 0 }});</script>
@endpush
