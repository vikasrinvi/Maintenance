@extends('layouts.app')
@section('title', 'PM Calendar')
@section('page-title', 'Preventive Maintenance Calendar')
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('pm.plans.index') }}">PM Plans</a></li><li class="breadcrumb-item active">Calendar</li>@endsection
@section('content')
<div class="d-flex align-items-center gap-2 mb-2">
    <a class="btn btn-sm btn-light border" href="{{ route('pm.calendar', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
    <strong>{{ $month->format('F Y') }}</strong>
    <a class="btn btn-sm btn-light border" href="{{ route('pm.calendar', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
    <a class="btn btn-sm btn-light border" href="{{ route('pm.calendar') }}">Today</a>
</div>
<div class="card"><div class="table-responsive"><div class="cal">
    @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<div class="cal-head">{{ $d }}</div>@endforeach
    @for($day = $from->copy(); $day->lte($to); $day->addDay())
    @php $items = $events[$day->toDateString()] ?? []; @endphp
    <div class="{{ $day->month !== $month->month ? 'other' : '' }} {{ $day->isToday() ? 'today' : '' }}"><span class="cal-day">{{ $day->day }}</span>
        @foreach(array_slice($items, 0, 4) as $e)<a href="{{ route('pm.plans.show', $e['plan']) }}" class="cal-item {{ $e['state'] }}" title="{{ $e['plan']->name }} ({{ status_label($e['state']) }})">{{ $e['plan']->asset?->asset_code }}: {{ \Illuminate\Support\Str::limit($e['plan']->name, 28) }}</a>@endforeach
        @if(count($items) > 4)<span class="small text-muted">+{{ count($items) - 4 }} more</span>@endif
    </div>
    @endfor
</div></div></div>
<div class="d-flex flex-wrap gap-2 small">@foreach(['done' => 'Done', 'open' => 'Due / work order open', 'overdue' => 'Overdue', 'expected' => 'Expected repeat'] as $k => $v)<span class="cal-item {{ $k }} mt-0">{{ $v }}</span>@endforeach</div>
<p class="small text-muted mt-2">Plans based only on running hours have no fixed date and are not shown here.</p>
@endsection
