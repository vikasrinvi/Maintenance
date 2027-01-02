@extends('layouts.app')
@section('title', 'Tools')
@section('page-title', 'Give or take back a tool')
@section('page-actions')@can('pm.tools.manage')<a href="{{ route('tools.count', $department !== null ? ['department_id' => $department] : []) }}" class="btn btn-light border"><i class="bi bi-123"></i> Count the tools</a> <a href="{{ route('tools.create', $department ? ['department_id' => $department] : []) }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> New tool</a>@endcan @endsection
@section('content')
@php $may = auth()->user()->hasPermission('pm.tools.manage'); @endphp
@if(!$hasAny)
<div class="card"><div class="card-body text-center py-5">
    <i class="bi bi-screwdriver big-icon"></i><h2 class="h4">The tool list is empty</h2>
    <p>Start with a ready list of {{ count(\App\Models\Tool::COMMON) }} common tools: screwdriver, plier, spanner, tester and more. Then count what you really have.</p>
    @if($may)<form method="POST" action="{{ route('tools.common') }}">@csrf<button class="btn btn-success btn-lg">Add the common tools</button></form>@endif
</div></div>
@else
@if($out->isNotEmpty())
<div class="card"><div class="card-header"><span>With people now</span><span class="badge text-bg-secondary">{{ $out->sum('open_qty') }}</span></div>
<div class="list-rows">@foreach($out as $m)
    <div class="list-row"><div class="grow"><strong>{{ $m->tool->label }}</strong> @include('partials.company-tag', ['of' => $m->tool])<div>{{ $m->open_qty }} <span>with</span> <strong>{{ $m->person }}</strong>{{ $m->department ? ' · ' . $m->department->name : '' }}</div>
        <small class="{{ $m->isLate() ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $m->isLate() ? 'Late, was due on' : 'Back by' }} {{ show_date($m->due_date) }}</small></div>
        @if($m->tool->mayManage(auth()->user()))<details class="act"><summary class="btn btn-success">Take back</summary>
            <form method="POST" action="{{ route('tools.back', $m) }}" class="act-form">@csrf
                <div><label for="g{{ $m->id }}">Came back good</label><input type="number" min="0" max="{{ $m->open_qty }}" name="good" id="g{{ $m->id }}" value="{{ $m->open_qty }}" class="form-control" required></div>
                <div><label for="b{{ $m->id }}">Lost or broken</label><input type="number" min="0" max="{{ $m->open_qty }}" name="gone" id="b{{ $m->id }}" value="0" class="form-control"></div>
                <div><label for="r{{ $m->id }}">What happened?</label><select name="reason" id="r{{ $m->id }}" class="form-select"><option value="">-</option>@foreach(\App\Models\ToolMove::REASONS as $k => $v)@if($k !== 'count')<option value="{{ $k }}">{{ $v }}</option>@endif @endforeach</select></div>
                <button class="btn btn-success">Save</button></form></details>@endif
    </div>@endforeach</div></div>
@endif

@include('tools._departments')
<form class="search-line" method="GET">@include('partials.keep-dates')@if($department !== null)<input type="hidden" name="department_id" value="{{ $department }}">@endif<input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search a tool" aria-label="Search a tool"><button class="btn btn-primary">Search</button></form>
<div class="card"><div class="card-header">In the store</div><div class="list-rows">@forelse($tools as $t)
    <div class="list-row"><div class="grow"><a href="{{ route('tools.show', $t) }}"><strong>{{ $t->label }}</strong></a> @include('partials.company-tag', ['of' => $t])
        <div><span class="{{ $t->in_store ? '' : 'text-danger fw-semibold' }}">{{ $t->in_store ? $t->in_store . ' in store' : 'None in store' }}</span>@if($t->out_qty) · <span>{{ $t->out_qty }} with people</span>@endif @if($t->short) · <span class="text-danger">{{ $t->short }} missing</span>@endif @if($t->given) · <span class="text-muted">given out: {{ $t->given + 0 }}</span>@endif @if($t->gone) · <span class="text-muted">{{ $t->gone + 0 }} lost or broken</span>@endif</div>
        <small class="text-muted"><span>{{ $t->department?->name ?? 'Common store' }}</span>@if($t->place) · <span data-no-translate>{{ $t->place }}</span>@endif</small></div>
        @if($t->mayManage(auth()->user()) && $t->in_store)<details class="act"><summary class="btn btn-primary">Give</summary>
            <form method="POST" action="{{ route('tools.give', $t) }}" class="act-form">@csrf
                <div class="wide"><label for="p{{ $t->id }}">Who takes it?</label><input name="person" id="p{{ $t->id }}" class="form-control" list="people" required maxlength="100"></div>
                <div><label for="q{{ $t->id }}">How many?</label><input type="number" name="quantity" id="q{{ $t->id }}" min="1" max="{{ $t->in_store }}" value="1" class="form-control" required></div>
                <div><label for="d{{ $t->id }}">Back by</label><input type="date" name="due_date" id="d{{ $t->id }}" value="{{ today()->toDateString() }}" min="{{ today()->toDateString() }}" class="form-control"></div>
                <button class="btn btn-primary">Give</button></form></details>
        @elseif(!$t->in_store && $t->short && auth()->user()->hasPermission('pm.purchase.ask'))<a href="{{ route('purchases.create', ['tool_id' => $t->id]) }}" class="btn btn-light border">Ask to buy</a>@endif
    </div>@empty<p class="p-3 mb-0 text-muted">Nothing found.</p>@endforelse</div></div>
<datalist id="people">@foreach($people as $person)<option value="{{ $person }}">@endforeach</datalist>
@if($may && $tools->count() < 10 && !request('q'))<form method="POST" action="{{ route('tools.common') }}">@csrf @if($department)<input type="hidden" name="department_id" value="{{ $department }}">@endif<button class="btn btn-light border">Add the common tools</button></form>@endif
@endif
@endsection
