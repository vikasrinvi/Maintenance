{{-- Pick a department. Shows at once where tools are missing. Needs $groups, $department --}}
@if($groups->count() > 1 || $department !== null)
<div class="chips" aria-label="Department"><a href="{{ request()->fullUrlWithQuery(['department_id' => null]) }}" class="{{ $department === null ? 'on' : '' }}">All departments</a>@foreach($groups as $g)<a href="{{ request()->fullUrlWithQuery(['department_id' => $g['id']]) }}" class="{{ $department === $g['id'] ? 'on' : '' }}"><span>{{ $g['name'] }}</span>@if($g['short']) <b class="chip-miss">{{ $g['short'] }}</b>@endif</a>@endforeach</div>
@endif
