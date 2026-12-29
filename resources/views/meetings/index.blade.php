@extends('layouts.app')
@section('title', 'Meeting notes')
@section('page-title', 'Meeting notes (MOM)')
@section('page-actions')@can('pm.meetings.manage')<a href="{{ route('meetings.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Write notes</a>@endcan @endsection
@section('content')
@if($todo->isNotEmpty())
<div class="card"><div class="card-header"><span>Still to do from meetings</span><span class="badge text-bg-warning">{{ $todo->count() }}</span></div><div class="list-rows">@foreach($todo as $a)@include('meetings._action', ['a' => $a, 'with' => true])@endforeach</div></div>
@endif
<div class="chips">@foreach(['' => 'All'] + \App\Models\Meeting::KINDS as $k => $v)<a href="{{ route('meetings.index', array_filter(['kind' => $k])) }}" class="{{ (string) request('kind') === (string) $k ? 'on' : '' }}">{{ $v }}</a>@endforeach</div>
<div class="card"><div class="list-rows">@forelse($meetings as $m)@php $left = $m->actions->whereNull('done_at')->count(); @endphp
    <a href="{{ route('meetings.show', $m) }}" class="list-row"><span class="grow"><strong>{{ $m->title }}</strong><small class="d-block text-muted">{{ show_date($m->held_at) }} · {{ \App\Models\Meeting::KINDS[$m->kind] ?? '' }}{{ $m->vendor ? ' · ' . $m->vendor->name : '' }}</small></span>@if($left)<span class="badge text-bg-warning">{{ $left }} to do</span>@elseif($m->actions->isNotEmpty())<span class="badge text-bg-success">All done</span>@endif</a>
    @empty<div class="p-3">@include('partials.empty', ['message' => 'No meeting notes yet.'])</div>@endforelse</div>@if($meetings->hasPages())<div class="card-footer">{{ $meetings->links() }}</div>@endif</div>
@endsection
