@extends('layouts.app')
@section('title', 'Excel Import')
@section('page-title', 'Excel Import')
@section('breadcrumb')<li class="breadcrumb-item active">Excel Import</li>@endsection
@section('content')
@php $result = session('import'); @endphp
@if($result && $result['errors'])
<div class="card border-danger"><div class="card-header text-danger">{{ count($result['errors']) }} row(s) need correction. Nothing was saved.</div><div class="table-responsive" style="max-height:360px"><table class="table table-sm mb-0"><thead><tr><th>Excel row</th><th>Problem</th></tr></thead><tbody>@foreach($result['errors'] as $row => $error)<tr><td>{{ $row }}</td><td>{{ $error }}</td></tr>@endforeach</tbody></table></div></div>
@elseif($result)
<div class="alert alert-success">{{ $types[$result['type']][0] }}: {{ $result['created'] }} added, {{ $result['updated'] }} updated.</div>
@endif
@error('file')<div class="alert alert-danger">{{ $message }}</div>@enderror
<div class="row g-3">
    @foreach($types as $type => [$title, $note, $columns])
    <div class="col-lg-4"><div class="card h-100"><div class="card-header"><span>{{ $title }}</span><a href="{{ route('admin.import.template', $type) }}" class="small">Download template</a></div><div class="card-body d-flex flex-column">
        <p class="small mb-2">{{ $note }}</p>
        <p class="small text-muted">Columns (* needed): {{ implode(', ', array_column($columns, 0)) }}</p>
        <form method="POST" action="{{ route('admin.import.store') }}" enctype="multipart/form-data" class="mt-auto">@csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="file" name="file" class="form-control mb-2" accept=".xlsx,.csv" required aria-label="{{ $title }} file">
            <button class="btn btn-primary btn-sm">Upload and import</button>
        </form>
    </div></div></div>
    @endforeach
</div>
<p class="small text-muted mt-3">All rows are checked first. If one row has a problem, nothing is saved, so you can correct the file and upload it again. The first sheet of the file is used.</p>
@endsection
