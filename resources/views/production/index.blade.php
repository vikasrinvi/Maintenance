@extends('layouts.app')
@section('title', 'Machine Running Log')
@section('page-title', 'Running Log')
@section('breadcrumb')<li class="breadcrumb-item active">Machine Running Log</li>@endsection
@section('page-actions')@can('pm.reports.view')<a href="{{ route('reports.show', ['report' => 'machine-efficiency', 'from' => $f['from'], 'to' => $f['to']] + array_filter(['department_id' => $f['department_id'], 'asset_id' => $f['asset_id']])) }}" class="btn btn-outline-primary btn-sm">Efficiency report</a>@endcan @endsection
@section('content')
@if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@can('pm.production.manage')
@php $late = $errors->any() && old('log_date'); @endphp
<div class="card"><div class="card-header"><ul class="nav nav-pills card-header-pills">
    <li class="nav-item"><button class="nav-link {{ $late ? '' : 'active' }}" data-bs-toggle="pill" data-bs-target="#runStart" type="button">Start a machine</button></li>
    <li class="nav-item"><button class="nav-link {{ $late ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#runLater" type="button">Enter a finished run</button></li>
</ul>@can('pm.process.manage')<a href="{{ route('processes.index') }}" class="small">Processes and standard times</a>@endcan</div>
<div class="card-body tab-content">
    <div class="tab-pane fade {{ $late ? '' : 'show active' }}" id="runStart"><form method="POST" action="{{ route('production.start') }}" class="row g-3">@csrf
        @include('production._fields', ['p' => 'a', 'startedAt' => true])
        <div class="col-12"><button class="btn btn-success"><i class="bi bi-play-fill"></i> Start</button></div>
    </form></div>
    <div class="tab-pane fade {{ $late ? 'show active' : '' }}" id="runLater"><form method="POST" action="{{ route('production.store') }}" class="row g-3">@csrf
        @include('production._fields', ['p' => 'b'])
        @include('production._times')
        <div class="col-12"><button class="btn btn-primary">Save run</button> <span class="form-text ms-2">Give start and stop time, or only the hours. Use the stop date for processes that take several days.</span></div>
    </form></div>
</div></div>
@endcan
@if($running->isNotEmpty())
<h2 class="h6">Running now ({{ $running->count() }})</h2>
@include('production._running', ['running' => $running->take(6)])
@if($running->count() > 6)<details class="more mt-2"><summary>Show the other {{ $running->count() - 6 }}</summary><div class="mt-2">@include('production._running', ['running' => $running->slice(6)])</div></details>@endif
<h2 class="h6 mt-4">Finished runs</h2>
@endif
<form class="filter-bar row g-2" method="GET">
    <div class="col-6 col-md-2"><input type="date" name="from" value="{{ $f['from'] }}" class="form-control" aria-label="From"></div>
    <div class="col-6 col-md-2"><input type="date" name="to" value="{{ $f['to'] }}" class="form-control" aria-label="To"></div>
    @if(!$locked)<div class="col-md-2"><select name="department_id" class="form-select" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($f['department_id'] == $d->id)>{{ $d->name }}</option>@endforeach</select></div>@endif
    <div class="col-md-2"><select name="process_id" class="form-select" aria-label="Process"><option value="">All processes</option>@foreach($processes as $x)<option value="{{ $x->id }}" @selected($f['process_id'] == $x->id)>{{ $x->name }}</option>@endforeach</select></div>
    <div class="col-md-2"><select name="asset_id" class="form-select" aria-label="Machine"><option value="">All machines</option>@foreach($assets as $a)<option value="{{ $a->id }}" @selected($f['asset_id'] == $a->id)>{{ $a->asset_code }} - {{ $a->name }}</option>@endforeach</select></div>
    <div class="col-md-1"><select name="shift_id" class="form-select" aria-label="Shift"><option value="">All shifts</option>@foreach($shifts as $s)<option value="{{ $s->id }}" @selected(request('shift_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Apply</button></div>
</form>
<div class="row g-3 mb-3">
    @foreach([['Hours run', number_format($summary['hours'], 1) . ' h'], ['Capacity used', $summary['capacity_used'] !== null ? $summary['capacity_used'] . '%' : '–'], ['Efficiency', $summary['efficiency'] !== null ? $summary['efficiency'] . '%' : '–'], ['Availability', $summary['availability'] !== null ? $summary['availability'] . '%' : '–']] as [$label, $value])
    <div class="col-6 col-md-3"><div class="kpi"><span class="kpi-label">{{ $label }}</span><span class="kpi-value">{{ $value }}</span></div></div>
    @endforeach
</div>
@php $target = (float) setting('pm.efficiency_target', 85); @endphp
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Date</th><th>Machine</th><th>Process / batch</th><th>Start – stop</th><th class="text-end">Hours</th><th class="text-end">Expected</th><th class="text-end">Output</th><th class="text-end">Efficiency</th><th>Operator</th><th></th></tr></thead>
    <tbody>@forelse($logs as $l)
    <tr><td class="text-nowrap">{{ show_date($l->log_date) }}</td><td><a href="{{ route('assets.show', $l->asset_id) }}">{{ $l->asset->name }}</a><div class="text-muted small">{{ $l->asset->asset_code }} · {{ $l->asset->department?->name }}</div></td><td class="small">{{ $l->process?->name }}<div class="text-muted">{{ collect([$l->item_name, $l->job_no, $l->batch_no, $l->shift?->name])->filter()->join(' · ') }}</div></td>
        <td class="small text-nowrap">{{ $l->started_at ? $l->started_at->format('h:i A') . ' – ' . $l->stopped_at->format($l->stopped_at->isSameDay($l->started_at) ? 'h:i A' : 'd M h:i A') : '-' }}</td><td class="text-end">{{ $l->hours_run + 0 }}</td>
        <td class="text-end text-muted">{{ $l->expectedOutput() !== null ? number_format($l->expectedOutput(), 1) : '-' }}</td><td class="text-end">{{ $l->output_quantity + 0 }} {{ $l->unit }}</td>
        <td class="text-end">@if(($e = $l->efficiency()) !== null)<span class="badge text-bg-{{ $e >= $target ? 'success' : 'warning' }}">{{ $e }}%</span>@else<span class="text-muted small">{{ $l->rated_capacity > 0 ? round($l->output_quantity / $l->rated_capacity * 100, 1) . '% of capacity' : 'Capacity not set' }}</span>@endif</td>
        <td class="small">{{ $l->operator?->name }}@if($l->stop_reason && $l->stop_reason !== 'completed')<div>{{ \App\Models\CapacityLog::STOP_REASONS[$l->stop_reason] ?? '' }}</div>@endif @if($l->remarks)<div class="text-muted">{{ $l->remarks }}</div>@endif</td>
        <td class="text-nowrap">@can('pm.production.manage')<a href="{{ route('production.edit', $l) }}" class="btn btn-sm btn-light" title="Correct"><i class="bi bi-pencil"></i></a><form method="POST" action="{{ route('production.destroy', $l) }}" class="d-inline" data-confirm="Delete this run?">@csrf @method('DELETE')<button class="btn btn-sm btn-light text-danger" title="Delete"><i class="bi bi-trash"></i></button></form>@endcan</td></tr>
    @empty<tr><td colspan="10">@include('partials.empty', ['message' => 'No machine runs in this period.'])</td></tr>@endforelse</tbody></table></div>
    @if($logs->hasPages())<div class="card-footer">{{ $logs->links() }}</div>@endif
</div>
@endsection
