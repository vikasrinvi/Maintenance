{{-- The next 30 days. Data: PlanningService --}}
@php $kinds = \App\Services\PlanningService::KINDS; $late = $items->where('late', true)->count(); @endphp
<section class="mb-4">
    <div class="part-head"><h2 class="part-title">Future planning</h2><span class="text-muted">Next 30 days</span><a href="{{ route('planning') }}">Full plan</a></div>
    <div class="row g-3">
        <div class="col-xl-5"><div class="card h-100"><div class="card-header"><span>Work in the coming weeks</span></div><div class="card-body">
            <div class="chart-box short"><canvas id="cWeeks" role="img" aria-label="Work in the coming weeks"></canvas></div>
            <div class="plan-sums"><div><strong>{{ $items->count() }}</strong><span>Planned work</span></div><div class="{{ $late ? 'text-danger' : '' }}"><strong>{{ $late }}</strong><span>Already late</span></div><div><strong>{{ setting('pm.currency_symbol', '₹') }} {{ money_short($costs['planned'] + $costs['repairs']) }}</strong><span>Expected cost</span></div></div>
        </div></div></div>
        <div class="col-xl-4"><div class="card h-100"><div class="card-header"><span>Coming next</span></div><div class="list-rows">@forelse($items->where('late', false)->take(6) as $i)<a href="{{ $i['url'] }}" class="list-row plan-row"><i class="bi {{ $kinds[$i['kind']][1] }}"></i><span class="grow"><strong data-no-translate>{{ $i['title'] }}</strong><small class="d-block text-muted">{{ $kinds[$i['kind']][0] }}</small></span><span class="text-nowrap">{{ $i['date']->isToday() ? 'Today' : $i['date']->format('d M') }}</span></a>@empty<p class="p-3 mb-0 text-muted">Nothing planned.</p>@endforelse</div></div></div>
        <div class="col-xl-3"><div class="card h-100"><div class="card-header"><span>Be ready for</span></div><div class="list-rows">
            @foreach($risks->take(3) as $r)<a href="{{ route('assets.show', $r['asset']) }}" class="list-row plan-row"><i class="bi bi-exclamation-triangle text-danger"></i><span class="grow"><strong data-no-translate>{{ $r['asset']->name }}</strong><small class="d-block text-muted">May stop again</small></span><span class="text-nowrap">{{ $r['next']->isToday() ? 'Now' : $r['next']->format('d M') }}</span></a>@endforeach
            @foreach($parts->take(3) as $p)<a href="{{ route('planning') }}" class="list-row plan-row"><i class="bi bi-box-seam"></i><span class="grow"><strong data-no-translate>{{ $p['spare']->name }}</strong><small class="d-block text-muted">{{ $p['left'] !== null ? 'Enough for ' . $p['left'] . ' days' : 'Low in the store' }}</small></span><span class="text-nowrap">Buy {{ $p['order'] }}</span></a>@endforeach
            @if($risks->isEmpty() && $parts->isEmpty())<p class="p-3 mb-0 text-muted">Nothing to worry about.</p>@endif
        </div></div></div>
    </div>
</section>
@push('scripts')
<script>dash.stack('cWeeks', @json(array_column($weeks, 'label')).map(dash.t), [{ label: dash.t('Service and repair'), data: @json(array_column($weeks, 'service')) }, { label: dash.t('Other'), data: @json(array_column($weeks, 'other')), color: '#206bc4' }]);</script>
@endpush
