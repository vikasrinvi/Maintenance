@extends('layouts.app')
@section('title', 'Suppliers')
@section('page-title', 'Suppliers')
@section('breadcrumb')<li class="breadcrumb-item active">Suppliers</li>@endsection
@section('page-actions')@can('pm.vendors.manage')<a href="{{ route('vendors.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> New Supplier</a>@endcan @endsection
@section('content')
<form class="filter-bar row g-2" method="GET">@include('partials.keep-dates')<div class="col-md-4"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Name / code"></div><div class="col-md-3"><select name="kind" class="form-select" data-autosubmit aria-label="Kind"><option value="">All suppliers</option><option value="service" @selected(request('kind') === 'service')>Repair and service</option><option value="material" @selected(request('kind') === 'material')>Material (ERP)</option></select></div><div class="col-md-2"><button class="btn btn-primary"><i class="bi bi-search"></i></button></div></form>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Code</th><th>Supplier</th><th>Contact</th><th>Services</th><th class="text-end">Contracts</th><th class="text-end">Service Calls</th><th class="text-end">Material orders (ERP)</th><th class="text-end">Ordered for</th><th>SLA Rating</th><th>Status</th></tr></thead>
    <tbody>@forelse($vendors as $v)@php $r = $v->slaRating(); @endphp
    <tr><td class="fw-semibold">{{ $v->code }}</td><td><a href="{{ route('vendors.show', $v) }}">{{ $v->name }}</a></td><td class="small">{{ $v->contact_person }}<br>{{ $v->phone }}</td><td class="small">{{ $v->services }}</td><td class="text-end">{{ $v->contracts_count }}</td><td class="text-end">{{ $v->service_records_count }}</td><td class="text-end">{{ $v->material_orders_count ?: '' }}</td><td class="text-end">{{ $v->material_amount ? money($v->material_amount, 0) : '' }}</td><td>@if($r !== null)<span class="badge text-bg-{{ $r >= 80 ? 'success' : ($r >= 60 ? 'warning' : 'danger') }}">{{ $r }}%</span>@else<span class="text-muted small">n/a</span>@endif</td><td>{!! status_badge($v->is_active ? 'active' : 'inactive') !!}</td></tr>
    @empty<tr><td colspan="10">@include('partials.empty', ['message' => 'No vendors.'])</td></tr>@endforelse</tbody></table></div>
    @if($vendors->hasPages())<div class="card-footer">{{ $vendors->links() }}</div>@endif
</div>
@endsection
