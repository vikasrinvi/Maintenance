@extends('layouts.app')
@section('title', 'Excel and PDF look')
@section('page-title', 'Excel and PDF look')
@section('content')
<div class="row g-3"><div class="col-lg-7">
<div class="card"><div class="card-header">1. Your Excel sheets</div>
    <div class="list-rows">@forelse($formats as $f)<div class="list-row"><span class="grow"><strong data-no-translate>{{ $f->name }}</strong><small class="d-block text-muted" data-no-translate>{{ collect($f->headings)->filter()->take(7)->join(' · ') }}{{ count(array_filter($f->headings)) > 7 ? ' …' : '' }}</small>@unless($f->is_shared)<small class="text-muted">Only for you</small>@endunless</span>
        <a href="{{ route('admin.exports.edit', $f) }}" class="btn btn-light border">Open</a>
        <form method="POST" action="{{ route('admin.exports.destroy', $f) }}" data-confirm="Delete this format?">@csrf @method('DELETE')<button class="btn btn-light border text-danger" aria-label="Delete {{ $f->name }}"><i class="bi bi-trash"></i></button></form></div>
    @empty<p class="p-3 mb-0 text-muted">No sheet yet. Until then all files are a simple table with the company name.</p>@endforelse</div>
    <form method="POST" action="{{ route('admin.exports.store') }}" enctype="multipart/form-data" class="card-body border-top">@csrf
        <label class="form-label required" for="us">Upload an Excel sheet</label><input type="file" name="sheet" id="us" class="form-control" accept=".xlsx" required>
        <div class="form-text">Use a report you already make: company name and logo on top, then the row with the column names. We keep the top and the column names, and throw the data away.</div>
        <div class="row g-2 mt-1"><div class="col-sm-8"><label class="form-label" for="un">Name</label><input name="name" id="un" class="form-control" maxlength="100" value="{{ old('name') }}" placeholder="Example: Store report"></div><div class="col-sm-4"><label class="form-label" for="ur">Names in row</label><input type="number" name="header_row" id="ur" class="form-control" min="1" max="80" value="{{ old('header_row') }}" placeholder="Found by itself"></div></div>
        <button class="btn btn-primary mt-3"><i class="bi bi-upload"></i> <span>Upload</span></button>
    </form></div>
</div><div class="col-lg-5">
<div class="card"><div class="card-header">2. For all lists</div><form method="POST" action="{{ route('admin.exports.defaults') }}" class="card-body row g-3">@csrf @method('PUT')
    @include('admin.exports._fields', ['setup' => $all, 'formats' => $formats->where('is_shared', true), 'own' => false])
    <div class="col-12"><button class="btn btn-primary">Save</button></div></form></div>
</div></div>
<div class="card"><div class="card-header">3. One list different from the others</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>List</th><th>Format</th><th>Columns</th><th></th></tr></thead><tbody>
@foreach($lists as $key => $name)@php $s = $setups->get($key); @endphp<tr><td>{{ $name }}</td><td>@if($s?->format)<span data-no-translate>{{ $s->format->name }}</span>@else<span class="text-muted">As set for all lists</span>@endif</td><td>@if($s?->columns){{ count($s->columns) }}@else<span class="text-muted">All</span>@endif</td><td class="text-end"><a href="{{ route('admin.exports.list', $key) }}" class="btn btn-light border">Change</a></td></tr>@endforeach
</tbody></table></div><div class="card-footer text-muted">For a report: open it and press "Choose format". It can be kept there for everybody too.</div></div>
@endsection
