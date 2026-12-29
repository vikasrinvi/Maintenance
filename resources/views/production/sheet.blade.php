@extends('layouts.app')
@section('title', 'Monthly machine sheet')
@section('page-title', 'Monthly machine sheet')
@section('back', $asset ? route('production.sheet', array_filter(['month' => $month->format('Y-m'), 'department_id' => $department, 'process_id' => $process])) : route('production.index')) @section('back-title', $asset ? 'All machines' : 'Start or stop a machine')
@php
$keep = array_filter(['month' => $month->format('Y-m'), 'department_id' => $department, 'process_id' => $process, 'asset_id' => $asset?->id]);
$link = fn ($more) => route('production.sheet', array_filter($more + $keep));
$n = fn ($v) => $v === null ? '–' : indian_number($v, floor($v) == $v ? 0 : 2);
$target = (float) setting('pm.efficiency_target', 85);
$color = fn ($e) => $e >= $target ? 'success' : ($e >= $target - 15 ? 'warning' : 'danger');
$may = auth()->user()->hasPermission('pm.production.manage');
$reasonsList = \App\Models\MachineStop::REASONS;
@endphp
@section('page-actions')<a href="{{ $link(['export' => 'csv']) }}" class="btn btn-success"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a> <button type="button" class="btn btn-light border" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>@endsection
@section('content')
<div class="day-bar"><a href="{{ $link(['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn btn-light border" aria-label="Month before"><i class="bi bi-chevron-left"></i></a><strong>{{ $month->format('F Y') }}</strong>@if($month->copy()->addMonth()->lte(now()))<a href="{{ $link(['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn btn-light border" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>@endif</div>
<form method="GET" class="run-search no-print"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
    @if(!$locked)<select name="department_id" class="form-select" aria-label="Department" onchange="this.form.process_id.value='';this.form.asset_id.value='';this.form.submit()"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" data-no-translate @selected($department === $d->id)>{{ $d->name }}</option>@endforeach</select>@endif
    <select name="process_id" class="form-select" aria-label="Process" onchange="this.form.submit()"><option value="">All processes</option>@foreach($processes as $x)<option value="{{ $x->id }}" data-no-translate @selected($process === $x->id)>{{ $x->name }}</option>@endforeach</select>
    <select name="asset_id" class="form-select" aria-label="Machine" onchange="this.form.submit()"><option value="">All machines</option>@foreach($machines as $m)<option value="{{ $m->id }}" data-no-translate @selected($asset?->id === $m->id)>{{ $m->asset_code }} - {{ $m->name }}</option>@endforeach</select>
</form>
@if($asset)
<h2 class="h5 mb-1" data-no-translate>{{ $asset->name }}</h2><p class="text-muted"><span data-no-translate>{{ collect([$asset->asset_code, $asset->department?->name])->filter()->join(' · ') }}</span> · <span>{{ $asset->capacityText() }}</span></p>
<div class="kpis four">
    <div class="kpi"><span class="kpi-label">Hours run</span><span class="kpi-value">{{ $n($total['hours']) }} h</span><span class="kpi-note">{{ $total['runs'] }} times</span></div>
    <div class="kpi"><span class="kpi-label">Hours stopped</span><span class="kpi-value">{{ $n($total['stopped']) }} h</span><span class="kpi-note">{{ $reasons->isNotEmpty() ? $reasonsList[$reasons->keys()->first()] ?? '' : '' }}</span></div>
    <div class="kpi"><span class="kpi-label">Made</span><span class="kpi-value">{{ $n($total['output']) }} {{ $total['unit'] }}</span><span class="kpi-note">@if($total['expected'])<span>It should make</span> {{ $n($total['expected']) }} {{ $total['unit'] }}@endif</span></div>
    <div class="kpi"><span class="kpi-label">Efficiency</span><span class="kpi-value">{{ $total['efficiency'] !== null ? $total['efficiency'] . '%' : '–' }}</span><span class="kpi-note">Target {{ $target + 0 }}%</span></div>
</div>
@if($may)<details class="card more no-print" @if($errors->any()) open @endif><summary class="card-body">Write a stop</summary><form method="POST" action="{{ route('production.stops.store') }}" class="card-body pt-0 row g-3">@csrf<input type="hidden" name="asset_id" value="{{ $asset->id }}">@if($process)<input type="hidden" name="process_id" value="{{ $process }}">@endif
    @include('production._stop-edit', ['s' => null, 'id' => 'new'])<div class="col-12"><button class="btn btn-primary">Save</button></div></form></details>@endif
