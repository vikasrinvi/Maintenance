{{-- The few things people do every day, one tap away --}}
@php $does = array_filter([
    ['Raise a request', 'Something needs repair', 'bi-plus-circle', 'pm.requests.create', route('requests.create')],
    ['Start a machine', 'Process start / stop', 'bi-play-circle', 'pm.production.manage', route('production.index')],
    ['Work orders', 'Jobs to be done', 'bi-tools', 'pm.workorders.view', route('work-orders.index', ['open' => 1])],
    ['Reports', 'Excel and PDF', 'bi-file-earmark-bar-graph', 'pm.reports.view', route('reports.index')],
], fn ($d) => auth()->user()->hasPermission($d[3])); @endphp
@if($does)
<div class="shortcuts">
    @foreach($does as [$title, $note, $icon, , $url])<a href="{{ $url }}" class="shortcut"><i class="bi {{ $icon }}"></i><span><strong>{{ $title }}</strong><small>{{ $note }}</small></span></a>@endforeach
</div>
@endif
