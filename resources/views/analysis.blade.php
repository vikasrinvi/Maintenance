@extends('layouts.app')
@section('title', 'Analysis report')
@section('page-title', 'Analysis report')
@section('page-actions')<button type="button" class="btn btn-light border" onclick="window.print()"><i class="bi bi-printer"></i> Print or PDF</button> <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-light border"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a>@endsection
@section('content')
@php
    $svc = app(\App\Services\AnalysisService::class); $w = $r['weeks']; $b = $r['breaks']; $t = $r['time']; $icon = ['bad' => 'bi-exclamation-octagon-fill', 'warn' => 'bi-exclamation-triangle-fill', 'good' => 'bi-check-circle-fill', 'info' => 'bi-info-circle-fill'];
    $no = '<p class="text-muted mb-0">Not enough figures in this period.</p>';
    $chart = [
        'top' => $r['machines']['rows']->map(fn ($x) => [(string) str($x['asset']->name)->limit(18), $x['share'], $x['all'], $x['hours']])->values(),
        'weeks' => [$w['points']->pluck('label'), $w['points']->pluck('value'), $w['line'], $w['line']->map(fn ($x) => round($x - $w['wide'], 1)), $w['line']->map(fn ($x) => round($x + $w['wide'], 1)), $w['outside']],
        'breaks' => [$b['points']->pluck('label'), $b['points']->pluck('value'), $b['mean'], null, $b['high'], $b['points']->pluck('value')->filter(fn ($v) => $v > $b['high'])->keys()],
        'repair' => [array_column($r['repair']['bins'], 'label'), array_column($r['repair']['bins'], 'n')],
        'cost' => collect(['label', 'parts', 'labour', 'other'])->mapWithKeys(fn ($k) => [$k => array_map(fn ($m) => is_string($m[$k]) ? $m[$k] : round($m[$k]), $r['cost']['months'])]),
    ];
    $machine = fn ($a) => $a ? '<a href="' . route('assets.show', $a) . '">' . e($a->name) . '</a><small class="d-block text-muted">' . e($a->asset_code) . '</small>' : '-';
