@extends('layouts.app')
@section('title', 'What to buy and keep')
@section('page-title', 'What to buy and keep')
@section('page-actions')<a href="{{ route('stock-advice', ['export' => 'csv']) }}" class="btn btn-light border"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a>@can('pm.purchase.ask')@if($buy->isNotEmpty() || $tools->isNotEmpty()) <a href="{{ route('purchases.create', ['from' => 'advice']) }}" class="btn btn-success"><i class="bi bi-cart-plus"></i> Ask to buy all</a>@endif @endcan @endsection
@section('content')
@php $now = $rows->where('level', 'now')->count(); $wait = $delays->firstWhere('key', 'part'); $canSee = auth()->user()->hasPermission('pm.stock.view'); $level = ['now' => ['Buy now', 'danger'], 'soon' => ['Buy soon', 'warning'], 'coming' => ['Ordered', 'info'], 'ok' => ['Enough', 'success']]; @endphp
<div class="kpis four">
    <div class="kpi"><span class="kpi-label">Parts to buy now</span><span class="kpi-value {{ $now ? 'text-danger' : '' }}">{{ $now }}</span><span class="kpi-note">They run out before new ones can come</span></div>
    <div class="kpi"><span class="kpi-label">Parts to buy soon</span><span class="kpi-value">{{ $rows->where('level', 'soon')->count() }}</span><span class="kpi-note">Only the reserve is left</span></div>
    <div class="kpi"><span class="kpi-label">Kinds of tools missing</span><span class="kpi-value">{{ $tools->count() }}</span><span class="kpi-note"><a href="{{ route('tools.missing') }}">See the tools</a></span></div>
    <div class="kpi"><span class="kpi-label">Repairs waited for parts</span><span class="kpi-value">{{ $wait ? number_format($wait['hours']) : 0 }} h</span><span class="kpi-note">In the last 6 months</span></div>
</div>

<div class="card"><div class="card-header"><span>Buy these</span>@if($buy->sum('cost') > 0)<span><span>About</span> {{ money($buy->sum('cost'), 0) }}</span>@endif</div><div class="list-rows">@forelse($buy as $r)
    <div class="list-row"><div class="grow"><strong data-no-translate>{{ $r['name'] }}</strong> <span class="badge text-bg-{{ $level[$r['level']][1] }}">{{ $level[$r['level']][0] }}</span>
        <div><span>In stock: {{ $r['stock'] + 0 }}.</span> @if($r['used'] > 0)<span>Used in a month: {{ $r['month'] }}.</span> @endif<span>New ones come in {{ $r['wait'] }} days.</span>@if($r['coming'] > 0) <span>Ordered: {{ $r['coming'] + 0 }}.</span>@endif</div>
        @if($r['left'] !== null)<small class="{{ $r['left'] <= $r['wait'] ? 'text-danger' : 'text-muted' }} d-block">{{ $r['stock'] > 0 ? 'Enough for ' . $r['left'] . ' days' : 'Nothing is left' }}</small>@endif
        @if($r['machines']->isNotEmpty())<small class="text-muted d-block"><span>For:</span> <span data-no-translate>{{ $r['machines']->take(3)->pluck('name')->join(', ') }}</span>@if($r['machines']->count() > 3) <span>and {{ $r['machines']->count() - 3 }} more</span>@endif</small>@endif</div>
        <span class="miss"><strong>{{ $r['buy'] }}</strong><small>to buy</small></span>
        @can('pm.purchase.ask')<a href="{{ route('purchases.create', ['spare_id' => $r['spare']->id, 'required_qty' => $r['buy']]) }}" class="btn btn-light border">Ask to buy</a>@endcan</div>
    @empty<p class="p-3 mb-0"><i class="bi bi-check-circle text-success"></i> <span>All parts are there. Nothing to buy now.</span></p>@endforelse</div></div>

