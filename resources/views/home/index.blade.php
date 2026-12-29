@extends('layouts.app')
@section('title', 'Home')
@section('content')
@if($empty)<div class="alert alert-info">{{ $empty }} has no machines in the ERP yet. <span>You can still use requests, tools, registers and purchase.</span></div>@endif

<div class="quick">@foreach($quick as $n => [$name, $icon, $url])<a href="{{ $url }}" class="{{ $n === 0 ? 'first' : '' }}"><i class="bi {{ $icon }}"></i><span>{{ $name }}</span></a>@endforeach</div>

<section class="mb-4">
    <h1 class="part-title">Your work today</h1>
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

@if($charts) @include('home.charts', $charts) @include('home.plan', $plan) @else
<section>
    <h2 class="part-title">What do you want to do?</h2>
    <div class="tiles">@foreach($sections as $key => [$title, $hint, $icon, $items])
        <a href="{{ count($items) === 1 ? $items[0][3] : route('section', $key) }}" class="tile"><i class="bi {{ $icon }}"></i><span><strong>{{ $title }}</strong><small>{{ $hint }}</small></span></a>@endforeach
    </div>
</section>
@endif
@endsection
