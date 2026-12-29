@extends('layouts.app')
@section('title', 'Home')
@section('content')
@if($empty)<div class="alert alert-info">{{ $empty }} has no machines in the ERP yet. <span>You can still use requests, tools, registers and purchase.</span></div>@endif

<section class="mb-4">
    <h1 class="home-title">Your work today</h1>
    @if($todo)
    @foreach(array_chunk($todo, 6) as $part => $rows)
    @if($part === 1)<details class="more mt-2"><summary class="btn btn-light border">Show more</summary>@endif
    <div class="todo {{ $part ? 'mt-2' : '' }}">@foreach($rows as [$n, $text, $icon, $url, $urgent])<a href="{{ $url }}" class="{{ $urgent ? 'urgent' : '' }}"><strong>{{ $n }}</strong><span>{{ $text }}</span><i class="bi bi-chevron-right"></i></a>@endforeach</div>
    @if($loop->last && $part)</details>@endif
    @endforeach
    @else
    <div class="todo-none"><i class="bi bi-check-circle"></i> <span>Nothing is waiting for you.</span></div>
    @endif
</section>

<section>
    <h2 class="home-title">What do you want to do?</h2>
    @if(auth()->user()->hasPermission('pm.requests.create'))
    <a href="{{ route('requests.create') }}" class="big-report"><i class="bi bi-megaphone"></i><span><strong>Report a problem</strong><small>Something is broken or not working</small></span></a>
    @endif
    <div class="tiles">@foreach($sections as $key => [$title, $hint, $icon, $items])
        <a href="{{ count($items) === 1 ? $items[0][3] : route('section', $key) }}" class="tile"><i class="bi {{ $icon }}"></i><span><strong>{{ $title }}</strong><small>{{ $hint }}</small></span></a>@endforeach
    </div>
</section>
@endsection
