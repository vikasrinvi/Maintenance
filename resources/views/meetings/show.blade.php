@extends('layouts.app')
@section('title', $m->meeting_no)
@section('page-title', $m->title)
@section('back', route('meetings.index')) @section('back-title', 'Meeting notes (MOM)')
@section('page-actions')<a href="{{ route('meetings.print', $m) }}" target="_blank" class="btn btn-light border"><i class="bi bi-printer"></i> Print</a> @can('pm.meetings.manage')<a href="{{ route('meetings.edit', $m) }}" class="btn btn-primary">Change</a>@endcan @endsection
@section('content')
<div class="row g-3"><div class="col-lg-8">
    @if($m->decision)<div class="card"><div class="card-header">What was decided</div><div class="card-body pre">{{ $m->decision }}</div></div>@endif
    <div class="card"><div class="card-header">Who will do what</div><div class="list-rows">@forelse($m->actions as $a)@include('meetings._action', ['a' => $a])@empty<p class="p-3 mb-0 text-muted">Nothing written.</p>@endforelse</div></div>
    @if($m->discussion)<div class="card"><div class="card-header">What was discussed</div><div class="card-body pre">{{ $m->discussion }}</div></div>@endif
    @include('partials.files', ['of' => $m, 'canDelete' => auth()->user()->hasPermission('pm.meetings.manage')])
</div><div class="col-lg-4"><div class="card"><div class="card-body"><dl class="facts"><dt>Number</dt><dd>{{ $m->meeting_no }}</dd><dt>About</dt><dd>{{ \App\Models\Meeting::KINDS[$m->kind] ?? '' }}</dd><dt>Date and time</dt><dd>{{ show_datetime($m->held_at) }}</dd>@if($m->place)<dt>Place</dt><dd>{{ $m->place }}</dd>@endif<dt>Who was there</dt><dd class="pre">{{ $m->people }}</dd>
    @if($m->assets->isNotEmpty())<dt>Machines</dt><dd>@foreach($m->assets as $a)@can('pm.assets.view')<a href="{{ route('assets.show', $a) }}" class="d-block" data-no-translate>{{ $a->name }}</a>@else<span class="d-block" data-no-translate>{{ $a->name }}</span>@endcan @endforeach</dd>@endif @if($m->department)<dt>Department</dt><dd data-no-translate>{{ $m->department->name }}</dd>@endif @if($m->request)<dt>Request</dt><dd><a href="{{ route('requests.show', $m->request) }}">{{ $m->request->request_no }}</a></dd>@endif @if($m->workOrder)<dt>Repair job</dt><dd><a href="{{ route('work-orders.show', $m->workOrder) }}">{{ $m->workOrder->wo_no }}</a></dd>@endif @if($m->next_on)<dt>Next meeting on</dt><dd><strong>{{ show_date($m->next_on) }}</strong></dd>@endif
    @if($m->vendor)<dt>Supplier</dt><dd>{{ $m->vendor->name }}</dd>@endif @if($m->purchase)<dt>Purchase</dt><dd><a href="{{ route('purchases.show', $m->purchase) }}">{{ $m->purchase->title }}</a></dd>@endif @if($m->amc)<dt>AMC contract</dt><dd><a href="{{ route('amc.show', $m->amc) }}">{{ $m->amc->name }}</a></dd>@endif<dt>Written by</dt><dd>{{ $m->creator?->name }}</dd></dl></div></div></div></div>
@endsection
