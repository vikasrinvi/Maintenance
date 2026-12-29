@extends('layouts.app')
@section('title', 'Start or stop a machine')
@section('page-title', 'Start or stop a machine')
@section('page-actions')<a href="{{ route('production.runs') }}" class="btn btn-light border"><i class="bi bi-list-ul"></i> Finished runs</a>@can('pm.process.manage') <a href="{{ route('processes.index') }}" class="btn btn-light border"><i class="bi bi-hourglass-split"></i> Process times</a>@endcan @endsection
@section('content')
@php $may = auth()->user()->hasPermission('pm.production.manage'); $repair = ['breakdown', 'under_maintenance']; @endphp
<div class="run-counts">
    <a href="#running" class="is-run"><strong>{{ $counts['running'] }}</strong><span>Running</span></a>
    <a href="#running" class="is-pause"><strong>{{ $counts['paused'] }}</strong><span>Paused</span></a>
    <a href="#ready" class="is-ready"><strong>{{ $counts['ready'] }}</strong><span>Ready to start</span></a>
    <a href="#ready" class="is-repair"><strong>{{ $counts['repair'] }}</strong><span>In repair</span></a>
</div>
<form method="GET" class="run-search" role="search">
    @if(!$locked)<select name="department_id" class="form-select" data-autosubmit aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($department === $d->id)>{{ $d->name }}</option>@endforeach</select>@endif
    <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Machine, code or process" aria-label="Machine, code or process" maxlength="60"><button class="btn btn-primary">Search</button>
</form>

@if($running->isNotEmpty() && !request('page') && !request('q'))
<h2 class="part-title" id="running">Running now</h2>
@include('production._running', ['running' => $running->take(6)])
@if($running->count() > 6)<details class="more mt-2"><summary class="btn btn-light border">Show {{ $running->count() - 6 }} more</summary><div class="mt-3">@include('production._running', ['running' => $running->slice(6)])</div></details>@endif
@endif

<h2 class="part-title mt-4" id="ready">{{ $may ? 'Start a machine' : 'Machines not running' }}</h2>
<div class="machine-grid">@forelse($machines as $m)
    @php $broken = in_array($m->status, $repair); @endphp
    <div class="machine {{ $broken ? 'broken' : '' }}"><div class="grow"><a href="{{ route('assets.show', $m) }}" class="fw-semibold" data-no-translate>{{ $m->name }}</a>
        <small data-no-translate>{{ collect([$m->asset_code, $m->department?->name])->filter()->join(' · ') }}</small><small>{{ $m->capacityText() }}</small>@include('partials.company-tag', ['of' => $m])</div>
        @if($broken)<span class="badge text-bg-danger">In repair</span>
        @elseif($may)<button type="button" class="btn btn-success" data-start="{{ $m->id }}" aria-label="Start {{ $m->name }}"><i class="bi bi-play-fill"></i> <span>Start</span></button>@endif</div>
@empty<p class="text-muted">Nothing found.</p>@endforelse</div>
@if($machines->hasPages())<div class="mt-3">{{ $machines->links() }}</div>@endif

@if($may)
<div class="modal fade" id="startModal" tabindex="-1" aria-labelledby="startTitle" aria-hidden="true" data-machines="{{ json_encode($choices) }}" data-old="{{ old('asset_id') }}"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><form method="POST" action="{{ route('production.start') }}" class="modal-content">@csrf
    <div class="modal-header"><div><h2 class="modal-title h5" id="startTitle" data-name data-no-translate></h2><small class="text-muted" data-capacity></small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><input type="hidden" name="asset_id" data-id>
        <fieldset data-process-box><legend class="form-label">Which process?</legend><input type="search" class="form-control mb-2" placeholder="Search" aria-label="Search" data-process-search hidden><div class="process-list" data-process-list></div></fieldset>
        <div class="row g-3 mt-0"><div class="col-6"><label class="form-label" for="sb">Batch no</label><input name="batch_no" id="sb" class="form-control" maxlength="30" value="{{ old('batch_no') }}"></div><div class="col-6"><label class="form-label" for="si">Item</label><input name="item_name" id="si" class="form-control" maxlength="150" value="{{ old('item_name') }}"></div></div>
        <details class="more mt-3"><summary>More details (optional)</summary><div class="row g-3 mt-0">
            <div class="col-sm-6"><label class="form-label" for="sf">Started earlier? At</label><input type="datetime-local" name="started_at" id="sf" class="form-control" max="{{ now()->format('Y-m-d\TH:i') }}"><div class="form-text">Leave empty to start now</div></div>
            <div class="col-sm-6"><label class="form-label" for="so">Operator</label><select name="operator_id" id="so" class="form-select"><option value="">-</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($u->id === auth()->id())>{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-sm-6"><label class="form-label" for="sj">Job no</label><input name="job_no" id="sj" class="form-control" maxlength="30"></div>
            <div class="col-sm-6"><label class="form-label" for="sr">Remarks</label><input name="remarks" id="sr" class="form-control" maxlength="255"></div></div></details>
    </div>
    <div class="modal-footer"><button class="btn btn-success btn-lg w-100"><i class="bi bi-play-fill"></i> <span>Start now</span></button></div>
</form></div></div>
@endif
@endsection
