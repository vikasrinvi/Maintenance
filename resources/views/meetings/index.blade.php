@extends('layouts.app')
@section('title', 'Meeting notes')
@section('page-title', 'Meeting notes (MOM)')
@section('page-actions')@can('pm.meetings.manage')<a href="{{ route('meetings.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Write notes</a>@endcan @endsection
@section('content')
@if($todo->isNotEmpty())
<div class="card"><div class="card-header"><span>Still to do from meetings</span><span class="badge text-bg-warning">{{ $todo->count() }}</span></div><div class="list-rows">@foreach($todo as $a)@include('meetings._action', ['a' => $a, 'with' => true])@endforeach</div></div>
@endif
@if($next->isNotEmpty())<div class="card"><div class="card-header">Next meetings</div><div class="list-rows">@foreach($next as $x)<a href="{{ route('meetings.show', $x) }}" class="list-row"><span class="grow" data-no-translate>{{ $x->title }}</span><strong>{{ show_date($x->next_on) }}</strong></a>@endforeach</div></div>@endif
@if($machine)<p class="lead-note"><span>Only for:</span> <strong data-no-translate>{{ $machine->name }}</strong> <a href="{{ route('meetings.index') }}">Show all</a></p>@endif
<form class="search-line" method="GET">@include('partials.keep-dates')@foreach(request()->only(['kind', 'asset_id']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Machine, party, person or subject" aria-label="Search the notes"><button class="btn btn-primary">Search</button></form>
<div class="chips">@foreach(['' => 'All'] + \App\Models\Meeting::KINDS as $k => $v)<a href="{{ route('meetings.index', array_filter(['kind' => $k] + request()->only(['q', 'asset_id']))) }}" class="{{ (string) request('kind') === (string) $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
<div class="card"><div class="list-rows">@forelse($meetings as $m)@php $left = $m->actions->whereNull('done_at')->count(); @endphp
    <a href="{{ route('meetings.show', $m) }}" class="list-row"><span class="grow"><strong data-no-translate>{{ $m->title }}</strong><small class="d-block text-muted"><span>{{ show_date($m->held_at) }}</span> · <span>{{ \App\Models\Meeting::KINDS[$m->kind] ?? '' }}</span>@if($m->vendor) · <span data-no-translate>{{ $m->vendor->name }}</span>@endif @if($m->department) · <span data-no-translate>{{ $m->department->name }}</span>@endif</small>@if($m->assets->isNotEmpty())<small class="d-block"><i class="bi bi-gear"></i> <span data-no-translate>{{ $m->assets->take(3)->pluck('name')->join(', ') }}{{ $m->assets->count() > 3 ? ' +' . ($m->assets->count() - 3) : '' }}</span></small>@endif</span>@if($m->attachments_count)<span class="text-muted"><i class="bi bi-paperclip"></i> {{ $m->attachments_count }}</span>@endif @if($left)<span class="badge text-bg-warning">{{ $left }} to do</span>@elseif($m->actions->isNotEmpty())<span class="badge text-bg-success">All done</span>@endif</a>
    @empty<div class="p-3">@include('partials.empty', ['message' => 'No meeting notes yet.'])</div>@endforelse</div>@if($meetings->hasPages())<div class="card-footer">{{ $meetings->links() }}</div>@endif</div>
@endsection
