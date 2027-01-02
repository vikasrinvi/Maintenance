@extends('layouts.app')
@section('title', $register->name)
@section('page-title', $register->name)
@section('page-actions')<a href="{{ route('registers.report', ['date' => $date->toDateString()]) }}" class="btn btn-light border"><i class="bi bi-file-earmark-text"></i> Report of the day</a> <a href="{{ route('registers.month', $register) }}" class="btn btn-light border"><i class="bi bi-calendar3"></i> Whole month</a>@can('pm.logs.manage') <a href="{{ route('registers.lines', $register) }}" class="btn btn-light border"><i class="bi bi-pencil"></i> Change the list</a>@endcan @endsection
@section('content')
@php $may = auth()->user()->hasPermission('pm.logs.manage'); $link = fn ($d) => route('registers.show', [$register, 'date' => $d]); $left = $points->count() - $entries->count(); @endphp
<div class="day-bar">
    <a href="{{ $link($date->copy()->subDay()->toDateString()) }}" class="btn btn-light border" aria-label="Day before"><i class="bi bi-chevron-left"></i></a>
    <strong>{{ $date->isToday() ? 'Today' : $date->format('l') }}, {{ $date->format('d M Y') }}</strong>
    @if(!$date->isToday())<a href="{{ $link($date->copy()->addDay()->toDateString()) }}" class="btn btn-light border" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>@endif
    @if($points->isNotEmpty())<span class="badge {{ $left ? 'text-bg-warning' : 'text-bg-success' }}">{{ $left ? $left . ' not checked yet' : 'All checked' }}</span>@endif
</div>
@if($points->isEmpty())
<div class="card"><div class="card-body text-center py-4"><i class="bi {{ $register->icon }} big-icon"></i><p>The list is empty.</p>@if($may)<a href="{{ route('registers.lines', $register) }}" class="btn btn-primary">Make the list</a>@endif</div></div>
@else
@if($may)<p class="lead-note">Tick what is working. If something is wrong, do not tick it and write a remark.</p>@endif
<datalist id="remarks">@foreach($remarks as $r)<option value="{{ $r }}">@endforeach</datalist>
<form method="POST" action="{{ route('registers.save', $register) }}">@csrf<input type="hidden" name="date" value="{{ $date->toDateString() }}">
@php $both = $points->pluck('entity_id')->unique()->count() > 1; @endphp
@foreach($points->groupBy('entity_id') as $group)
<div class="card"><div class="card-header"><span data-no-translate>{{ $both ? $group->first()->entity?->name : $register->name }}</span>@if($may)<button type="button" class="btn btn-sm btn-light border" data-tick-all>Tick all</button>@endif</div>
<div class="ticks">@foreach($group as $p)
    @php $e = $entries->get($p->id); $was = old('e') ? null : $e; $ok = old('e') ? (bool) old("e.{$p->id}.ok") : $e?->status === 'ok'; $off = old('e') ? (bool) old("e.{$p->id}.off") : $e?->status === 'off'; @endphp
    <div class="tick-row {{ $e ? 'is-' . $e->status : '' }}" data-tick>
        <input type="hidden" name="e[{{ $p->id }}][had]" value="{{ $e ? 1 : 0 }}">
        <label class="tick-main"><input type="checkbox" name="e[{{ $p->id }}][ok]" value="1" @checked($ok) @disabled(!$may)><span><strong data-no-translate>{{ $p->name }}</strong><small data-no-translate>{{ $p->place }}</small></span></label>
        <div class="tick-note"><input name="e[{{ $p->id }}][note]" class="form-control" value="{{ old("e.{$p->id}.note", $e?->note) }}" maxlength="250" placeholder="Remark" aria-label="Remark: {{ $p->name }}" list="remarks" @disabled(!$may)></div>
        @if($register->fields)<div class="tick-reads">@foreach($register->fields as $f)<label title="{{ $f['label'] }}"><input inputmode="decimal" name="e[{{ $p->id }}][r][{{ $f['key'] }}]" class="form-control" value="{{ old("e.{$p->id}.r.{$f['key']}", $e?->readings[$f['key']] ?? '') }}" maxlength="30" aria-label="{{ $f['label'] }}" @disabled(!$may)><small>{{ $f['label'] }}{{ !empty($f['unit']) ? ', ' . $f['unit'] : '' }}</small></label>@endforeach</div>@endif
        <label class="tick-off"><input type="checkbox" name="e[{{ $p->id }}][off]" value="1" @checked($off) @disabled(!$may)> <span>Off today</span></label>
        @if($e?->status === 'problem')@can('pm.requests.create')<a href="{{ route('requests.create', ['subject_type' => $register->subject_type, 'subject' => $p->name, 'location' => $p->place, 'problem' => $e->note, 'entity_id' => $p->entity_id]) }}" class="btn btn-sm btn-danger tick-send">Send a repair request</a>@endcan @endif
    </div>@endforeach</div></div>
@endforeach
@if($last = $entries->sortByDesc('updated_at')->first())<p class="text-muted small"><span>Last filled by</span> <span data-no-translate>{{ $last->user?->name }}</span>, {{ $last->updated_at->format('h:i A') }}</p>@endif
@if($may)<div class="save-bar"><button class="btn btn-success btn-lg px-5">Save</button></div>@endif
</form>
@endif
@include('partials.files', ['of' => $register, 'files' => $papers, 'stage' => $date->toDateString(), 'title' => 'Papers of this day', 'type' => 'report'])
@endsection
