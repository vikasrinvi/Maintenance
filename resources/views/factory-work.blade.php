@extends('layouts.app')
@section('title', 'Work of the factory')
@section('page-title', 'Work of the factory')
@section('page-actions')@unless($empty)<a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-light border"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a>@endunless @endsection
@section('content')
@if($empty)
@include('partials.empty', ['message' => 'No production from the ERP yet. It comes with: php artisan erp:sync'])
@else
@php $amount = fn ($a) => collect($a)->filter(fn ($v) => $v >= 1)->map(fn ($v, $u) => number_format($v) . ' ' . $u)->join(', '); $new = $only->where('high', false); $mark = auth()->user()->hasPermission('pm.assets.edit') && $new->isNotEmpty(); $top = max(1, $busy->max('batches') ?? 1); @endphp
<p class="lead-note"><span>Real figures from the ERP, last 12 months.</span> <span>Last entry on {{ show_date($quality['last']) }}.</span></p>
@unless($locked)<form method="GET" class="filter-bar"><select name="department_id" class="form-select w-auto" data-autosubmit aria-label="Department"><option value="">All departments</option>@foreach($departments as $x)<option value="{{ $x->id }}" @selected($department == $x->id)>{{ $x->name }}</option>@endforeach</select></form>@endunless
<div class="kpis four">
    <div class="kpi"><span class="kpi-label">Machines nothing can replace</span><span class="kpi-value {{ $only->isNotEmpty() ? 'text-danger' : '' }}">{{ $only->count() }}</span><span class="kpi-note">If one stops, its work stops</span></div>
    <div class="kpi"><span class="kpi-label">Of them without a service plan</span><span class="kpi-value {{ $only->where('service', false)->isNotEmpty() ? 'text-danger' : '' }}">{{ $only->where('service', false)->count() }}</span><span class="kpi-note">Make a plan for these first</span></div>
    <div class="kpi"><span class="kpi-label">Jobs in the last 12 months</span><span class="kpi-value">{{ number_format($months->sum('n')) }}</span><span class="kpi-note">{{ number_format($quality['entries']) }} entries</span></div>
    <div class="kpi"><span class="kpi-label">Steps to do now</span><span class="kpi-value">{{ number_format($waiting->sum('jobs')) }}</span><span class="kpi-note">Of jobs of the last 30 days</span></div>
</div>

<form method="POST" action="{{ route('factory-work.important') }}" class="card">@csrf
    <div class="card-header"><span>Machines nothing can replace</span>@if($mark)<label class="small fw-normal"><input type="checkbox" class="form-check-input" data-check-all data-show-more> <span>Tick all</span></label>@endif</div>
    <div class="table-responsive"><table class="table mb-0"><thead><tr>@if($mark)<th>Tick</th>@endif<th>Machine</th><th>Only machine for</th><th class="text-end">Entries</th><th class="text-end">Breakdowns</th><th>Service plan</th><th>Important</th></tr></thead>
    <tbody>@forelse($only as $r)<tr @if($loop->index >= 12) hidden data-more @endif>@if($mark)<td>@unless($r['high'])<input type="checkbox" class="form-check-input" name="machines[]" value="{{ $r['asset']->id }}" aria-label="{{ $r['asset']->name }}">@endunless</td>@endif<td><a href="{{ route('assets.show', $r['asset']) }}" data-no-translate>{{ $r['asset']->name }}</a><small class="d-block text-muted" data-no-translate>{{ $r['asset']->asset_code }}</small></td><td data-no-translate>{{ implode(', ', $r['processes']) }}</td><td class="text-end">{{ number_format($r['batches']) }}</td><td class="text-end">{{ $r['breakdowns'] }}</td><td>@if($r['service'])<span class="badge text-bg-success">Yes</span>@else<span class="badge text-bg-danger">No</span> @can('pm.pm.manage')<a href="{{ route('pm.plans.create', ['asset_id' => $r['asset']->id]) }}">Make one</a>@endcan @endif</td><td>@if($r['high'])<span class="badge text-bg-success">Yes</span>@else<span class="text-muted">No</span>@endif</td></tr>
    @empty<tr><td colspan="7"><p class="p-3 mb-0 text-muted">Every process has at least two machines.</p></td></tr>@endforelse</tbody></table></div>
    @if($only->isNotEmpty())<div class="card-body border-top">@if($only->count() > 12)<button type="button" class="btn btn-light border mb-2" data-show-more>Show all {{ $only->count() }}</button> @endif @if($mark)<button class="btn btn-primary mb-2">Mark the ticked machines as important</button>@endif<p class="kpi-note mb-0">Keep the spare parts of these machines in the store and do their service on time.</p></div>@endif
</form>

<div class="row g-3 mb-3"><div class="col-xl-6"><div class="card h-100"><div class="card-header">Steps to do now</div><div class="list-rows">@forelse($waiting->take(12) as $r)
    <div class="list-row"><div class="grow"><strong data-no-translate>{{ $r['process']->name }}</strong><small class="d-block text-muted" data-no-translate>{{ $r['process']->department?->name }}</small><small class="{{ $r['free'] ? 'text-muted' : 'text-danger fw-semibold' }} d-block">{{ $r['free'] ? $r['free'] . ' of ' . $r['machines'] . ' machines are free' : 'No machine is free' }}</small></div><span class="text-end"><strong>{{ $r['jobs'] }}</strong><small class="d-block text-muted">jobs</small></span></div>
    @empty<p class="p-3 mb-0 text-muted">No job is waiting.</p>@endforelse</div></div></div>
