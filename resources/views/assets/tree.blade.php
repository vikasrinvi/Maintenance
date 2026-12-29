@extends('layouts.app')
@section('title', 'Machine Hierarchy')
@section('page-title', 'Machine Hierarchy')
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('assets.index') }}">Machines</a></li><li class="breadcrumb-item active">Hierarchy</li>@endsection
@section('page-actions')@can('pm.assets.create')<a href="{{ route('assets.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Machine</a>@endcan @endsection

@section('content')
<div class="card">
    <div class="card-body asset-tree">
        @if($roots->isEmpty())
        @include('partials.empty', ['message' => 'No assets yet.'])
        @else
        <ul>
            @foreach($roots as $node)
                @include('assets._tree-node', ['node' => $node])
            @endforeach
        </ul>
        @endif
    </div>
</div>
@endsection
