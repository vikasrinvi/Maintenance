@extends('layouts.app')
@section('title', 'Reports')
@section('page-title', 'Reports & Analytics')
@section('breadcrumb')<li class="breadcrumb-item active">Reports</li>@endsection
@section('page-actions')@can('pm.reports.build')<a href="{{ route('reports.build') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> Build a report</a>@endcan @endsection
@section('content')
@if($custom->isNotEmpty())
<div class="card"><div class="card-header"><span><i class="bi bi-bookmark me-1"></i>Saved reports</span></div><div class="list-group list-group-flush">
    @foreach($custom as $c)<a href="{{ route('reports.custom.view', $c) }}" class="list-group-item list-group-item-action d-flex justify-content-between"><span class="fw-semibold small">{{ $c->name }}</span><span class="text-muted small">{{ $c->user_id === auth()->id() ? ($c->is_shared ? 'Shared by you' : 'Only you') : 'By ' . $c->user?->name }}</span></a>@endforeach
</div></div>
@endif
<div class="row g-3">
    @foreach($grouped as $group => $reports)
    <div class="col-xl-4 col-md-6">
        <div class="card h-100">
            <div class="card-header"><span><i class="bi {{ ['Production' => 'bi-speedometer', 'Maintenance' => 'bi-tools', 'Preventive Maintenance' => 'bi-calendar-check', 'Downtime' => 'bi-alarm', 'Inventory' => 'bi-box-seam', 'Compliance' => 'bi-patch-check'][$group] ?? 'bi-bar-chart' }} me-1"></i>{{ $group }}</span></div>
            <div class="list-group list-group-flush">
                @foreach($reports as $r)
                <a href="{{ route('reports.show', $r['key']) }}" class="list-group-item list-group-item-action">
                    <div class="fw-semibold small">{{ $r['title'] }}</div>
                    <div class="text-muted" style="font-size:.75rem">{{ $r['description'] }}</div>
                </a>
                @endforeach
            </div>
        </div>
    </div>
    @endforeach
</div>
@endsection
