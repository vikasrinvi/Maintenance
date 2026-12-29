@extends('layouts.app')
@section('title', 'Machine efficiency')
@section('page-title', 'Charts')
@section('content')
@include('dashboard._bar')
@php
$isEff = $measure === 'efficiency'; $word = $isEff ? 'Efficiency' : 'Capacity used';
// One colour, light to dark: the darker, the better
$shade = function ($v) { foreach ([[90, '#2f5e33', '#fff'], [85, '#407843', '#fff'], [80, '#6fa172', '#10240f'], [75, '#a3c6a4', '#10240f'], [70, '#cbe0cb', '#10240f']] as [$from, $bg, $ink]) { if ($v >= $from) return "background:$bg;color:$ink"; } return 'background:#eef4ee;color:#10240f'; };
@endphp
<div class="kpis four">
    @include('dashboard._kpi', ['title' => $word, 'value' => $now[$measure], 'was' => $old[$measure], 'unit' => '%', 'up' => 'good'])
    @include('dashboard._kpi', ['title' => 'Hours run', 'value' => round($now['hours']), 'was' => round($old['hours']), 'unit' => ' h', 'up' => 'good'])
    @include('dashboard._kpi', ['title' => 'Hours lost to slow running', 'value' => $isEff ? round($now['lost']) : null, 'was' => $isEff ? round($old['lost']) : null, 'unit' => ' h', 'up' => 'bad'])
    @include('dashboard._kpi', ['title' => 'Batches finished', 'value' => $now['runs'], 'was' => $old['runs'], 'unit' => '', 'up' => 'good'])
</div>

@if($heat->isEmpty())
<div class="card"><div class="card-body">@include('partials.empty', ['message' => 'No machine runs in this period. Start a machine to see its efficiency here.'])</div></div>
@else
<div class="card"><div class="card-header">{{ $word }} of every department, month by month</div><div class="table-responsive"><table class="heat">
    <thead><tr><th>Department</th>@foreach($months as $m)<th>{{ $m }}</th>@endforeach</tr></thead>
    <tbody>@foreach($heat as $name => $cells)<tr><th scope="row">{{ $name }}</th>@foreach($months as $k => $m)<td @if(isset($cells[$k])) style="{{ $shade($cells[$k]) }}" @endif>{{ isset($cells[$k]) ? round($cells[$k]) . '%' : '–' }}</td>@endforeach</tr>@endforeach</tbody>
</table></div><div class="card-body py-2 kpi-note">Darker green = better.@if($isEff) Target {{ $target + 0 }}%.@endif</div></div>

<div class="row g-3 mb-3">
    @foreach([['Best machines', $best], ['Machines to improve', $worst]] as [$title, $rows])
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><span>{{ $title }}</span><span class="kpi-note">of {{ $machineCount }}</span></div><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Machine</th><th class="text-end">{{ $word }}</th><th class="text-end">Change</th></tr></thead>
        <tbody>@foreach($rows as $r)<tr><td><a href="{{ route('assets.show', $r['asset']) }}">{{ $r['asset']->name }}</a><div class="text-muted small">{{ $r['asset']->asset_code }} · {{ $r['department'] }}</div></td><td class="text-end fw-semibold">{{ $r['now'][$measure] }}%</td>
            <td class="text-end">@if($r['change'])<span class="{{ $r['change'] > 0 ? 'is-good' : 'is-bad' }}"><i class="bi bi-arrow-{{ $r['change'] > 0 ? 'up' : 'down' }}-short"></i>{{ abs($r['change']) }}</span>@else<span class="text-muted">–</span>@endif</td></tr>@endforeach</tbody></table></div></div></div>
    @endforeach
    @if($isEff && $lost->isNotEmpty())<div class="col-xl-7"><div class="card h-100"><div class="card-header">Where the most hours are lost</div><div class="card-body chart-box"><canvas id="cLost" role="img" aria-label="Hours lost by machine"></canvas></div></div></div>@endif
    <div class="{{ $isEff && $lost->isNotEmpty() ? 'col-xl-5' : 'col-12' }}"><div class="card h-100"><div class="card-header">Why runs stopped early</div><div class="card-body chart-box">@if($reasons->isEmpty())<p class="text-muted mb-0">No run was stopped early.</p>@else<canvas id="cWhy" role="img" aria-label="Reasons for stopping early"></canvas>@endif</div></div></div>
</div>

@if($processes->isNotEmpty())
<div class="card"><div class="card-header"><span>By process</span>@can('pm.process.manage')<a href="{{ route('processes.index') }}" class="small">Set standard times</a>@endcan</div><div class="table-responsive"><table class="table mb-0">
    <thead><tr><th>Process</th><th>Department</th><th class="text-end">Machines</th><th class="text-end">Batches</th><th class="text-end">Standard time</th><th class="text-end">Efficiency</th></tr></thead>
    <tbody>@foreach($processes as $p)<tr><td class="fw-semibold">{{ $p['process'] }}</td><td>{{ $p['department'] }}</td><td class="text-end">{{ $p['machines'] }}</td><td class="text-end">{{ number_format($p['runs']) }}</td><td class="text-end">{{ $p['standard_hours'] ? $p['standard_hours'] + 0 . ' h' : 'Not set' }}</td><td class="text-end fw-semibold">{{ $p['efficiency'] === null ? '–' : $p['efficiency'] . '%' }}</td></tr>@endforeach</tbody></table></div></div>
@endif
<details class="help"><summary>How is efficiency worked out?</summary><p>If a batch of 200 kg should take 8 hours and it took 10, the machine ran at 80%. The 2 extra hours are "lost to slow running". The standard time comes from the process, or from the machine.</p></details>
@endif
@endsection
@push('scripts')
@include('dashboard._charts')
<script>
dash.bars('cLost', @json($lost->keys()), [{ data: @json($lost->values()) }], ' h', true);
dash.bars('cWhy', @json($reasons->keys()), [{ data: @json($reasons->values()), color: '#d9730d' }], ' runs', true);
</script>
@endpush
