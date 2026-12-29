@extends('layouts.app')
@section('title', 'Daily registers')
@section('page-title', 'Daily registers')
@section('content')
<div class="tiles">@foreach($registers as $r)
    @php $filled = $r->points->filter(fn ($p) => $done->has($p->id))->count(); $bad = $r->points->filter(fn ($p) => $done->get($p->id)?->contains('status', 'problem'))->count(); @endphp
    <a href="{{ route('registers.show', $r) }}" class="tile"><i class="bi {{ $r->icon }}"></i><span><strong>{{ $r->name }}</strong><small>{{ $r->points->isEmpty() ? 'No lines yet' : "{$filled} of {$r->points->count()} filled today" }}</small>@if($bad)<small class="text-danger fw-semibold">{{ $bad }} with a problem</small>@endif</span></a>@endforeach</div>
@can('pm.logs.manage')
<details class="card more narrow mt-3"><summary class="card-body">Make a new register</summary><form method="POST" action="{{ route('registers.store') }}" class="card-body pt-0 row g-3">@csrf
    <div class="col-sm-7"><label class="form-label required" for="rn">Name</label><input name="name" id="rn" class="form-control" required maxlength="80" placeholder="Example: Water pumps"></div>
    <div class="col-sm-5"><label class="form-label" for="rp">One line is a</label><input name="point_name" id="rp" class="form-control" maxlength="40" placeholder="Example: Pump"></div>
    @for($i = 0; $i < 3; $i++)<div class="col-sm-4"><label class="form-label" for="rf{{ $i }}">Reading {{ $i + 1 }}</label><input name="fields[]" id="rf{{ $i }}" class="form-control" maxlength="40" placeholder="{{ ['Example: Pressure', '', ''][$i] }}"></div>@endfor
    <div class="col-12"><div class="form-check"><input type="checkbox" name="per_shift" value="1" id="rs" class="form-check-input"><label for="rs" class="form-check-label">Fill in every shift, not once a day</label></div></div>
    <div class="col-12"><button class="btn btn-primary">Make the register</button></div></form></details>
@endcan
@endsection
