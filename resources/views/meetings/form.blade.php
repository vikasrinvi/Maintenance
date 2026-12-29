@extends('layouts.app')
@section('title', 'Meeting notes')
@section('page-title', $m->exists ? 'Change meeting notes' : 'Write meeting notes')
@section('back', route('meetings.index')) @section('back-title', 'Meeting notes (MOM)')
@section('content')
@php $kindNow = old('kind', $m->kind); $acts = old('actions', $m->exists ? $m->actions->whereNull('done_at')->map(fn ($a) => ['task' => $a->task, 'person' => $a->person, 'due_date' => $a->due_date?->toDateString()])->values()->all() : []) ?: [[], []]; @endphp
<form method="POST" action="{{ $m->exists ? route('meetings.update', $m) : route('meetings.store') }}" enctype="multipart/form-data" class="narrow">@csrf @if($m->exists) @method('PUT') @endif
    <div class="card"><div class="card-body row g-3">
        <div class="col-12"><label class="form-label">The meeting is about</label><div class="d-flex flex-wrap gap-2">@foreach(\App\Models\Meeting::KINDS as $k => $v)<input type="radio" class="btn-check" name="kind" value="{{ $k }}" id="k{{ $k }}" @checked($kindNow === $k)><label class="btn btn-outline-primary" for="k{{ $k }}">{{ $v }}</label>@endforeach</div></div>
        <div class="col-12"><label class="form-label required" for="mt">Subject</label><input name="title" id="mt" class="form-control" value="{{ old('title', $m->title) }}" required maxlength="150"></div>
        <div class="col-sm-6"><label class="form-label required" for="mh">Date and time</label><input type="datetime-local" name="held_at" id="mh" class="form-control" value="{{ old('held_at', $m->held_at?->format('Y-m-d\TH:i')) }}" required></div>
        <div class="col-sm-6"><label class="form-label" for="mpl">Place</label><input name="place" id="mpl" class="form-control" value="{{ old('place', $m->place) }}" maxlength="100"></div>
        <div class="col-12"><label class="form-label required" for="mp">Who was there?</label><textarea name="people" id="mp" class="form-control" rows="2" required>{{ old('people', $m->people) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="md">What was discussed?</label><textarea name="discussion" id="md" class="form-control" rows="5">{{ old('discussion', $m->discussion) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="mc">What was decided?</label><textarea name="decision" id="mc" class="form-control" rows="3">{{ old('decision', $m->decision) }}</textarea></div>
    </div></div>
    <div class="card"><div class="card-header">Who will do what?</div><div class="card-body"><div id="items">@foreach($acts as $i => $a)<div class="item-line acts" data-item>
        <input name="actions[{{ $i }}][task]" class="form-control" placeholder="Work" aria-label="Work" value="{{ $a['task'] ?? '' }}" maxlength="250"><input name="actions[{{ $i }}][person]" class="form-control" placeholder="Person" aria-label="Person" value="{{ $a['person'] ?? '' }}" maxlength="100"><input type="date" name="actions[{{ $i }}][due_date]" class="form-control" aria-label="By" value="{{ $a['due_date'] ?? '' }}">
        <button type="button" class="btn btn-light border" data-item-remove aria-label="Remove"><i class="bi bi-x-lg"></i></button></div>@endforeach</div><button type="button" class="btn btn-light border mt-2" data-item-add><i class="bi bi-plus-lg"></i> One more line</button></div></div>
    <details class="card more" @if($m->purchase_id || $m->amc_id || $m->vendor_id) open @endif><summary class="card-body">More details (optional)</summary><div class="card-body pt-0 row g-3">
        <div class="col-sm-6"><label class="form-label" for="mpu">Purchase</label><select name="purchase_id" id="mpu" class="form-select"><option value="">-</option>@foreach($purchases as $x)<option value="{{ $x->id }}" @selected(old('purchase_id', $m->purchase_id) == $x->id)>{{ $x->purchase_no }} {{ $x->title }}</option>@endforeach</select></div>
        <div class="col-sm-6"><label class="form-label" for="mam">AMC contract</label><select name="amc_id" id="mam" class="form-select"><option value="">-</option>@foreach($contracts as $x)<option value="{{ $x->id }}" @selected(old('amc_id', $m->amc_id) == $x->id)>{{ $x->amc_no }} {{ $x->name }}</option>@endforeach</select></div>
        <div class="col-sm-6"><label class="form-label" for="mv">Supplier</label><select name="vendor_id" id="mv" class="form-select"><option value="">-</option>@foreach($vendors as $x)<option value="{{ $x->id }}" @selected(old('vendor_id', $m->vendor_id) == $x->id)>{{ $x->name }}</option>@endforeach</select></div>
        @if($companies->count() > 1)<div class="col-sm-6"><label class="form-label" for="me">Company</label><select name="entity_id" id="me" class="form-select"><option value="">Both companies</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(old('entity_id', $m->entity_id ?? app(\App\Services\EntityContext::class)->default()) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
        <div class="col-12">@include('partials.step-files', ['type' => 'document'])</div></div></details>
    <div class="save-bar"><button class="btn btn-success btn-lg">Save</button></div>
</form>
@endsection
