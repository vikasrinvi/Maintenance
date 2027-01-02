@extends('layouts.app')
@section('title', $title)
@section('page-title', $title)
@section('back', route('admin.exports.index')) @section('back-title', 'Excel and PDF look')
@section('content')
@if($format && !$fits)<div class="alert alert-warning">The column names of this sheet do not fit to this list by themselves. Choose below what belongs in every column.</div>@endif
<form method="POST" action="{{ route('admin.exports.list.save', $list) }}" class="card">@csrf @method('PUT')<div class="card-body row g-3">@include('admin.exports._fields', ['own' => true])</div>
<div class="card-header border-top">Columns of the file, from left to right</div>
<div class="table-responsive"><table class="table mb-0"><thead><tr><th>Name in the file</th><th>What is in it</th><th></th></tr></thead><tbody>
@foreach([...$rows, ['key' => '', 'label' => ''], ['key' => '', 'label' => '']] as $i => $r)
<tr><td><input name="c[{{ $i }}][label]" class="form-control" maxlength="100" value="{{ $r['label'] }}" aria-label="Name in the file"></td>
<td><select name="c[{{ $i }}][key]" class="form-select" aria-label="What is in it"><option value="">Leave out</option><option value="#" @selected($r['key'] === '#')>Number of the line</option><option value="empty" @selected($r['key'] === null && $r['label'] !== '')>Empty, to write by hand</option>@foreach($columns as $k => $n)<option value="{{ $k }}" @selected($r['key'] === (string) $k)>{{ $n }}</option>@endforeach</select></td>
<td class="text-nowrap text-end"><button type="button" class="btn btn-light border" data-move="up" aria-label="Move up"><i class="bi bi-arrow-up"></i></button> <button type="button" class="btn btn-light border" data-move="down" aria-label="Move down"><i class="bi bi-arrow-down"></i></button></td></tr>
@endforeach</tbody></table></div>
<div class="card-body d-flex flex-wrap gap-2"><button class="btn btn-primary">Save</button>@if($setup->exists)<button name="reset" value="1" class="btn btn-light border" formnovalidate>Same as all lists</button>@endif</div></form>
@endsection
