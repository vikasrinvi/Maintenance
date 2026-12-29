@extends('layouts.app')
@php [$title, $hint, $icon, $items] = $section; @endphp
@section('title', $title)
@section('page-title', $title)
@section('content')
<div class="tiles">@foreach($items as [$name, $about, $pic, $url])<a href="{{ $url }}" class="tile"><i class="bi {{ $pic }}"></i><span><strong>{{ $name }}</strong><small>{{ $about }}</small></span></a>@endforeach</div>
@endsection