<div class="row g-3 mb-3"><div class="col-xl-7"><div class="card h-100"><div class="card-header">Usual problems and what to keep ready</div><div class="list-rows">@forelse($problems as $p)
    <div class="list-row"><div class="grow"><strong>{{ $p['name'] }}</strong><div><span>{{ $p['times'] }} times on {{ $p['machines'] }} machines.</span>@if($p['each']) <span>About {{ $p['each'] }} hours each time.</span>@endif</div>
        @if($p['fix'])<small class="d-block text-muted"><span>Usual repair:</span> <span>{{ $p['fix'] }}</span></small>@endif
        @if($p['parts']->isNotEmpty())<small class="d-block"><span>Keep ready:</span> @foreach($p['parts'] as $x)<span class="{{ in_array($x['level'], ['now', 'soon']) ? 'text-danger fw-semibold' : '' }}" data-no-translate>{{ $x['spare']?->name }}</span>{{ $loop->last ? '' : ', ' }}@endforeach</small>@endif
        @if($p['worst']->isNotEmpty() && $p['worst'][0]['times'] > 1)<small class="d-block text-muted"><span>Mostly on:</span> @foreach($p['worst'] as $x)<a href="{{ route('assets.show', $x['asset']) }}" data-no-translate>{{ $x['asset']->name }}</a> ({{ $x['times'] }}){{ $loop->last ? '' : ', ' }}@endforeach</small>@endif</div>
        <span class="text-end"><strong>{{ number_format($p['hours']) }} h</strong><small class="d-block text-muted">stopped</small></span></div>
    @empty<p class="p-3 mb-0 text-muted">No problems written in the last year.</p>@endforelse</div></div></div>
<div class="col-xl-5"><div class="card"><div class="card-header">What repairs had to wait for</div><div class="card-body">@php $max = max(1, $delays->max('hours') ?? 1); @endphp
    @forelse($delays as $d)<div class="rank"><span class="rank-name"><span>{{ $d['reason'] }}</span>@if($d['parts']->isNotEmpty())<small class="d-block text-muted" data-no-translate>{{ $d['parts']->join(', ') }}</small>@endif</span><span class="meter"><span class="low" style="width:{{ round($d['hours'] / $max * 100) }}%"></span></span><strong>{{ number_format($d['hours']) }}&nbsp;h</strong></div>@empty<p class="mb-0 text-muted">No repair had to wait.</p>@endforelse
    <p class="kpi-note mt-2 mb-0">Hours in the last 6 months. It is counted when a technician presses "Work has to wait".</p></div></div>
@if($missing->isNotEmpty())<div class="card"><div class="card-header">Needed, but not in your parts list</div><div class="list-rows">@foreach($missing as $m)<div class="list-row"><span class="grow" data-no-translate>{{ $m['name'] }}</span><small class="text-muted">{{ $m['times'] }} times</small>@can('pm.stock.manage')<a href="{{ route('spares.create', ['name' => $m['name']]) }}" class="btn btn-sm btn-light border">Add to the list</a>@endcan</div>@endforeach</div></div>@endif</div></div>

<form method="POST" action="{{ route('stock-advice.levels') }}" class="card">@csrf
    <div class="card-header"><span>How many of every part to keep</span>@can('pm.stock.manage')<label class="small fw-normal"><input type="checkbox" class="form-check-input" data-check-all> <span>Tick all</span></label>@endcan</div>
    <div class="table-responsive"><table class="table mb-0"><thead><tr>@can('pm.stock.manage')<th>Tick</th>@endcan<th>Part</th><th class="text-end">In stock</th><th class="text-end">Used in a month</th><th class="text-end">Comes in</th><th class="text-end">Alarm now</th><th class="text-end">Keep at least</th><th>State</th></tr></thead>
    <tbody>@forelse($rows as $r)<tr>@can('pm.stock.manage')<td>@if((float) $r['spare']->reorder_level != $r['keep'] && !$r['still'])<input type="checkbox" class="form-check-input" name="parts[]" value="{{ $r['spare']->id }}" aria-label="{{ $r['name'] }}">@endif</td>@endcan<td>@if($canSee)<a href="{{ route('spares.show', $r['spare']) }}" data-no-translate>{{ $r['name'] }}</a>@else<span data-no-translate>{{ $r['name'] }}</span>@endif</td><td class="text-end">{{ $r['stock'] + 0 }} {{ $r['spare']->uom }}</td><td class="text-end">{{ $r['month'] + 0 }}</td><td class="text-end">{{ $r['wait'] }} days</td><td class="text-end text-muted">{{ $r['spare']->reorder_level + 0 }}</td><td class="text-end"><strong>{{ $r['still'] ? '-' : $r['keep'] }}</strong></td><td>@if($r['still'])<span class="badge text-bg-secondary">Not used</span>@else<span class="badge text-bg-{{ $level[$r['level']][1] }}">{{ $level[$r['level']][0] }}</span>@endif</td></tr>
    @empty<tr><td colspan="8">@include('partials.empty', ['message' => 'No spare parts in the list yet.'])</td></tr>@endforelse</tbody></table></div>
    <div class="card-body border-top">@can('pm.stock.manage')@if($change)<button class="btn btn-primary mb-2">Use "Keep at least" as the alarm for the ticked parts</button>@endif @endcan
        <p class="kpi-note mb-0">Keep at least = used per day × days until new ones come × 1.5, and never less than one machine needs at once. The use is taken from the last 6 months.</p></div>
</form>
@endsection
