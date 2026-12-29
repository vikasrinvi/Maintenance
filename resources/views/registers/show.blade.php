@extends('layouts.app')
@section('title', $register->name)
@section('page-title', $register->name)
@section('page-actions')<a href="{{ route('registers.month', $register) }}" class="btn btn-light border"><i class="bi bi-calendar3"></i> Whole month</a>@endsection
@section('content')
@php $may = auth()->user()->hasPermission('pm.logs.manage'); $link = fn ($d, $s = null) => route('registers.show', array_filter([$register, 'date' => $d, 'shift' => $s ?? $shift?->id])); @endphp
<div class="day-bar">
    <a href="{{ $link($date->copy()->subDay()->toDateString()) }}" class="btn btn-light border" aria-label="Day before"><i class="bi bi-chevron-left"></i></a>
    <strong>{{ $date->isToday() ? 'Today' : $date->format('l') }}, {{ $date->format('d M Y') }}</strong>
    @if(!$date->isToday())<a href="{{ $link($date->copy()->addDay()->toDateString()) }}" class="btn btn-light border" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>@endif
    @if($shifts->isNotEmpty())<span class="btn-group">@foreach($shifts as $s)<a href="{{ $link($date->toDateString(), $s->id) }}" class="btn {{ $shift?->id === $s->id ? 'btn-primary' : 'btn-light border' }}">{{ $s->name }}</a>@endforeach</span>@endif
</div>
@if($points->isEmpty())
<div class="card"><div class="card-body text-center py-4"><i class="bi {{ $register->icon }} big-icon"></i><p class="mb-0">No lines yet. Add the first {{ $register->point_name }} below.</p></div></div>
@else
<form method="POST" action="{{ route('registers.save', $register) }}">@csrf<input type="hidden" name="date" value="{{ $date->toDateString() }}"><input type="hidden" name="shift" value="{{ $shift?->id }}">
@php $both = $companies->count() > 1 && $points->pluck('entity_id')->unique()->count() > 1; @endphp
@foreach($points->groupBy('entity_id') as $group)
<div class="card">@if($both)<div class="card-header" data-no-translate>{{ $group->first()->entity?->name }}</div>@endif<div class="list-rows">@foreach($group as $p)
    @php $e = $entries->get($p->id); $st = old("e.{$p->id}.status", $e?->status); @endphp
    <div class="check-row" data-check>
        <div class="check-name"><strong>{{ $p->name }}</strong><small class="text-muted">{{ $p->place }}</small></div>
        <div class="check-pick" role="radiogroup" aria-label="{{ $p->name }}">@foreach(\App\Models\Register::STATUSES as $k => $v)<input type="radio" class="btn-check" name="e[{{ $p->id }}][status]" value="{{ $k }}" id="s{{ $p->id }}{{ $k }}" @checked($st === $k) @disabled(!$may)><label class="pick-{{ $k }}" for="s{{ $p->id }}{{ $k }}">{{ $v }}</label>@endforeach</div>
        <div class="check-more" data-more @if(!$st) hidden @endif>
            @foreach($register->fields ?? [] as $f)<div><label for="f{{ $p->id }}{{ $f['key'] }}"><span>{{ $f['label'] }}</span>{{ !empty($f['unit']) ? ' ' . $f['unit'] : '' }}</label><input inputmode="decimal" name="e[{{ $p->id }}][r][{{ $f['key'] }}]" id="f{{ $p->id }}{{ $f['key'] }}" class="form-control" value="{{ old("e.{$p->id}.r.{$f['key']}", $e?->readings[$f['key']] ?? '') }}" maxlength="30" @disabled(!$may)></div>@endforeach
            <div class="wide" data-problem @if($st !== 'problem' && !$e?->note) hidden @endif><label for="n{{ $p->id }}">What is the problem?</label><input name="e[{{ $p->id }}][note]" id="n{{ $p->id }}" class="form-control" value="{{ old("e.{$p->id}.note", $e?->note) }}" maxlength="250" @disabled(!$may)></div>
        </div>
        @if($e)<div class="check-foot">@if($e->status === 'problem')@can('pm.requests.create')<a href="{{ route('requests.create', ['subject_type' => $register->subject_type, 'subject' => $p->name, 'location' => $p->place, 'problem' => $e->note, 'entity_id' => $p->entity_id]) }}" class="btn btn-sm btn-danger">Send a repair request</a>@endcan @endif<small class="text-muted">{{ $e->user?->name }}, {{ $e->updated_at->format('h:i A') }}</small></div>@endif
    </div>@endforeach</div></div>
@endforeach
@if($may)<div class="save-bar"><button type="button" class="btn btn-light border btn-lg" data-all-ok>All are working</button><button class="btn btn-success btn-lg">Save</button></div>@endif
</form>
@endif
@if($may)
<details class="card more mt-3" @if($points->isEmpty() || $errors->has('name')) open @endif><summary class="card-body">Add or remove a line</summary><div class="card-body pt-0">
    <form method="POST" action="{{ route('registers.points.store', $register) }}" class="row g-3">@csrf
        <div class="col-sm-4"><label class="form-label required" for="pn">{{ $register->point_name }}</label><input name="name" id="pn" class="form-control" required maxlength="100"></div>
        <div class="col-sm-4"><label class="form-label" for="pp">Where is it?</label><input name="place" id="pp" class="form-control" maxlength="100"></div>
        @if($companies->count() > 1)<div class="col-sm-4"><label class="form-label required" for="pe">Company</label><select name="entity_id" id="pe" class="form-select"><option value="">Select…</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(app(\App\Services\EntityContext::class)->default() === $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
        <div class="col-12"><button class="btn btn-primary">Add</button></div></form>
    @if($points->isNotEmpty())<hr><div class="d-flex flex-wrap gap-2">@foreach($points as $p)<form method="POST" action="{{ route('registers.points.destroy', $p) }}" data-confirm="Remove {{ $p->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-light border">{{ $p->name }} <i class="bi bi-x-lg" aria-label="Remove"></i></button></form>@endforeach</div>@endif
</div></details>
@endif
@endsection
