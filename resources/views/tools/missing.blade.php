@extends('layouts.app')
@section('title', 'Missing tools')
@section('page-title', 'Missing tools')
@section('page-actions')@if($short->isNotEmpty())@can('pm.purchase.ask')<a href="{{ route('purchases.create', array_filter(['from' => 'missing-tools', 'department_id' => $department], fn ($v) => $v !== null)) }}" class="btn btn-success"><i class="bi bi-cart-plus"></i> Ask to buy all</a>@endcan @endif @can('pm.reports.view')<a href="{{ route('reports.show', 'missing-tools') }}" class="btn btn-light border">Print</a>@endcan @endsection
@section('content')
@if($groups->count() > 1)<div class="card"><div class="card-header">Tools of every department</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Department</th><th class="text-end">Needed</th><th class="text-end">We have</th><th class="text-end">Missing</th><th class="text-end">With people</th></tr></thead><tbody>@foreach($groups as $g)<tr><td><a href="{{ route('tools.missing', ['department_id' => $g['id']]) }}">{{ $g['name'] }}</a></td><td class="text-end">{{ $g['needed'] }}</td><td class="text-end">{{ $g['have'] }}</td><td class="text-end {{ $g['short'] ? 'text-danger fw-semibold' : '' }}">{{ $g['short'] }}</td><td class="text-end">{{ $g['out'] }}</td></tr>@endforeach</tbody></table></div></div>@endif
@include('tools._departments')
@if($late->isNotEmpty())
<div class="card border-danger-subtle"><div class="card-header"><span>Not returned in time</span><span class="badge text-bg-danger">{{ $late->sum('open_qty') }}</span></div><div class="list-rows">@foreach($late as $m)
    <div class="list-row"><div class="grow"><strong>{{ $m->person }}</strong><div>{{ $m->open_qty }} <span>{{ $m->tool->label }}</span> @include('partials.company-tag', ['of' => $m->tool])</div></div><span class="text-danger fw-semibold">{{ $m->due_date->diffInDays(today()) }} {{ $m->due_date->diffInDays(today()) === 1 ? 'day' : 'days' }} late</span></div>@endforeach</div>
    <div class="card-body pt-2"><a href="{{ route('tools.index') }}">Take them back</a></div></div>
@endif
<div class="row g-3"><div class="col-lg-7"><div class="card"><div class="card-header"><span>We do not have enough</span><span class="badge text-bg-warning">{{ $short->count() }}</span></div><div class="list-rows">@forelse($short as $t)
    <div class="list-row"><div class="grow"><a href="{{ route('tools.show', $t) }}"><strong>{{ $t->label }}</strong></a> @include('partials.company-tag', ['of' => $t])<div><span>Needed {{ $t->needed_qty }}</span> · <span>we have {{ $t->owned_qty }}</span></div><small class="text-muted">@if($t->department)<span data-no-translate>{{ $t->department->name }}</span> · @endif<span>Reason:</span> <span>{{ $t->why }}</span></small></div><span class="miss"><strong>{{ $t->short }}</strong><small>missing</small></span></div>
    @empty<p class="p-3 mb-0"><i class="bi bi-check-circle text-success"></i> <span>All tools are there.</span></p>@endforelse</div></div></div>
<div class="col-lg-5"><div class="card"><div class="card-header">Why tools go missing</div><div class="card-body">
    @php $max = max(1, $reasons->max() ?? 1); @endphp
    @forelse($reasons as $why => $n)<div class="rank"><span class="rank-name">{{ $why }}</span><span class="meter"><span class="low" style="width:{{ round($n / $max * 100) }}%"></span></span><strong>{{ $n }}</strong></div>@empty<p class="mb-0 text-muted">No tool was lost or broken in the last year.</p>@endforelse
    @if($reasons->isNotEmpty())<p class="kpi-note mt-2 mb-0">Pieces in the last 12 months</p>@endif
</div></div></div></div>
@endsection