@if($days->isEmpty())<div class="card"><div class="card-body">@include('partials.empty', ['message' => 'Nothing was written for this month.'])</div></div>@else
<div class="card">@foreach($days as $d)
    <section class="sheet-day"><div class="sheet-head"><strong>{{ $d['date']->format('d M Y') }}</strong><div class="sheet-sum"><span>Ran {{ $n($d['hours']) }} h</span>@if($d['stopped'])<span class="text-danger">Stopped {{ $n($d['stopped']) }} h</span>@endif @if($d['output'] !== null)<span>Made {{ $n($d['output']) }} {{ $d['unit'] }}</span>@endif @if($d['efficiency'] !== null)<span class="badge text-bg-{{ $color($d['efficiency']) }}">{{ $d['efficiency'] }}%</span>@endif</div></div>
        <div class="sheet-bar" aria-hidden="true">@foreach($d['lines'] as $l)@if($l['width'])<span class="b-{{ $l['type'] }} {{ $l['type'] === 'stop' && !$l['record']->isLost() ? 'night' : '' }}" style="left:{{ $l['left'] }}%;width:{{ $l['width'] }}%"></span>@endif @endforeach</div>
        <div class="sheet-scale" aria-hidden="true"><span>12 AM</span><span>6 AM</span><span>12 PM</span><span>6 PM</span><span>12 AM</span></div>
        <div class="sheet-lines">@foreach($d['lines'] as $l)@php $r = $l['record']; $stop = $l['type'] === 'stop'; @endphp
            <div class="sheet-line {{ $l['type'] }} {{ $stop && !$r->isLost() ? 'night' : '' }}">
                <strong data-no-translate>{{ $l['from'] ? ($l['before'] ? '…' : $l['from']->format('h:i A')) . ' – ' . ($l['type'] === 'running' || ($stop && !$r->ended_at) || $l['after'] ? '…' : $l['to']->format('h:i A')) : '–' }}</strong>
                <span>{{ $n($l['hours']) }} h @if(($r->clock_hours ?? null) !== null || ($stop && $r->hours !== null))<i class="bi bi-pencil-square text-muted" title="Hours written by hand"></i>@endif</span>
                @if($stop)<span class="fw-semibold {{ $r->isLost() ? 'text-danger' : '' }}">{{ $reasonsList[$r->reason] ?? '' }}</span><small data-no-translate>{{ $r->remarks }}</small><span></span>
                @else<span data-no-translate>{{ $r->process?->name }}<small class="d-block">{{ collect([$r->item_name, $r->batch_no])->filter()->join(' · ') }}</small></span>
                @if($l['type'] === 'run')<span><strong data-no-translate>{{ $r->share < 1 ? $n(round($r->output_quantity, 2)) . ' ' . $r->unit : $r->outputText() }}</strong>@if($r->expectedOutput())<small class="d-block">It should make {{ $n($r->expectedOutput()) }} {{ $r->unit }}</small>@endif</span>
                @if($r->efficiency() !== null)<span class="badge text-bg-{{ $color($r->efficiency()) }}">{{ $r->efficiency() }}%</span>@else<span></span>@endif @else<span>Running</span><span></span>@endif @endif
                @if($may && $stop && $r->ended_at)<details class="edit no-print"><summary class="btn btn-sm btn-light" aria-label="Correct"><i class="bi bi-pencil"></i></summary><form method="POST" action="{{ route('production.stops.update', $r) }}" class="row g-2 py-2">@csrf @method('PUT') @include('production._stop-edit', ['s' => $r, 'id' => 's' . $r->id . $d['date']->format('d')])<div class="col-12 d-flex gap-2"><button class="btn btn-primary">Save</button><button class="btn btn-light border text-danger" form="ds{{ $r->id }}{{ $d['date']->format('d') }}">Delete</button></div></form><form method="POST" id="ds{{ $r->id }}{{ $d['date']->format('d') }}" action="{{ route('production.stops.destroy', $r) }}" data-confirm="Delete this stop?">@csrf @method('DELETE')</form></details>
                @elseif($may && $l['type'] === 'run')<a href="{{ route('production.edit', $r->id) }}" class="btn btn-sm btn-light no-print" aria-label="Correct"><i class="bi bi-pencil"></i></a>@else<span></span>@endif
            </div>@endforeach</div>
    </section>@endforeach</div>
<div class="legend mb-3"><span><i class="b-run"></i> <span>Ran</span></span><span><i class="b-stop"></i> <span>Stopped</span></span><span><i class="b-stop night"></i> <span>Work time over</span></span></div>
@endif
<details class="help"><summary>How is efficiency worked out?</summary><p>Example: the machine can grind 500 kg in 8 hours, that is 62.5 kg in one hour. It ran 4 hours, so it should make 250 kg. It made 200 kg: 200 ÷ 250 = 80%. Stopped time does not count.</p></details>
@else
@if($rows->isEmpty())<div class="card"><div class="card-body">@include('partials.empty', ['message' => 'Nothing was written for this month.'])</div></div>@endif
@foreach($rows->groupBy('department') as $name => $group)
<div class="card"><div class="card-header"><span data-no-translate>{{ $name }}</span><span class="badge text-bg-light border">{{ $group->count() }}</span></div><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Machine</th><th>Process</th><th class="text-end">Days</th><th class="text-end">Hours run</th><th class="text-end">Hours stopped</th><th class="text-end">Made</th><th class="text-end">Should make</th><th class="text-end">Efficiency</th></tr></thead>
    <tbody>@foreach($group as $r)<tr><td><a href="{{ $link(['asset_id' => $r['asset']->id]) }}" class="fw-semibold" data-no-translate>{{ $r['asset']->name }}</a><div class="text-muted small" data-no-translate>{{ $r['asset']->asset_code }}</div></td><td data-no-translate>{{ $r['process']?->name }}</td><td class="text-end">{{ $r['days'] }}</td><td class="text-end">{{ $n(round($r['hours'], 1)) }}</td><td class="text-end {{ $r['stopped'] ? 'text-danger' : '' }}">{{ $n($r['stopped']) }}</td><td class="text-end text-nowrap">{{ $n($r['output']) }} {{ $r['unit'] }}</td><td class="text-end text-nowrap text-muted">{{ $n($r['expected']) }}</td><td class="text-end">@if($r['efficiency'] !== null)<span class="badge text-bg-{{ $color($r['efficiency']) }}">{{ $r['efficiency'] }}%</span>@else –@endif</td></tr>@endforeach</tbody></table></div></div>
@endforeach
@endif
@endsection
