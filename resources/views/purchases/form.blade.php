@extends('layouts.app')
@section('title', 'Ask to buy')
@section('page-title', 'Ask to buy')
@section('content')
@php $rows = old('items', $items->all()) ?: [[]]; $kindNow = old('kind', $kind ?? 'tool'); @endphp
<form method="POST" action="{{ route('purchases.store') }}" enctype="multipart/form-data" class="narrow">@csrf
    @foreach(['request_id', 'work_order_id'] as $k)@if(!empty($preset[$k]))<input type="hidden" name="{{ $k }}" value="{{ $preset[$k] }}">@endif @endforeach
    <div class="card"><div class="card-body">
        <label class="form-label">What do you want to buy?</label>
        <div class="d-flex flex-wrap gap-2 mb-3">@foreach(\App\Models\Purchase::KINDS as $k => $v)<input type="radio" class="btn-check" name="kind" value="{{ $k }}" id="k{{ $k }}" @checked($kindNow === $k)><label class="btn btn-outline-primary" for="k{{ $k }}">{{ $v }}</label>@endforeach</div>
        <label class="form-label required" for="pt">Short name</label><input name="title" id="pt" class="form-control mb-3" value="{{ old('title', $title) }}" required maxlength="150" placeholder="Example: Tools for the workshop">
        <label class="form-label required">List</label>
        <div id="items">@foreach($rows as $i => $row)<div class="item-line" data-item>
            <input name="items[{{ $i }}][name]" class="form-control" list="things" placeholder="Name" aria-label="Name" value="{{ $row['name'] ?? '' }}" maxlength="150">
            <input name="items[{{ $i }}][quantity]" type="number" step="0.01" min="0" class="form-control" placeholder="How many" aria-label="How many" value="{{ $row['quantity'] ?? '' }}">
            <input name="items[{{ $i }}][unit]" class="form-control" placeholder="Nos" aria-label="Unit" value="{{ $row['unit'] ?? '' }}" maxlength="20">
            <input type="hidden" name="items[{{ $i }}][tool_id]" value="{{ $row['tool_id'] ?? '' }}"><input type="hidden" name="items[{{ $i }}][spare_id]" value="{{ $row['spare_id'] ?? '' }}">
            <button type="button" class="btn btn-light border" data-item-remove aria-label="Remove"><i class="bi bi-x-lg"></i></button></div>@endforeach</div>
        <button type="button" class="btn btn-light border mt-2" data-item-add><i class="bi bi-plus-lg"></i> One more line</button>
        <datalist id="things">@foreach($tools as $t)<option value="{{ $t->label }}" data-tool="{{ $t->id }}">@endforeach @foreach($spares as $s)<option value="{{ $s->name }}" data-spare="{{ $s->id }}" data-unit="{{ $s->uom }}">@endforeach</datalist>
    </div></div>
    <div class="card"><div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="pr">Why is it needed?</label><textarea name="reason" id="pr" class="form-control" rows="2" maxlength="1000">{{ old('reason', $preset['reason'] ?? '') }}</textarea></div>
        <div class="col-sm-6"><label class="form-label" for="pd">Needed by</label><input type="date" name="needed_by" id="pd" class="form-control" value="{{ old('needed_by') }}" min="{{ today()->toDateString() }}"></div>
        @if($companies->count() > 1)<div class="col-sm-6"><label class="form-label required" for="pe">Company</label><select name="entity_id" id="pe" class="form-select" required><option value="">Select…</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(old('entity_id', app(\App\Services\EntityContext::class)->default()) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
        @if($limit === null)<div class="col-sm-6"><label class="form-label" for="pdp">For which department?</label><select name="department_id" id="pdp" class="form-select"><option value="">-</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>@endif
        <div class="col-12">@include('partials.step-files')</div>
    </div></div>
    <div class="save-bar"><button class="btn btn-success btn-lg">Send</button></div>
</form>
@endsection
