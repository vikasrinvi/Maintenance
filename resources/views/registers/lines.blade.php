@extends('layouts.app')
@section('title', 'List: ' . $register->name)
@section('page-title', 'List: ' . $register->name)
@section('back', route('registers.show', $register)) @section('back-title', 'Today')
@section('content')
<p class="lead-note">This list comes up every day by itself, ready to tick.</p>
@if($points->isNotEmpty())
<form method="POST" action="{{ route('registers.lines.save', $register) }}" class="card">@csrf @method('PUT')<div class="table-responsive"><table class="table mb-0 align-middle"><thead><tr><th>{{ $register->point_name }}</th><th>Where is it?</th>@if($companies->count() > 1)<th>Company</th>@endif<th></th></tr></thead><tbody>@foreach($points as $p)
    <tr><td><input name="p[{{ $p->id }}][name]" class="form-control" value="{{ old("p.{$p->id}.name", $p->name) }}" maxlength="100" required aria-label="{{ $register->point_name }}"></td><td><input name="p[{{ $p->id }}][place]" class="form-control" value="{{ old("p.{$p->id}.place", $p->place) }}" maxlength="100" aria-label="Where is it?"></td>
        @if($companies->count() > 1)<td><select name="p[{{ $p->id }}][entity_id]" class="form-select" aria-label="Company">@foreach($companies as $c)<option value="{{ $c->id }}" data-no-translate @selected($p->entity_id === $c->id)>{{ $c->short_name ?: $c->name }}</option>@endforeach</select></td>@endif
        <td class="text-end"><button class="btn btn-light border text-danger" form="del{{ $p->id }}" aria-label="Remove {{ $p->name }}"><i class="bi bi-trash"></i></button></td></tr>@endforeach</tbody></table></div>
<div class="card-footer"><button class="btn btn-success">Save the list</button></div></form>
@foreach($points as $p)<form method="POST" id="del{{ $p->id }}" action="{{ route('registers.points.destroy', $p) }}" data-confirm="Remove {{ $p->name }}?">@csrf @method('DELETE')</form>@endforeach
@endif
<div class="card"><div class="card-header">Add one more</div><form method="POST" action="{{ route('registers.points.store', $register) }}" class="card-body row g-3">@csrf
    <div class="col-sm-4"><label class="form-label required" for="pn">{{ $register->point_name }}</label><input name="name" id="pn" class="form-control" required maxlength="100"></div>
    <div class="col-sm-4"><label class="form-label" for="pp">Where is it?</label><input name="place" id="pp" class="form-control" maxlength="100"></div>
    @if($companies->count() > 1)<div class="col-sm-4"><label class="form-label required" for="pe">Company</label><select name="entity_id" id="pe" class="form-select"><option value="">Select…</option>@foreach($companies as $c)<option value="{{ $c->id }}" data-no-translate @selected(app(\App\Services\EntityContext::class)->default() === $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
    <div class="col-12"><button class="btn btn-primary">Add</button></div></form></div>
@endsection
