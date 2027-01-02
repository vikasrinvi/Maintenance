@extends('layouts.app')
@section('title', $tool->exists ? 'Change tool' : 'New tool')
@section('page-title', $tool->exists ? 'Change tool' : 'New tool')
@section('back', route('tools.index')) @section('back-title', 'Tools')
@section('content')
<form method="POST" action="{{ $tool->exists ? route('tools.update', $tool) : route('tools.store') }}" enctype="multipart/form-data" class="card narrow"><div class="card-body row g-3">@csrf @if($tool->exists) @method('PUT') @endif
    <div class="col-sm-7"><label class="form-label required" for="tn">Name</label><input name="name" id="tn" class="form-control" value="{{ old('name', $tool->name) }}" required maxlength="120"></div>
    <div class="col-sm-5"><label class="form-label" for="ts">Size</label><input name="size" id="ts" class="form-control" value="{{ old('size', $tool->size) }}" maxlength="60"></div>
    <div class="col-sm-6"><label class="form-label required" for="tk">Kind</label><select name="kind" id="tk" class="form-select">@foreach(\App\Models\Tool::KINDS as $k => $v)<option value="{{ $k }}" @selected(old('kind', $tool->kind) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="col-sm-6"><label class="form-label" for="tp">Where is it kept?</label><input name="place" id="tp" class="form-control" value="{{ old('place', $tool->place) }}" maxlength="80"></div>
    <div class="col-sm-6"><label class="form-label required" for="tq">How many do we need?</label><input type="number" min="0" name="needed_qty" id="tq" class="form-control" value="{{ old('needed_qty', $tool->needed_qty) }}" required></div>
    @if(!$tool->exists)<div class="col-sm-6"><label class="form-label" for="th">How many do we have?</label><input type="number" min="0" name="have" id="th" class="form-control" value="{{ old('have', 0) }}"></div>@endif
    <div class="col-12"><label class="form-label" for="td">Which department owns it?</label>@if(auth()->user()->departmentLimit() !== null)<input class="form-control" value="{{ auth()->user()->department?->name }}" disabled>@else<select name="department_id" id="td" class="form-select"><option value="">Common store (everybody)</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $tool->department_id) == $d->id)>{{ $d->name }}</option>@endforeach</select>@endif</div>
    @if($companies->count() > 1)<div class="col-12"><label class="form-label required" for="te">Company</label><select name="entity_id" id="te" class="form-select"><option value="">Select…</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(old('entity_id', $tool->entity_id ?? app(\App\Services\EntityContext::class)->default()) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
    @if($tool->exists)<div class="col-12"><div class="form-check"><input type="checkbox" name="is_active" value="1" id="ta" class="form-check-input" @checked($tool->is_active)><label for="ta" class="form-check-label">In use</label></div></div>@endif
    <div class="col-12">@include('partials.step-files')</div>
    <div class="col-12"><button class="btn btn-primary btn-lg">Save</button></div>
</div></form>
@endsection
