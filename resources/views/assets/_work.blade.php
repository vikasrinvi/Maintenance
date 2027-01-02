{{-- Work of a machine from the ERP and who can take over. Needs $work (FactoryWorkService::machine) and optional $broken --}}
@if($work)
<div class="card"><div class="card-header">{{ ($broken ?? false) ? 'While this machine stands' : 'Work of this machine' }}</div><div class="card-body">
    @if($work['only']->isNotEmpty())<p class="mb-2 text-danger"><i class="bi bi-exclamation-triangle-fill"></i> <strong>No other machine can do:</strong> <span data-no-translate>{{ $work['only']->pluck('process.name')->join(', ') }}</span></p>@endif
    @if($work['waiting'])<p class="mb-2"><strong>{{ $work['waiting'] }} jobs are waiting for this kind of work.</strong></p>@endif
    @foreach($work['rows']->filter(fn ($r) => $r['others']->isNotEmpty())->take(6) as $r)<div class="mb-2"><strong data-no-translate>{{ $r['process']->name }}</strong>
        @if($r['free']->isNotEmpty())<small class="d-block"><span>Can be done on:</span> @foreach($r['free']->take(5) as $o)<a href="{{ route('assets.show', $o) }}" data-no-translate>{{ $o->name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach @if($r['free']->count() > 5)<span>and {{ $r['free']->count() - 5 }} more</span>@endif</small>@else<small class="d-block text-danger">All other machines are running or broken.</small>@endif</div>@endforeach
    @unless($broken ?? false)@if($work['products']->isNotEmpty())<p class="mb-0 small text-muted"><span>Mostly used for:</span> <span data-no-translate>{{ $work['products']->join(', ') }}</span></p>@endif @endunless
</div></div>
@endif
