@extends('layouts.app')
@section('title', 'Count the tools')
@section('page-title', 'Count the tools')
@section('content')
<p class="lead-note">Write how many you see in the store now. Leave a box empty if you did not count it.</p>
@include('tools._departments')
<form method="POST" action="{{ route('tools.count.store') }}">@csrf
@forelse($tools as $kind => $list)
<div class="card"><div class="card-header">{{ $kind }}</div><div class="list-rows">@foreach($list as $t)
    <label class="list-row" for="c{{ $t->id }}"><span class="grow"><strong>{{ $t->label }}</strong><small class="d-block text-muted">In the book: {{ $t->in_store }}</small></span><input type="number" inputmode="numeric" min="0" max="9999" name="found[{{ $t->id }}]" id="c{{ $t->id }}" class="form-control count-box"></label>@endforeach</div></div>
@empty<div class="card"><div class="card-body">@include('partials.empty', ['message' => 'The tool list is empty.'])</div></div>@endforelse
@if($tools->isNotEmpty())<div class="save-bar"><button class="btn btn-success btn-lg">Save the count</button></div>@endif
</form>
@endsection