@endphp
<form method="GET" class="filter-bar d-flex flex-wrap gap-2 no-print">
    @if($locked)<span class="badge text-bg-light border align-self-center">{{ $department?->name ?? 'No department set for your account' }}</span>
    @else<select name="department_id" class="form-select w-auto" data-autosubmit aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($f['department_id'] == $d->id)>{{ $d->name }}</option>@endforeach</select>@endif
    <select name="period" class="form-select w-auto" data-period data-plain aria-label="Period">@foreach(\App\Http\Controllers\AnalysisController::PERIODS as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach<option value="custom" @selected($period === 'custom')>Choose dates…</option></select>
    <span class="d-flex gap-2" data-dates @if($period !== 'custom') hidden @endif><input type="date" name="from" value="{{ $f['from'] }}" class="form-control" aria-label="From" @disabled($period !== 'custom')><input type="date" name="to" value="{{ $f['to'] }}" class="form-control" aria-label="To" @disabled($period !== 'custom')><button class="btn btn-primary">Show</button></span>
</form>

<p class="report-head"><strong>{{ $company }}</strong>{{ $department ? ', ' . $department->name : '' }}<br>{{ show_date($f['from']) }} to {{ show_date($f['to']) }} · {{ number_format($r['sure']['runs']) }} machine runs, {{ $r['sure']['breaks'] }} breakdowns, {{ $r['sure']['jobs'] }} finished repairs</p>

<div class="card findings"><div class="card-header">What the figures say</div>
    @forelse($r['findings'] as $i => [$what, $more, $do, $kind])<div class="finding f-{{ $kind }}"><i class="bi {{ $icon[$kind] }}" aria-hidden="true"></i><div><strong>{{ $what }}</strong>@if($more) <span>{{ $more }}</span>@endif<div class="finding-do"><b>What to do:</b> {{ $do }}</div></div></div>
    @empty<p class="p-3 mb-0 text-muted">There is not enough work written in this period to say anything. Choose a longer period.</p>@endforelse</div>

<div class="kpis six">
    @include('dashboard._kpi', ['title' => 'Efficiency', 'value' => $now['efficiency'], 'was' => $old['efficiency'] ?? null, 'unit' => '%', 'up' => 'good'])
    @include('dashboard._kpi', ['title' => 'Hours run', 'value' => $now['hours'], 'was' => $old['hours'] ?? null, 'unit' => ' h', 'up' => 'good'])
    @include('dashboard._kpi', ['title' => 'Breakdowns', 'value' => $now['breakdowns'], 'was' => $old['breakdowns'] ?? null, 'unit' => '', 'up' => 'bad'])
    @include('dashboard._kpi', ['title' => 'Running hours between breakdowns', 'value' => $now['mtbf'], 'was' => $old['mtbf'] ?? null, 'unit' => ' h', 'up' => 'good'])
    @include('dashboard._kpi', ['title' => 'Usual repair time', 'value' => $now['repair'], 'was' => $old['repair'] ?? null, 'unit' => ' h', 'up' => 'bad'])
    @include('dashboard._kpi', ['title' => 'Repair and service cost', 'value' => $now['cost'], 'was' => $old['cost'] ?? null, 'unit' => '₹', 'up' => 'bad'])
</div>

<section class="card"><div class="card-header"><span>1. Where the machine hours go</span><span>{{ number_format($t['total']) }} h</span></div><div class="card-body">
    @forelse($t['rows'] as $x)<div class="rank"><span class="rank-name">{{ $x['name'] }}</span><span class="meter"><span class="{{ $x['key'] === 'good' ? '' : ($x['avoidable'] ? 'low' : 'grey') }}" style="width:{{ $x['share'] }}%"></span></span><strong>{{ $x['share'] }}% <small class="text-muted fw-normal">{{ number_format($x['hours']) }} h</small></strong></div>@empty{!! $no !!}@endforelse
    <p class="kpi-note mt-2 mb-0">Green: useful work. Orange: can be avoided, {{ number_format($t['avoidable']) }} hours. Grey: part of the normal day.</p></div></section>

<section class="card"><div class="card-header">2. Machines with the most lost hours</div><div class="card-body">
    @if($r['machines']['rows']->isEmpty()){!! $no !!}@else
    <p>{{ $r['machines']['few'] }} of {{ $r['machines']['count'] }} machines make up 80% of the {{ number_format($r['machines']['total']) }} lost hours. Lost = stopped for a reason that can be avoided, or ran too slow.</p>
    <div class="chart-box"><canvas id="aPareto" role="img" aria-label="Share of every machine in the lost hours, and added up"></canvas></div>
    <div class="table-responsive mt-3"><table class="table mb-0"><thead><tr><th>Machine</th><th class="text-end">Lost hours</th><th class="text-end">Stopped</th><th class="text-end">Too slow</th><th class="text-end">Efficiency</th><th class="text-end">Added up</th><th>Main reason</th></tr></thead><tbody>@foreach($r['machines']['rows']->take(10) as $x)<tr><td>{!! $machine($x['asset']) !!}</td><td class="text-end"><strong>{{ number_format($x['hours']) }}</strong></td><td class="text-end">{{ number_format($x['stopped']) }}</td><td class="text-end">{{ number_format($x['slow']) }}</td><td class="text-end">{{ $x['efficiency'] === null ? '-' : $x['efficiency'] . '%' }}</td><td class="text-end">{{ $x['all'] }}%</td><td>{{ $x['why'] }}</td></tr>@endforeach</tbody></table></div>@endif</div></section>

<div class="row g-3 mb-3"><div class="col-xl-6"><section class="card h-100"><div class="card-header">3. Efficiency by week</div><div class="card-body">
    @if($w['points']->count() < 4){!! $no !!}@else<div class="chart-box"><canvas id="aWeeks" role="img" aria-label="Efficiency by week with its normal range"></canvas></div>
    <p class="mt-2 mb-0">The average is {{ $w['mean'] }}%.@if($w['trend']['clear'] ?? false) It {{ $w['trend']['slope'] > 0 ? 'goes up' : 'goes down' }} by about {{ round(abs($w['trend']['slope']) * 4.3, 1) }} points a month.@endif Up to {{ $w['wide'] }} points above or below the line is normal. @if(count($w['outside'])){{ count($w['outside']) }} {{ count($w['outside']) === 1 ? 'week was' : 'weeks were' }} outside of that, marked orange. Something special happened there.@else No week was outside of it.@endif</p>@endif</div></section></div>
<div class="col-xl-6"><section class="card h-100"><div class="card-header">4. Breakdowns by week</div><div class="card-body">
    @if($b['points']->count() < 4){!! $no !!}@else<div class="chart-box"><canvas id="aBreaks" role="img" aria-label="Breakdowns by week"></canvas></div>
    <p class="mt-2 mb-0">About {{ $b['mean'] }} a week. More than {{ floor($b['high']) }} in one week would be unusual.@if($b['next'] !== null) Next 4 weeks: about <strong>{{ $b['next'] }}</strong>, most likely between {{ $b['from'] }} and {{ $b['to'] }}.@endif</p>@endif</div></section></div></div>

<section class="card"><div class="card-header">5. Usual problems</div>@if($r['problems']->isEmpty())<div class="card-body">{!! $no !!}</div>@else<div class="table-responsive"><table class="table mb-0"><thead><tr><th>Problem</th><th class="text-end">Times</th><th class="text-end">Machines</th><th class="text-end">Hours stopped</th><th class="text-end">Cost</th><th>Usual repair</th><th>Keep ready</th></tr></thead><tbody>@foreach($r['problems'] as $p)<tr><td><strong>{{ $p['name'] }}</strong></td><td class="text-end">{{ $p['times'] }}</td><td class="text-end">{{ $p['machines'] }}</td><td class="text-end">{{ number_format($p['hours']) }}</td><td class="text-end text-nowrap">{{ money($p['cost'], 0) }}</td><td>{{ $p['fix'] ?? '-' }}</td><td>{{ $p['parts']->pluck('spare.name')->filter()->join(', ') ?: '-' }}</td></tr>@endforeach</tbody></table></div>@endif</section>

<section class="card"><div class="card-header">6. Machines that break down again and again</div>@if($r['reliability']->isEmpty())<div class="card-body"><p class="text-muted mb-0">No machine broke down three times or more in this period.</p></div>@else<div class="table-responsive"><table class="table mb-0"><thead><tr><th>Machine</th><th class="text-end">Breakdowns</th><th class="text-end">About every</th><th class="text-end">Running hours between</th><th class="text-end">Hours per repair</th><th class="text-end">Cost</th><th class="text-end">Chance in 30 days</th><th>Usual problem</th></tr></thead><tbody>@foreach($r['reliability'] as $x)<tr><td>{!! $machine($x['asset']) !!}</td><td class="text-end">{{ $x['times'] }}</td><td class="text-end">{{ $x['every'] }} days</td><td class="text-end">{{ $x['mtbf'] === null ? '-' : number_format($x['mtbf']) }}</td><td class="text-end">{{ $x['repair'] }}</td><td class="text-end text-nowrap">{{ money($x['cost'], 0) }}</td><td class="text-end"><strong class="{{ $x['chance'] >= 70 ? 'text-danger' : '' }}">{{ $x['chance'] }}%</strong></td><td>{{ $x['problem'] }}</td></tr>@endforeach</tbody></table></div><div class="card-body pt-2"><p class="kpi-note mb-0">The chance assumes that breakdowns go on as often as in this period. After a big repair it is lower.</p></div>@endif</section>

<div class="row g-3 mb-3"><div class="col-xl-6"><section class="card h-100"><div class="card-header">7. How long a repair takes</div><div class="card-body">
    @if($r['repair']['count'] < 5){!! $no !!}@else<div class="chart-box short"><canvas id="aRepair" role="img" aria-label="Repairs by hours stopped"></canvas></div>
    <p class="mt-2 mb-0">Half of the {{ $r['repair']['count'] }} repairs take up to {{ $r['repair']['half'] }} hours, 9 of 10 up to {{ $r['repair']['most'] }} hours. The longest fifth makes up {{ $r['repair']['long'] }}% of all stopped hours.</p>@endif</div></section></div>
<div class="col-xl-6"><section class="card h-100"><div class="card-header">Where requests wait</div><div class="card-body">
    @php $max = max(.1, $r['steps']['rows']->max('half') ?? 1); @endphp
    @forelse($r['steps']['rows'] as $x)<div class="rank"><span class="rank-name">{{ $x['name'] }}</span><span class="meter"><span class="{{ $x['key'] === 'repair' ? '' : 'low' }}" style="width:{{ max(1, round($x['half'] / $max * 100)) }}%"></span></span><strong class="text-end">{{ $svc->hours($x['half']) }}<small class="d-block text-muted fw-normal">up to {{ $svc->hours($x['most']) }}</small></strong></div>@empty{!! $no !!}@endforelse
    @if($r['steps']['rows']->isNotEmpty())<p class="kpi-note mt-2">Usual time of a step in {{ $r['steps']['count'] }} finished requests; "up to" holds for 9 of 10. Nights are counted too.</p>@endif
    @if($r['waits']->isNotEmpty())<p class="mb-0"><strong>Repairs had to wait for:</strong> {{ $r['waits']->map(fn ($x) => mb_strtolower($x['reason']) . ' ' . number_format($x['hours']) . ' h (' . $x['times'] . '×)')->join(', ') }}.</p>@endif</div></section></div></div>

<section class="card"><div class="card-header"><span>8. Hours that can be won</span>@if($r['processes']->isNotEmpty())<span>{{ number_format($r['processes']->sum('win')) }} h</span>@endif</div>@if($r['processes']->isEmpty())<div class="card-body">{!! $no !!}</div>@else<div class="card-body pb-0"><p class="mb-2">The same work on the same machine does not always run equally fast. This is what you win if the slow runs only reach the usual speed.</p></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Process</th><th>Machine</th><th class="text-end">Runs</th><th class="text-end">Slow run</th><th class="text-end">Usual</th><th class="text-end">Good run</th><th class="text-end">Hours to win</th></tr></thead><tbody>@foreach($r['processes'] as $x)<tr><td>{{ $x['process']?->name }}</td><td>{!! $machine($x['asset']) !!}</td><td class="text-end">{{ $x['runs'] }}</td><td class="text-end">{{ $x['low'] }}%</td><td class="text-end">{{ $x['half'] }}%</td><td class="text-end">{{ $x['high'] }}%</td><td class="text-end"><strong>{{ $x['win'] }}</strong></td></tr>@endforeach</tbody></table></div>@endif</section>

<section class="card"><div class="card-header"><span>9. Cost of repairs and services</span><span>{{ money($r['cost']['total'], 0) }}</span></div><div class="card-body">@if(!$r['cost']['total']){!! $no !!}@else<div class="row g-3"><div class="col-lg-7"><div class="chart-box"><canvas id="aCost" role="img" aria-label="Cost by month: parts, labour, supplier and other"></canvas></div></div><div class="col-lg-5"><p class="mb-2">Parts {{ money($r['cost']['parts'], 0) }}, labour {{ money($r['cost']['labour'], 0) }}, supplier and other {{ money($r['cost']['other'], 0) }}.@if($r['cost']['five'] !== null) The first five machines take {{ $r['cost']['five'] }}%.@endif</p>@foreach($r['cost']['top'] as $x)<div class="d-flex justify-content-between gap-2 border-top py-2"><span>{!! $machine($x['asset']) !!}</span><span class="text-end text-nowrap">{{ money($x['cost'], 0) }}<small class="d-block text-muted">{{ $x['jobs'] }} jobs</small></span></div>@endforeach</div></div>@endif</div></section>

<section class="card"><div class="card-header">10. When machines stop</div>@if(!$r['when']['total'])<div class="card-body">{!! $no !!}</div>@else<div class="table-responsive"><table class="heat no-stack"><thead><tr><th>Lost hours</th>@foreach($r['when']['times'] as $h)<th>{{ $h }}:00</th>@endforeach</tr></thead><tbody>@foreach(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d => $day)@if(!empty($r['when']['grid'][$d]))<tr><th>{{ $day }}</th>@foreach($r['when']['times'] as $h)@php $v = $r['when']['grid'][$d][$h] ?? 0; $p = $v / $r['when']['max']; @endphp<td style="background:rgba(217,115,13,{{ round(.05 + $p * .6, 2) }})">{{ $v ? number_format($v) : '' }}</td>@endforeach</tr>@endif @endforeach</tbody></table></div><div class="card-body pt-0"><p class="kpi-note mb-0">By the time at which the stop began. Lunch and cleaning are left out.</p></div>@endif</section>

<section class="card"><div class="card-header">11. Departments</div>@if($r['departments']->isEmpty())<div class="card-body">{!! $no !!}</div>@else<div class="table-responsive"><table class="table mb-0"><thead><tr><th>Department</th><th class="text-end">Machines</th><th class="text-end">Hours run</th><th class="text-end">Efficiency</th><th class="text-end">Hours too slow</th><th class="text-end">Breakdowns</th><th class="text-end">Repair cost</th></tr></thead><tbody>@foreach($r['departments'] as $x)<tr><td>{{ $x['name'] }}</td><td class="text-end">{{ $x['machines'] }}</td><td class="text-end">{{ number_format($x['hours']) }}</td><td class="text-end {{ $x['efficiency'] !== null && $x['efficiency'] < $target ? 'text-danger' : '' }}">{{ $x['efficiency'] === null ? '-' : $x['efficiency'] . '%' }}</td><td class="text-end">{{ number_format($x['lost']) }}</td><td class="text-end">{{ $x['breaks'] }}</td><td class="text-end text-nowrap">{{ money($x['cost'], 0) }}</td></tr>@endforeach</tbody></table></div><div class="card-body pt-2"><p class="kpi-note mb-0">Departments do different work, so compare each one with itself over time, not with the others.</p></div>@endif</section>

@php $v = $r['service']; @endphp
@if($v['with']['rate'] !== null && $v['without']['rate'] !== null)<section class="card"><div class="card-header">12. Does the service help?</div><div class="card-body"><p class="mb-0">{{ $v['with']['machines'] }} machines with a service plan had {{ $v['with']['breaks'] }} breakdowns, that is <strong>{{ $v['with']['rate'] }}</strong> in 1,000 running hours. {{ $v['without']['machines'] }} machines without one had {{ $v['without']['breaks'] }}, that is <strong>{{ $v['without']['rate'] }}</strong>. {{ $v['clear'] ? 'The difference is bigger than chance.' : 'The difference is small enough to be chance, so nothing can be said from it yet.' }}</p></div></section>@endif

<section class="card"><div class="card-header">How far can you trust this report?</div><div class="card-body">@forelse($r['sure']['notes'] as [$a, $c])<p class="mb-2"><strong>{{ $a }}</strong> {{ $c }}</p>@empty<p class="mb-2">The records of this period are complete.</p>@endforelse
    <p class="kpi-note mb-0">A change is only called a trend when it is clearly bigger than the normal ups and downs. Normal range: average ± 2.66 × the average step from week to week. "Usual" is the value in the middle, so one very long repair does not change it.</p></div></section>
@endsection
@push('scripts')
@include('dashboard._charts')
<script>
(function () {
    if (!window.Chart) return;
    var c = dash.colors, grid = '#eef0f4', grey = '#94a3b8', el = function (id) { return document.getElementById(id); };
    var x = { grid: { display: false }, ticks: { maxRotation: 0, maxTicksLimit: 9 } }, legend = { display: true, position: 'top', align: 'end', labels: { boxWidth: 12, boxHeight: 3, padding: 12 } };
    var D = @json($chart), P = D.top;
    if (el('aPareto')) new Chart(el('aPareto'), { data: { labels: P.map(function (p) { return p[0]; }), datasets: [
        { type: 'line', label: 'Added up', data: P.map(function (p) { return p[2]; }), borderColor: grey, backgroundColor: grey, borderWidth: 2, pointRadius: 3, order: 0 },
        { type: 'bar', label: 'Share of the lost hours', data: P.map(function (p) { return p[1]; }), backgroundColor: c.orange, borderRadius: 3, maxBarThickness: 26, order: 1 }] },
        options: { interaction: { mode: 'index', intersect: false }, plugins: { legend: legend, tooltip: { callbacks: { label: function (i) { return i.dataset.label + ': ' + i.formattedValue + '%' + (i.datasetIndex ? ' (' + P[i.dataIndex][3] + ' h)' : ''); } } } },
            scales: { y: { beginAtZero: true, grid: { color: grid }, ticks: { callback: function (v) { return v + '%'; } } }, x: { grid: { display: false }, ticks: { maxRotation: 60, autoSkip: false, font: { size: 11 } } } } } });
    var flat = function (n, v) { return Array.isArray(v) ? v : Array(n).fill(v); };
    function control(id, labels, data, mean, low, high, out, unit, bars) {
        if (!el(id)) return; var n = labels.length, sets = [
            { type: bars ? 'bar' : 'line', label: bars ? 'Breakdowns' : 'Efficiency', data: data, borderColor: c.green, backgroundColor: data.map(function (v, i) { return out.indexOf(i) >= 0 ? c.orange : c.green; }), pointBackgroundColor: data.map(function (v, i) { return out.indexOf(i) >= 0 ? c.orange : c.green; }), borderWidth: bars ? 0 : 2, pointRadius: data.map(function (v, i) { return out.indexOf(i) >= 0 ? 6 : 3; }), borderRadius: 3, maxBarThickness: 22, order: 1 },
            { type: 'line', label: 'Average', data: flat(n, mean), borderColor: '#626976', borderWidth: 1.5, pointRadius: 0, order: 0 }, { type: 'line', label: bars ? 'Unusual above' : 'Normal range', data: flat(n, high), borderColor: grey, borderDash: [4, 4], borderWidth: 1.5, pointRadius: 0, order: 0 }];
        if (low !== null) sets.push({ type: 'line', label: '', data: flat(n, low), borderColor: grey, borderDash: [4, 4], borderWidth: 1.5, pointRadius: 0, order: 0 });
        new Chart(el(id), { data: { labels: labels, datasets: sets }, options: { interaction: { mode: 'index', intersect: false }, plugins: { legend: { display: true, position: 'top', align: 'end', labels: { boxWidth: 12, boxHeight: 3, filter: function (i) { return i.text; } } }, tooltip: { filter: function (i) { return i.dataset.label; }, callbacks: { label: function (i) { return i.dataset.label + ': ' + i.formattedValue + unit; } } } }, scales: { y: { beginAtZero: !!bars, grace: '8%', grid: { color: grid }, ticks: { maxTicksLimit: 6, callback: function (v) { return v + unit; } } }, x: x } } });
    }
    if (D.weeks[0].length >= 4) control('aWeeks', D.weeks[0], D.weeks[1], D.weeks[2], D.weeks[3], D.weeks[4], D.weeks[5], '%', false);
    if (D.breaks[0].length >= 4) control('aBreaks', D.breaks[0], D.breaks[1], D.breaks[2], D.breaks[3], D.breaks[4], D.breaks[5], '', true);
    dash.bars('aRepair', D.repair[0], [{ data: D.repair[1] }], ' repairs');
    dash.stack('aCost', D.cost.label, [{ label: 'Parts', data: D.cost.parts, color: c.green }, { label: 'Labour', data: D.cost.labour, color: c.blue }, { label: 'Supplier and other', data: D.cost.other, color: c.orange }]);
    // Charts get the width of the paper
    window.addEventListener('beforeprint', function () { Object.values(Chart.instances).forEach(function (i) { var w = i.canvas.closest('.col-lg-7') ? 380 : 690; i.resize(w, 230); }); });
    window.addEventListener('afterprint', function () { Object.values(Chart.instances).forEach(function (i) { i.resize(); }); });
})();
</script>
@endpush
