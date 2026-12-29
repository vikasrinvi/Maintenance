{{-- How the department is doing: the last three months. Data: DashboardController::forHome() --}}
@php
$isEff = $measure === 'efficiency';
$report = fn ($name) => auth()->user()->hasPermission('pm.reports.view') ? route('reports.show', ['report' => $name, 'from' => $from, 'to' => $to] + array_filter(['department_id' => $departmentId])) : null;
@endphp
<section class="mb-4">
    <div class="part-head"><h2 class="part-title">How are we doing?</h2><span class="text-muted">Last 3 months</span><a href="{{ route('analytics') }}">All charts</a></div>
    <div class="kpis">
        @include('dashboard._kpi', ['title' => $isEff ? 'Machine efficiency' : 'Capacity used', 'value' => $now[$measure], 'was' => $old[$measure], 'unit' => '%', 'up' => 'good', 'points' => [], 'link' => $report('machine-efficiency')])
        @include('dashboard._kpi', ['title' => 'Hours lost to slow running', 'value' => $isEff ? round($now['lost']) : null, 'was' => $isEff && $old['lost'] !== null ? round($old['lost']) : null, 'unit' => ' h', 'up' => 'bad', 'points' => [], 'link' => $report('process-efficiency')])
        @include('dashboard._kpi', ['title' => 'Breakdowns', 'value' => $now['breakdowns'], 'was' => $old['breakdowns'], 'unit' => '', 'up' => 'bad', 'points' => [], 'link' => $report('breakdown-register')])
        @include('dashboard._kpi', ['title' => 'Machines stopped', 'value' => round($now['downtime']), 'was' => $old['downtime'] !== null ? round($old['downtime']) : null, 'unit' => ' h', 'up' => 'bad', 'points' => [], 'link' => $report('downtime-register')])
        @include('dashboard._kpi', ['title' => 'Maintenance cost', 'value' => $now['cost'], 'was' => $old['cost'], 'unit' => '₹', 'up' => 'bad', 'points' => [], 'link' => $report('repair-cost')])
        @include('dashboard._kpi', ['title' => 'Services done on time', 'value' => $now['pm_on_time'], 'was' => $old['pm_on_time'], 'unit' => '%', 'up' => 'good', 'points' => [], 'link' => $report('pm-compliance')])
    </div>
    <div class="row g-3 mb-3">
        <div class="col-xl-7"><div class="card h-100"><div class="card-header"><span>{{ $isEff ? 'Efficiency every week' : 'Capacity used every week' }}</span></div><div class="card-body chart-box">@if(collect($trend['now'])->filter()->isEmpty())<p class="text-muted mb-0">No machine runs in this period.</p>@else<canvas id="cTrend" role="img" aria-label="Efficiency every week"></canvas>@endif</div></div></div>
        <div class="col-xl-5"><div class="card h-100"><div class="card-header"><span>Departments</span>@if($report('x'))<a class="small" href="{{ $report('department-efficiency') }}">Full report</a>@endif</div><div class="card-body">
            @forelse($departmentRows->take(8) as $d)
            <div class="rank"><span class="rank-name" data-no-translate>{{ $d['department'] }}</span><span class="meter"><span class="{{ $isEff && $d[$measure] < $target ? 'low' : '' }}" style="width:{{ min(100, $d[$measure]) }}%"></span>@if($isEff)<i style="left:{{ min(100, $target) }}%"></i>@endif</span><strong>{{ round($d[$measure]) }}%</strong></div>
            @empty<p class="text-muted mb-0">No machine runs in this period.</p>@endforelse
            @if($isEff && $departmentRows->isNotEmpty())<p class="kpi-note mt-2 mb-0">Black line = target {{ $target + 0 }}%. Orange = below target.</p>@endif
        </div></div></div>
        <div class="col-xl-7"><div class="card h-100"><div class="card-header"><span>Breakdowns and services every month</span></div><div class="card-body chart-box"><canvas id="cMonths" role="img" aria-label="Breakdowns and services every month"></canvas></div></div></div>
        <div class="col-xl-5"><div class="card h-100"><div class="card-header"><span>Machines now</span>@can('pm.production.view')<a class="small" href="{{ route('production.index') }}">See all</a>@endcan</div><div class="card-body">
            <div class="split tall" role="img" aria-label="Machines now">@foreach(['running' => 'ok', 'ready' => 'off', 'repair' => 'problem'] as $k => $c)@if($machines[$k])<span class="s-{{ $c }}" style="flex:{{ $machines[$k] }}"></span>@endif @endforeach</div>
            <div class="split-big"><div><strong>{{ $machines['running'] }}</strong><span><i class="s-ok"></i><span>Running</span></span></div><div><strong>{{ $machines['ready'] }}</strong><span><i class="s-off"></i><span>Ready</span></span></div><div><strong>{{ $machines['repair'] }}</strong><span><i class="s-problem"></i><span>In repair</span></span></div></div>
            @if($insights)<ul class="insights plain">@foreach(array_slice($insights, 0, 3) as [$level, $text, $link])<li class="{{ $level }}"><i class="bi {{ ['good' => 'bi-arrow-up-circle-fill', 'bad' => 'bi-exclamation-circle-fill', 'warn' => 'bi-clock-fill'][$level] }}"></i>@if($link)<a href="{{ $link }}">{{ $text }}</a>@else<span>{{ $text }}</span>@endif</li>@endforeach</ul>@endif
        </div></div></div>
    </div>
    @can('pm.requests.view') @include('dashboard._pipeline') @endcan
</section>
@push('scripts')
@include('dashboard._charts')
<script>
dash.line('cTrend', @json($trend['labels']), @json($trend['now']), @json($trend['before']), {{ $isEff ? $target : 0 }});
dash.bars('cMonths', @json($months), [{ label: dash.t('Breakdowns'), data: @json($monthBreakdowns), color: '#d9730d' }, { label: dash.t('Services done'), data: @json($monthServices) }], '');
</script>
@endpush
