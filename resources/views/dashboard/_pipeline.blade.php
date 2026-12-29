<div class="card"><div class="card-header"><span>Open requests: where they are waiting</span><a href="{{ route('requests.index', ['open' => 1]) }}" class="small">All open requests</a></div><div class="card-body">
    <div class="pipeline">@foreach($pipeline as $p)<a href="{{ route('requests.index', ['stage' => $p['statuses']]) }}" class="pipeline-step {{ $p['count'] ? '' : 'empty' }}"><strong>{{ $p['count'] }}</strong><span>{{ $p['label'] }}</span><small>{{ $p['oldest'] ? 'Oldest ' . $p['oldest'] : 'Nothing waiting' }}</small></a>@endforeach</div>
</div></div>
