@extends('layouts.app')
@section('title', 'Process times')
@section('page-title', 'Process times')
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('production.index') }}">Machine Running Log</a></li><li class="breadcrumb-item active">Processes</li>@endsection
@section('content')
@if($offer = $processes->filter(fn ($x) => $x->erp_hours && !$x->standard_hours)->count())<form method="POST" action="{{ route('processes.erp-times') }}" class="lead-note" data-confirm="Use the planned times of the ERP as standard times?">@csrf<span>{{ $offer }} processes have a planned time in the ERP, but no standard time here.</span> <button class="btn btn-sm btn-light border">Use the times of the ERP</button><small class="d-block text-muted">The planned time is often for the whole step with waiting. Please check it before you use it.</small></form>@endif
<div class="row g-3">
    <div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Department</th><th>Process</th><th class="text-end">Machines</th><th class="text-end">Standard time</th><th class="text-end">Labour</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse($processes as $x)<tr><td>{{ $x->department?->name ?? '-' }}</td><td class="fw-semibold">{{ $x->name }}</td><td class="text-end">{{ $x->machines_count ?: '-' }}</td><td class="text-end">{{ $x->standard_hours ? ($x->standard_hours + 0) . ' h' : 'Not set' }}@if($x->erp_hours)<small class="d-block text-muted">Planned in the ERP: {{ $x->erp_hours + 0 }} h</small>@endif</td><td class="text-end">{{ $x->standard_labour ?? '-' }}</td><td>{!! status_badge($x->is_active ? 'active' : 'inactive') !!}</td><td class="text-end"><a href="{{ route('processes.edit', $x) }}" class="btn btn-sm btn-light" title="Edit"><i class="bi bi-pencil"></i></a></td></tr>
        @empty<tr><td colspan="7">@include('partials.empty', ['message' => 'No processes yet. Add the first one, for example Grinding or Fermentation.'])</td></tr>@endforelse</tbody></table></div></div></div>
    <div class="col-lg-4"><div class="card"><div class="card-header">{{ $process->exists ? 'Edit process' : 'Add a process' }}</div><div class="card-body">
        <form method="POST" action="{{ $process->exists ? route('processes.update', $process) : route('processes.store') }}">@csrf @if($process->exists) @method('PUT') @endif
            <label class="form-label required" for="pd">Department</label><select name="department_id" id="pd" class="form-select mb-3" required><option value="">Select…</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $process->department_id) == $d->id)>{{ $d->name }}</option>@endforeach</select>
            <label class="form-label required" for="pn">Process</label><input name="name" id="pn" class="form-control mb-3" maxlength="150" value="{{ old('name', $process->name) }}" required>
            <label class="form-label" for="ph">Standard time for one full batch (hours)</label><input type="number" step="0.01" min="0.01" name="standard_hours" id="ph" class="form-control" value="{{ old('standard_hours', $process->standard_hours ? $process->standard_hours + 0 : '') }}">
            @if($process->erp_hours)<div class="form-text">Planned in the ERP: {{ $process->erp_hours + 0 }} h</div>@endif<div class="form-text mb-3">Efficiency is worked out against this time. Example: 360 for a 15-day fermentation.</div>
            <label class="form-label" for="pl">Usual number of labour</label><input type="number" min="0" max="500" name="standard_labour" id="pl" class="form-control mb-3" value="{{ old('standard_labour', $process->standard_labour) }}">
            <div class="form-check mb-3"><input type="checkbox" name="is_active" value="1" class="form-check-input" id="pa" @checked(old('is_active', $process->is_active))><label class="form-check-label" for="pa">In use</label></div>
            <button class="btn btn-primary">Save</button> @if($process->exists)<a href="{{ route('processes.index') }}" class="btn btn-light">Cancel</a>@endif
        </form>
        @if($process->exists && $process->machines->isNotEmpty())<hr><h3 class="h6">Machines for this process</h3><div class="process-machines">@foreach($process->machines->sortBy('asset_code') as $m)<a href="{{ route('assets.show', $m) }}" data-no-translate>{{ $m->asset_code }} – {{ $m->name }}</a>@endforeach</div>@endif
    </div></div></div>
</div>
@endsection