<div class="col-xl-6"><div class="card h-100"><div class="card-header">Machines with the most work</div><div class="card-body">@foreach($busy->take(12) as $r)<div class="rank"><span class="rank-name"><a href="{{ route('assets.show', $r['asset']) }}" data-no-translate>{{ $r['asset']->name }}</a><small class="d-block text-muted" data-no-translate>{{ $amount($r['amount']) }}</small></span><span class="meter"><span style="width:{{ round($r['batches'] / $top * 100) }}%"></span></span><strong>{{ $r['sure'] ? '' : '~' }}{{ number_format($r['batches']) }}</strong></div>@endforeach
    <p class="kpi-note mt-2 mb-0">Entries in 12 months. "~" means: the ERP names several machines for the step, so the work is shared equally between them.</p></div></div></div></div>

<div class="row g-3 mb-3"><div class="col-xl-7"><div class="card h-100"><div class="card-header">Jobs per month</div><div class="card-body"><div class="chart-box"><canvas id="fwMonths" role="img" aria-label="Jobs per month"></canvas></div></div></div></div>
<div class="col-xl-5"><div class="card h-100"><div class="card-header">Made most</div><div class="card-body">@foreach($products as $p)<div class="d-flex justify-content-between border-bottom py-2"><span data-no-translate>{{ $p->name }}</span><span><strong>{{ number_format($p->jobs) }}</strong> <span class="text-muted">jobs</span></span></div>@endforeach</div></div></div></div>

<div class="card"><div class="card-header">Where material is lost</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Process</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Usual</th><th class="text-end">Entries below usual</th><th class="text-end">Lost more than usual</th></tr></thead>
    <tbody>@forelse($loss['rows']->where('extra', '>=', 1)->take(12) as $r)<tr><td data-no-translate>{{ $r['process']->name }}</td><td class="text-end">{{ number_format($r['in']) }} {{ $r['unit'] }}</td><td class="text-end">{{ number_format($r['out']) }} {{ $r['unit'] }}</td><td class="text-end">{{ $r['usual'] }}%</td><td class="text-end">{{ $r['bad'] }} / {{ $r['entries'] }}</td><td class="text-end"><strong>{{ number_format($r['extra']) }} {{ $r['unit'] }}</strong></td></tr>
    @empty<tr><td colspan="6"><p class="p-3 mb-0 text-muted">Nothing is lost more than usual.</p></td></tr>@endforelse</tbody></table></div>
    <div class="card-body border-top"><p class="kpi-note mb-0">Usual = what normally comes out of 100 that go in. Drying and filtering always lose something; counted here are only entries more than 5 points below the usual.</p></div></div>

@if($delays->isNotEmpty())<div class="card"><div class="card-header">Delays that were written down</div><div class="list-rows">@foreach($delays as $x)<div class="list-row"><div class="grow"><strong data-no-translate>{{ $x->delay_reason }}</strong><small class="d-block text-muted" data-no-translate>{{ $x->process?->name }}</small></div><span class="text-muted">{{ show_date($x->started_at) }}</span></div>@endforeach</div></div>@endif

<div class="card"><div class="card-header">What to write better in the ERP</div><div class="card-body">
    <p><strong>{{ $quality['quick'] }}% of the entries are started and finished in the same minute.</strong> <span>So the ERP does not know how long a machine ran. Use "Start or stop a machine" here for that.</span></p>
    <p><strong>For {{ $quality['unsure'] }}% of the entries the ERP does not say which machine did the work.</strong> <span>It only names all machines that can do it.</span></p>
    @if($quality['old'])<p><strong>{{ number_format($quality['old']) }} jobs older than 30 days still have open steps.</strong> <span>Most likely they were forgotten.</span></p>@endif
    @if($loss['odd'])<details class="more"><summary>{{ $loss['odd'] }} entries look like typing mistakes</summary><div class="table-responsive mt-2"><table class="table mb-0"><thead><tr><th>Date</th><th>Entry</th><th>Process</th><th>Product</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Usual</th></tr></thead><tbody>@foreach($loss['entries'] as $x)@php $e = $x['entry']; @endphp<tr><td>{{ show_date($e->started_at) }}</td><td data-no-translate>{{ $e->entry_no }}</td><td data-no-translate>{{ $e->process?->name }}</td><td data-no-translate>{{ $e->product?->name ?? '-' }}</td><td class="text-end">{{ $e->input + 0 }} {{ $e->unit }}</td><td class="text-end">{{ $e->output + 0 }} {{ $e->unit }}</td><td class="text-end">{{ $x['usual'] }}%</td></tr>@endforeach</tbody></table></div></details>@endif
</div></div>
@endif
@endsection
@unless($empty)@push('scripts')
@include('dashboard._charts')
<script>@php $m = [$months->pluck('label'), $months->pluck('n')]; @endphp
(function () { if (!window.Chart) return; var m = @json($m); dash.bars('fwMonths', m[0], [{ data: m[1] }], ' jobs'); })();
</script>
@endpush @endunless
