@extends('layouts.app')
@section('title', 'What machines need')
@section('page-title', 'What machines need')
@section('content')
<p class="lead-note"><strong>{{ $rows->total() }}</strong> <span>of {{ $total }} machines need something.</span> @if($urgent)<strong class="text-danger">{{ $urgent }}</strong> <span>are urgent.</span>@endif</p>
@if(!$locked)<form method="GET" class="mb-3">@include('partials.keep-dates')<select name="department_id" class="form-select w-auto" data-autosubmit aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($department == $d->id)>{{ $d->name }}</option>@endforeach</select></form>@endif
@forelse($rows as $r)
<article class="card need"><div class="card-body"><div class="need-head"><div class="grow"><a href="{{ route('assets.show', $r['asset']) }}"><strong>{{ $r['asset']->name }}</strong></a><small class="d-block text-muted">{{ $r['asset']->asset_code }} · {{ $r['asset']->department?->name }}</small></div>
    @if($r['efficiency'] !== null)<div class="need-eff"><strong class="{{ $r['efficiency'] < 70 ? 'text-danger' : '' }}">{{ round($r['efficiency']) }}%</strong><small>efficiency</small></div>@endif</div>
    <ul>@foreach($r['needs'] as [$level, $text, $do])<li class="{{ $level }}"><i class="bi {{ ['bad' => 'bi-exclamation-circle-fill', 'warn' => 'bi-exclamation-triangle-fill', 'info' => 'bi-tools'][$level] }}"></i><span>{{ $text }}</span>@if($do && auth()->user()->hasPermission($do[3]))<a href="{{ route($do[1], $do[2]) }}">{{ $do[0] }}</a>@endif</li>@endforeach</ul>
    @if(!collect($r['needs'])->contains(fn ($n) => str_starts_with($n[1], 'Repair is going on')))@can('pm.requests.create')<a href="{{ route('requests.create', ['asset_id' => $r['asset']->id]) }}" class="btn btn-light border btn-sm">Report a problem</a>@endcan @endif
</div></article>
@empty<div class="card"><div class="card-body text-center py-4"><i class="bi bi-check-circle big-icon text-success"></i><p class="mb-0">All machines are fine.</p></div></div>@endforelse
{{ $rows->links() }}
@endsection
