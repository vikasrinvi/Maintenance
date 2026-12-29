@extends('layouts.app')
@section('title', $amc->amc_no)
@section('page-title'){{ $amc->name }} {!! status_badge($amc->status) !!} @if($amc->status === 'active' && $amc->daysToExpiry() <= (int) setting('pm.amc_expiry_alert_days', 30))<span class="badge text-bg-warning">Expires in {{ $amc->daysToExpiry() }} days</span>@endif @endsection
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('amc.index') }}">AMC</a></li><li class="breadcrumb-item active">{{ $amc->amc_no }}</li>@endsection
@section('page-actions')@can('pm.amc.manage')<a href="{{ route('amc.edit', $amc) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i> Change</a>@endcan @endsection
@section('content')
<div class="row g-3"><div class="col-xl-8">
    <div class="card"><div class="card-header">Supplier visits</div><div class="list-rows">@forelse($amc->visits->sortBy('scheduled_date') as $v)
        @php $late = $v->status === 'scheduled' && $v->scheduled_date->lt(today()); @endphp
        <div class="list-row flex-wrap"><span class="grow"><strong>{{ show_date($v->scheduled_date) }}</strong>@if($v->actual_date)<small class="d-block text-muted">Came on {{ show_date($v->actual_date) }}</small>@endif @if($v->work_done)<span class="d-block">{{ $v->work_done }}</span>@endif</span>
            @if($late)<span class="badge text-bg-danger">Not come yet</span>@else{!! status_badge($v->status) !!}@endif
            @can('pm.amc.manage')@if($v->status === 'scheduled')<details class="more w-100"><summary>Write the visit</summary><form method="POST" action="{{ route('amc.visits.complete', [$amc, $v]) }}" class="row g-3 pt-2">@csrf
                <div class="col-sm-4"><label class="form-label" for="on{{ $v->id }}">Date</label><input type="date" id="on{{ $v->id }}" name="actual_date" value="{{ today()->toDateString() }}" class="form-control" required></div>
                <div class="col-sm-8"><label class="form-label" for="did{{ $v->id }}">What did they do?</label><input id="did{{ $v->id }}" name="work_done" class="form-control"></div>
                <div class="col-12 d-flex flex-wrap gap-2"><button name="status" value="completed" class="btn btn-success">They came</button><button name="status" value="missed" class="btn btn-outline-danger">They did not come</button></div></form></details>@endif @endcan</div>
        @empty<p class="p-3 mb-0 text-muted">No visits planned yet.</p>@endforelse</div>
        @can('pm.amc.manage')<details class="more border-top"><summary class="card-body">Plan one more visit</summary><form method="POST" action="{{ route('amc.visits.store', $amc) }}" class="card-body pt-0 row g-3">@csrf
            <div class="col-sm-4"><label class="form-label" for="plan">Date</label><input type="date" id="plan" name="scheduled_date" class="form-control" required></div><div class="col-sm-8"><label class="form-label" for="note">Remarks</label><input id="note" name="remarks" class="form-control"></div><div class="col-12"><button class="btn btn-primary">Save</button></div></form></details>@endcan
    </div>

    <div class="card"><div class="card-header">Repairs by this supplier</div><div class="list-rows">@forelse($amc->services as $s)
        <div class="list-row"><span class="grow"><strong>{{ show_date($s->service_date) }}</strong> @if($s->workOrder)<a href="{{ route('work-orders.show', $s->workOrder) }}">{{ $s->workOrder->wo_no }}</a>@endif
            <span class="d-block">{{ $s->feedback }}</span>
            @if(!$s->attended)<span class="text-danger d-block">Did not come</span>@else
            @if($s->response_hours !== null)<small class="d-block {{ $s->response_within_sla ? 'text-muted' : 'text-danger' }}">Came in {{ (float) $s->response_hours }} hours</small>@endif
            @if($s->resolution_hours !== null)<small class="d-block {{ $s->resolution_within_sla ? 'text-muted' : 'text-danger' }}">Repaired in {{ (float) $s->resolution_hours }} hours</small>@endif
            @endif @if($s->repeat_failure)<small class="text-danger d-block">Same problem came again</small>@endif</span>
            <span class="text-end">{{ money($s->cost, 0) }}<small class="d-block text-muted">{{ [1 => 'Very bad', 'Bad', 'Fair', 'Good', 'Very good'][$s->work_quality] ?? '' }}</small></span></div>
        @empty<p class="p-3 mb-0 text-muted">No repairs written yet.</p>@endforelse</div>
        @can('pm.amc.manage')<details class="more border-top"><summary class="card-body">Write a repair</summary><form method="POST" action="{{ route('amc.services.store', $amc) }}" class="card-body pt-0 row g-3">@csrf
            <div class="col-sm-4"><label class="form-label" for="s1">Date</label><input type="date" id="s1" name="service_date" class="form-control" value="{{ today()->toDateString() }}" required></div>
            <div class="col-sm-4"><label class="form-label" for="s2">Came after how many hours?</label><input type="number" min="0" step="0.5" id="s2" name="response_hours" class="form-control"></div>
            <div class="col-sm-4"><label class="form-label" for="s3">Repaired after how many hours?</label><input type="number" min="0" step="0.5" id="s3" name="resolution_hours" class="form-control"></div>
            <div class="col-sm-4"><label class="form-label" for="s4">How was the work?</label><select id="s4" name="work_quality" class="form-select">@foreach([5 => 'Very good', 4 => 'Good', 3 => 'Fair', 2 => 'Bad', 1 => 'Very bad'] as $n => $word)<option value="{{ $n }}" @selected($n === 4)>{{ $word }}</option>@endforeach</select></div>
            <div class="col-sm-4"><label class="form-label" for="s5">Cost</label><input type="number" min="0" step="0.01" id="s5" name="cost" class="form-control" value="0"></div>
            <div class="col-sm-4"><label class="form-label" for="s6">Remarks</label><input id="s6" name="feedback" class="form-control"></div>
            <div class="col-12"><div class="form-check"><input type="hidden" name="attended" value="0"><input type="checkbox" name="attended" value="1" class="form-check-input" id="att" checked><label class="form-check-label" for="att">They came</label></div><div class="form-check"><input type="checkbox" name="repeat_failure" value="1" class="form-check-input" id="rep"><label class="form-check-label" for="rep">Same problem came again</label></div></div>
            <div class="col-12"><button class="btn btn-primary">Save</button></div></form></details>@endcan
    </div>

    <div class="card"><div class="card-header">About the contract</div><div class="card-body"><dl class="detail-list">
        <dt>Period</dt><dd>{{ show_date($amc->start_date) }} → {{ show_date($amc->end_date) }}</dd>
        <dt>Price</dt><dd>{{ collect([money($amc->contract_value, 0), $amc->payment_terms])->filter()->join(' · ') }}</dd>
        <dt>Visits</dt><dd>{{ status_label($amc->service_frequency) }}</dd>
        @if($amc->response_time_hours)<dt>Must come within</dt><dd>{{ (float) $amc->response_time_hours }} hours</dd>@endif
        @if($amc->resolution_time_hours)<dt>Must repair within</dt><dd>{{ (float) $amc->resolution_time_hours }} hours</dd>@endif
        <dt>Machines</dt><dd>@foreach($amc->assets as $a)<a href="{{ route('assets.show', $a) }}" class="d-block" data-no-translate>{{ $a->name }}</a>@endforeach</dd>
        @if($amc->scope_of_work)<dt>Work included</dt><dd>{{ $amc->scope_of_work }}</dd>@endif
        @if($amc->service_conditions)<dt>Conditions</dt><dd>{{ $amc->service_conditions }}</dd>@endif
    </dl>@include('partials.attachments', ['attachments' => $amc->attachments, 'canDelete' => auth()->user()->hasPermission('pm.amc.manage')])</div></div>
