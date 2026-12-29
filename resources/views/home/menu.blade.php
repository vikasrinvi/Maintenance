@extends('layouts.app')
@section('title', 'Menu')
@section('page-title', 'Menu')
@section('content')
@foreach($sections as $key => [$title, $hint, $icon, $items])
<h2 class="part-title {{ $loop->first ? '' : 'mt-4' }}">{{ $title }}</h2>
<div class="menu-list">@foreach($items as [$name, $about, $pic, $url])<a href="{{ $url }}"><i class="bi {{ $pic }}"></i><span>{{ $name }}</span></a>@endforeach</div>
@endforeach
@endsection
