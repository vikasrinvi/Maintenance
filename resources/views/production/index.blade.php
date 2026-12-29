@extends('layouts.app')
@section('title', 'Machine Running Log')
@section('page-title', 'Machine Running Log & Efficiency')
@section('breadcrumb')<li class="breadcrumb-item active">Machine Running Log</li>@endsection
@section('page-actions')@can('pm.reports.view')<a href="{{ route('reports.show', ['report' => 'machine-efficiency', 'from' => $f['from'], 'to' => $f['to']] + array_filter(['department_id' => $f['department_id'], 'asset_id' => $f['asset_id']])) }}" class="btn btn-outline-primary btn-sm">Efficiency report</a>@endcan @endsection
@section('content')
@can('pm.production.manage')
<div class="card"><div class="card-header">Record a machine run</div><div class="card-body">
    @if($errors->any())<div class="alert alert-danger small">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form method="POST" action="{{ route('production.store') }}" class="row g-3">@csrf
        @include('production._fields')
        <div class="col-12"><button class="btn btn-primary">Save run</button> <span class="form-text ms-2">Give start and stop time, or only the hours. A stop time before the start time counts as the next day.</span></div>
    </form>
</div></div>
@endcan
<form class="filter-bar row g-2" method="GET">
    <div class="col-6 col-md-2"><input type="date" name="from" value="{{ $f['from'] }}" class="form-control" aria-label="From"></div>
    <div class="col-6 col-md-2"><input type="date" name="to" value="{{ $f['to'] }}" class="form-control" aria-label="To"></div>
    @if(!$locked)<div class="col-md-2"><select name="department_id" class="form-select" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($f['department_id'] == $d->id)>{{ $d->name }}</option>@endforeach</select></div>@endif
    <div class="col-md-3"><select name="asset_id" class="form-select" aria-label="Machine"><option value="">All machines</option>@foreach($assets as $a)<option value="{{ $a->id }}" @selected($f['asset_id'] == $a->id)>{{ $a->asset_code }} - {{ $a->name }}</option>@endforeach</select></div>
    <div class="col-md-2"><select name="shift_id" class="form-select" aria-label="Shift"><option value="">All shifts</option>@foreach($shifts as $s)<option value="{{ $s->id }}" @selected(request('shift_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Apply</button></div>
</form>
<div class="row g-3 mb-3">
    @foreach([['Hours run', number_format($summary['hours'], 1) . ' h'], ['Efficiency', $summary['efficiency'] !== null ? $summary['efficiency'] . '%' : '–'], ['Downtime', number_format($summary['downtime'], 1) . ' h'], ['Availability', $summary['availability'] !== null ? $summary['availability'] . '%' : '–']] as [$label, $value])
    <div class="col-6 col-md-3"><div class="kpi-card"><span class="kpi-label">{{ $label }}</span><span class="kpi-value">{{ $value }}</span></div></div>
    @endforeach
</div>
@php $target = (float) setting('pm.efficiency_target', 85); @endphp
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Date</th><th>Machine</th><th>Shift</th><th>Start – stop</th><th class="text-end">Hours</th><th class="text-end">Expected</th><th class="text-end">Output</th><th class="text-end">Efficiency</th><th>Operator</th><th></th></tr></thead>
    <tbody>@forelse($logs as $l)
    <tr><td class="text-nowrap">{{ show_date($l->log_date) }}</td><td><a href="{{ route('assets.show', $l->asset_id) }}">{{ $l->asset->name }}</a><div class="text-muted small">{{ $l->asset->asset_code }} · {{ $l->asset->department?->name }}</div></td><td>{{ $l->shift?->name }}</td>
        <td class="small text-nowrap">{{ $l->started_at ? $l->started_at->format('h:i A') . ' – ' . $l->stopped_at->format('h:i A') : '-' }}</td><td class="text-end">{{ $l->hours_run + 0 }}</td>
        <td class="text-end text-muted">{{ $l->expectedOutput() !== null ? number_format($l->expectedOutput(), 1) : '-' }}</td><td class="text-end">{{ $l->output_quantity + 0 }} {{ $l->unit }}</td>
        <td class="text-end">@if(($e = $l->efficiency()) !== null)<span class="badge text-bg-{{ $e >= $target ? 'success' : 'warning' }}">{{ $e }}%</span>@else<span class="text-muted small">Capacity not set</span>@endif</td>
        <td class="small">{{ $l->operator?->name }}@if($l->remarks)<div class="text-muted">{{ $l->remarks }}</div>@endif</td>
        <td class="text-nowrap">@can('pm.production.manage')<a href="{{ route('production.edit', $l) }}" class="btn btn-sm btn-light" title="Correct"><i class="bi bi-pencil"></i></a><form method="POST" action="{{ route('production.destroy', $l) }}" class="d-inline" data-confirm="Delete this run?">@csrf @method('DELETE')<button class="btn btn-sm btn-light text-danger" title="Delete"><i class="bi bi-trash"></i></button></form>@endcan</td></tr>
    @empty<tr><td colspan="10">@include('partials.empty', ['message' => 'No machine runs in this period.'])</td></tr>@endforelse</tbody></table></div>
    @if($logs->hasPages())<div class="card-footer">{{ $logs->links() }}</div>@endif
</div>
@endsection
