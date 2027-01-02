@extends('layouts.app')
@section('title', 'Companies & ERP Data')
@section('page-title', 'Companies & ERP Data')
@section('breadcrumb')<li class="breadcrumb-item active">Companies &amp; ERP Data</li>@endsection
@section('content')
@php $result = session('erp'); @endphp
@if($result)
<div class="alert alert-success">Copied from the ERP. @foreach($result['counts'] as $name => [$new, $changed])<strong>{{ $name }}</strong>: {{ $new }} new, {{ $changed }} changed. @endforeach</div>
@if($result['warnings'])<div class="card"><div class="card-header">{{ count($result['warnings']) }} things to check in the ERP</div><div class="card-body" style="max-height:320px;overflow:auto"><ul class="mb-0 small">@foreach($result['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul></div></div>@endif
@endif
@error('logo')<div class="alert alert-danger">{{ $message }}</div>@enderror
@error('erp')<div class="alert alert-danger">{{ $message }}</div>@enderror
<div class="row g-3">
    <div class="col-lg-7"><div class="card"><div class="card-header">Companies</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Code</th><th>Name</th><th>Short name</th><th class="text-end">Machines</th><th>Logo</th></tr></thead>
        <tbody>@forelse($entities as $e)<tr><td class="fw-semibold">{{ $e->code }}</td><td>{{ $e->name }}</td><td>{{ $e->short_name }}</td><td class="text-end">{{ $e->machines }}</td><td>@if($e->logoUrl())<img src="{{ $e->logoUrl() }}" alt="Logo" style="height:36px;max-width:110px;object-fit:contain"> <form method="POST" action="{{ route('admin.erp.companies.logo.drop', $e) }}" class="d-inline" data-confirm="Remove this logo?">@csrf @method('DELETE')<button class="btn btn-sm btn-light border text-danger" aria-label="Remove the logo"><i class="bi bi-trash"></i></button></form>@else<form method="POST" action="{{ route('admin.erp.companies.logo', $e) }}" enctype="multipart/form-data">@csrf<input type="file" name="logo" accept=".png,.jpg,.jpeg" class="form-control form-control-sm" data-autosubmit aria-label="Logo of {{ $e->name }}"></form>@endif</td></tr>@empty<tr><td colspan="5" class="text-muted text-center py-3">No companies yet. Copy them from the ERP, or add one.</td></tr>@endforelse</tbody></table></div>
        <div class="card-footer"><form method="POST" action="{{ route('admin.erp.companies.store') }}" class="row g-2">@csrf
            <div class="col-3"><input name="code" class="form-control form-control-sm" placeholder="Code" maxlength="10" required aria-label="Code"></div><div class="col-5"><input name="name" class="form-control form-control-sm" placeholder="Name" required aria-label="Name"></div><div class="col-2"><input name="short_name" class="form-control form-control-sm" placeholder="Short" aria-label="Short name"></div><div class="col-2"><button class="btn btn-sm btn-outline-primary w-100">Add</button></div></form></div></div></div>
    <div class="col-lg-5"><div class="card"><div class="card-header">Copy from the ERP</div><div class="card-body">
        <p>Companies, departments, designations and machines are copied from the ERP database <code>{{ config('database.connections.erp.database') }}</code>. The ERP itself is never changed.</p>
        <p class="small text-muted">{{ $fromErp }} machines came from the ERP. Capacity you correct here is kept when you copy again.</p>
        <form method="POST" action="{{ route('admin.erp.sync') }}">@csrf<button class="btn btn-primary">Copy now</button></form>
    </div></div>
    @if(auth()->user()->isSuperAdmin())
    <div class="card" id="demo"><div class="card-header">Demo data</div><div class="card-body">
        @error('demo')<div class="alert alert-danger">{{ $message }}</div>@enderror
        @if(\App\Services\Demo\ShowcaseService::active())
        <p>Sample work is loaded. Remove it before you start real work.</p>
        <p class="small text-muted">This also removes requests, runs and stock typed in since. Machines, departments, users and settings stay.</p>
        <form method="POST" action="{{ route('admin.erp.demo.clear') }}" data-confirm="Remove all requests, repair jobs, runs, service plans and stock? This cannot be undone.">@csrf @method('DELETE')<button class="btn btn-danger">Remove demo data</button></form>
        @else
        <p>Fill the app with seven months of sample work on your own machines, to see the dashboard and reports. It takes about a minute.</p>
        <form method="POST" action="{{ route('admin.erp.demo') }}">@csrf<button class="btn btn-light border">Load demo data</button></form>
        @endif
    </div></div>
    @endif
    </div>
</div>
@endsection
