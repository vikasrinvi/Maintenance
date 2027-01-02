@extends('layouts.app')
@section('title', $format->name)
@section('page-title', 'Excel sheet as format')
@section('back', route('admin.exports.index')) @section('back-title', 'Excel and PDF look')
@section('content')
<form method="POST" action="{{ route('admin.exports.update', $format) }}" class="card">@csrf @method('PUT')<div class="card-header">What was found in the sheet</div><div class="card-body">
    <label class="form-label required" for="en">Name</label><input name="name" id="en" class="form-control mb-3" maxlength="100" value="{{ old('name', $format->name) }}" required>
    <p class="mb-1"><strong>Column names</strong> <span class="text-muted">in row {{ $format->header_row }}</span></p>
    <div class="table-responsive mb-3"><table class="table table-bordered mb-0 w-auto"><tr>@foreach($format->headings as $h)<th data-no-translate>{{ $h !== '' ? $h : '–' }}</th>@endforeach</tr></table></div>
    <p class="text-muted">Not the right row? Delete this sheet and upload it again with the number of the row.</p>
    @if($format->texts)<p class="mb-1"><strong>Text above the table</strong></p><p class="text-muted">A name or date of an old report would stay the same in every file. Put one of these in its place: <code>{title}</code> <code>{from}</code> <code>{to}</code> <code>{date}</code> <code>{company}</code> <code>{user}</code></p>
    @foreach($format->texts as $cell => $text)<div class="input-group mb-2"><span class="input-group-text">{{ $cell }}</span><input name="texts[{{ $cell }}]" class="form-control" maxlength="500" value="{{ old("texts.$cell", $format->changes[$cell] ?? $text) }}" aria-label="Text in {{ $cell }}"></div>@endforeach
    @endif
    <button class="btn btn-primary mt-2">Save</button></div></form>
<div class="card"><div class="card-header">Lists that fit to these column names</div><div class="card-body">@if($fits->isEmpty())<p class="mb-0 text-muted">None by itself. The look is still used; the columns are then the ones of the list. You can set them yourself.</p>@else<p class="text-muted">For these, the columns of your sheet are filled by themselves.</p>@foreach($fits as $k => $t)<a href="{{ route('admin.exports.list', ['list' => $k, 'format' => $format->id]) }}" class="btn btn-light border mb-2">{{ $t }}</a> @endforeach @endif</div></div>
@endsection
