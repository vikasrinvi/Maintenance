@extends('layouts.app')
@section('title', 'By department')
@section('page-title', 'Machines, tools and labour by department')
@section('content')
@php $may = fn ($r) => $r['id'] > 0; $eff = (float) setting('pm.efficiency_target', 85); @endphp
<div class="kpis four">
    <div class="kpi"><span class="kpi-label">Machines</span><span class="kpi-value">{{ number_format($sum['machines']) }}</span><span class="kpi-note">{{ $sum['stopped'] }} stopped or in repair</span></div>
    <div class="kpi"><span class="kpi-label">Tools</span><span class="kpi-value">{{ number_format($sum['have']) }}</span><span class="kpi-note">{{ $sum['short'] }} missing</span></div>
    <div class="kpi"><span class="kpi-label">Labour hours</span><span class="kpi-value">{{ number_format($sum['labour_hours']) }}</span><span class="kpi-note">In production</span></div>
    <div class="kpi"><span class="kpi-label">Labour hours in repair</span><span class="kpi-value">{{ number_format($sum['repair_hours']) }}</span><span class="kpi-note">{{ $sum['breakdowns'] }} breakdowns</span></div>
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0 group-head"><thead>
<tr><th></th><th colspan="5" class="text-center">Machines</th><th colspan="4" class="text-center">Tools</th><th colspan="2" class="text-center">Labour</th></tr>
<tr><th>Department</th><th class="text-end">Machines</th><th class="text-end">Stopped</th><th class="text-end">Hours run</th><th class="text-end">Efficiency</th><th class="text-end">Entries (ERP)</th><th class="text-end">Tools needed</th><th class="text-end">Tools we have</th><th class="text-end">Tools missing</th><th class="text-end">With people</th><th class="text-end">Usual labour</th><th class="text-end">Labour hours</th></tr></thead>
<tbody>@forelse($rows as $r)<tr><td>@if($r['id'])<a href="{{ route('by-department.show', ['department' => $r['id']] + request()->only(['from', 'to'])) }}" data-no-translate>{{ $r['name'] }}</a>@else<a href="{{ route('tools.index', ['department_id' => 0]) }}">{{ $r['name'] }}</a>@endif</td>
<td class="text-end">{{ $r['machines'] ?: '-' }}</td><td class="text-end {{ $r['stopped'] ? 'text-danger fw-semibold' : '' }}">{{ $r['stopped'] ?: '-' }}</td><td class="text-end">{{ $r['hours'] ? number_format($r['hours']) : '-' }}</td><td class="text-end">@if($r['efficiency'] !== null)<span class="badge text-bg-{{ $r['efficiency'] >= $eff ? 'success' : 'warning' }}">{{ $r['efficiency'] }}%</span>@else - @endif</td><td class="text-end">{{ $r['entries'] ? number_format($r['entries']) : '-' }}</td>
<td class="text-end">{{ $r['needed'] ?: '-' }}</td><td class="text-end">{{ $r['have'] ?: '-' }}</td><td class="text-end {{ $r['short'] ? 'text-danger fw-semibold' : '' }}">{{ $r['short'] ?: '-' }}</td><td class="text-end">{{ $r['out'] ?: '-' }}</td><td class="text-end">{{ $r['labour'] ?? '-' }}</td><td class="text-end">{{ $r['labour_hours'] ? number_format($r['labour_hours']) : '-' }}</td></tr>
@empty<tr><td colspan="12">@include('partials.empty', ['message' => 'No department with machines or tools.'])</td></tr>@endforelse</tbody></table></div></div>
@endsection
