@extends('layouts.app')
@section('title', 'Dashboard')
@section('page-title', 'My Work')
@section('page-actions')@can('pm.requests.create')<a href="{{ route('requests.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> Raise Request</a>@endcan @endsection
@section('content')
@can('pm.requests.view')
<div class="row g-3 mb-3">
    @foreach([['My open requests', $open, 'bi-exclamation-octagon', 'info', ['mine' => 1, 'open' => 1]], ['Waiting for my reply', $waiting, 'bi-reply', 'warning', ['mine' => 1, 'status' => 'sent_back']], ['Closed', $closed, 'bi-check2-circle', 'success', ['mine' => 1, 'status' => 'closed']]] as [$label, $value, $icon, $color, $q])
    <div class="col-md-4"><a href="{{ route('requests.index', $q) }}" class="stat-card"><span class="stat-icon bg-soft-{{ $color }}"><i class="bi {{ $icon }}"></i></span><span><span class="stat-value d-block">{{ $value }}</span><span class="stat-label">{{ $label }}</span></span></a></div>
    @endforeach
</div>
@else
<p class="text-muted">Welcome, {{ auth()->user()->name }}. Choose a module from the menu.</p>
@endcan
@if($jobs !== null)
<div class="card"><div class="card-header">Work orders assigned to me</div><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Work Order</th><th>Machine</th><th>Priority</th><th>Planned end</th><th>Status</th></tr></thead>
    <tbody>@forelse($jobs as $w)<tr class="row-{{ $w->priority }}"><td><a href="{{ route('work-orders.show', $w) }}" class="fw-semibold">{{ $w->wo_no }}</a></td><td>{{ $w->asset->name }}</td><td>{!! status_badge($w->priority) !!}</td><td class="{{ $w->planned_end?->lt(today()) ? 'text-danger fw-semibold' : '' }}">{{ show_date($w->planned_end) }}</td><td>{!! status_badge($w->status) !!}</td></tr>
    @empty<tr><td colspan="5" class="text-center text-muted py-3">No open work orders</td></tr>@endforelse</tbody></table></div></div>
@endif
@can('pm.requests.view')
<div class="card"><div class="card-header">My latest requests</div><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Request</th><th>Machine</th><th>Status</th><th>Pending with</th><th>Since</th></tr></thead>
    <tbody>@forelse($requests as $r)<tr class="row-{{ $r->priority }}"><td><a href="{{ route('requests.show', $r) }}" class="fw-semibold">{{ $r->request_no }}</a></td><td>{{ $r->asset->name }}</td><td>{!! status_badge($r->status, \App\Models\MaintenanceRequest::STATUSES[$r->status] ?? null) !!}</td><td class="small">{{ \App\Services\RequestTrackingService::pendingWith($r) ?? '-' }}</td><td class="small text-muted">{{ $r->isOpen() ? $r->stage_changed_at?->diffForHumans() : show_date($r->closed_at) }}</td></tr>
    @empty<tr><td colspan="5" class="text-center text-muted py-3">You have not raised any request yet</td></tr>@endforelse</tbody></table></div></div>
@endcan
@endsection