</div>
<div class="col-xl-4">
    @php $v = $amc->vendor; $rating = $v->slaRating(); $done = $amc->visits->where('status', 'completed')->count(); $missed = $amc->visits->filter(fn ($x) => $x->status === 'missed' || ($x->status === 'scheduled' && $x->scheduled_date->lt(today())))->count(); @endphp
    <div class="card"><div class="card-header">Supplier</div><div class="card-body"><h2 class="h5 mb-1"><a href="{{ route('vendors.show', $v) }}">{{ $v->name }}</a></h2>
        <div>{{ $amc->contact_person ?: $v->contact_person }}</div>
        @if($phone = $amc->contact_number ?: $v->phone)<a href="tel:{{ $phone }}" class="btn btn-success my-2"><i class="bi bi-telephone"></i> {{ $phone }}</a>@endif
        <dl class="facts mt-2"><dt>Visits done</dt><dd>{{ $done }} of {{ $amc->visits->count() }}</dd><dt>Visits missed</dt><dd class="{{ $missed ? 'text-danger fw-semibold' : '' }}">{{ $missed }}</dd><dt>Rating</dt><dd>{{ $rating === null ? 'Not rated yet' : $rating . '%' }}</dd></dl></div></div>
    <div class="card"><div class="card-header"><span>Meeting notes (MOM)</span>@can('pm.meetings.manage')<a href="{{ route('meetings.create', ['amc_id' => $amc->id]) }}" class="small">Write notes</a>@endcan</div><div class="list-rows">@forelse($amc->meetings as $m)<a href="{{ route('meetings.show', $m) }}" class="list-row"><span class="grow">{{ $m->title }}<small class="d-block text-muted">{{ show_date($m->held_at) }}</small></span></a>@empty<p class="p-3 mb-0 text-muted">No meeting notes yet.</p>@endforelse</div></div>
    <div class="card"><div class="card-header">History</div><div class="card-body">@include('partials.history', ['history' => $amc->history])</div></div>
</div></div>
@endsection
