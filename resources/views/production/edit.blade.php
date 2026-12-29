@extends('layouts.app')
@section('title', 'Correct machine run')
@section('page-title', 'Correct machine run')
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('production.index') }}">Machine Running Log</a></li><li class="breadcrumb-item active">Correct</li>@endsection
@section('content')
<div class="card"><div class="card-body">
    @if($errors->any())<div class="alert alert-danger small">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form method="POST" action="{{ route('production.update', $log) }}" class="row g-3">@csrf @method('PUT')
        @include('production._fields', ['p' => 'c'])
        @include('production._times')
        <div class="col-12"><button class="btn btn-primary">Save</button> <a href="{{ route('production.index') }}" class="btn btn-light">Cancel</a></div>
    </form>
</div></div>
@endsection
