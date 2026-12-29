@extends('layouts.app')
@section('title', $editing ? 'Build a Report' : $title)
@section('page-title', $editing ? 'Build a Report' : $title)
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('reports.index') }}">Reports</a></li><li class="breadcrumb-item active">{{ $editing ? 'Build' : $title }}</li>@endsection
@section('page-actions')
@if($data)
<a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-outline-success btn-sm">Excel / CSV</a>
<a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn btn-outline-danger btn-sm">PDF</a>
@endif
@if(!$editing && $mayEdit)<a href="{{ route('reports.build', ['saved' => $saved->id]) }}" class="btn btn-outline-primary btn-sm">{{ $saved->user_id === auth()->id() ? 'Change' : 'Copy and change' }}</a>@endif
@if(!$editing && ($saved->user_id === auth()->id() || auth()->user()->isSuperAdmin()))<form method="POST" action="{{ route('reports.custom.destroy', $saved) }}" data-confirm="Delete this report?">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm">Delete</button></form>@endif
@endsection
@section('content')
@php $set = $sets[$definition['dataset']]; $fields = $set['fields']; $mine = $saved && $saved->user_id === auth()->id(); @endphp
@if($editing)
<div class="d-flex flex-wrap gap-2 mb-3">@foreach($sets as $key => $s)<a href="{{ route('reports.build', ['dataset' => $key]) }}" class="btn btn-sm {{ $key === $definition['dataset'] ? 'btn-primary' : 'btn-light border' }}">{{ $s['title'] }}</a>@endforeach</div>
<form method="GET" action="{{ route('reports.build') }}" class="card"><div class="card-body row g-3">
    <input type="hidden" name="dataset" value="{{ $definition['dataset'] }}">@if($saved)<input type="hidden" name="saved" value="{{ $saved->id }}">@endif
    <fieldset class="col-12"><legend class="h6">Columns</legend><div class="field-grid">
        @foreach($fields as $k => [$label])<div class="form-check"><input type="checkbox" name="columns[]" value="{{ $k }}" id="c_{{ $k }}" class="form-check-input" @checked(in_array($k, $definition['columns']))><label class="form-check-label small" for="c_{{ $k }}">{{ $label }}</label></div>@endforeach
    </div></fieldset>
    <div class="col-12"><h2 class="h6 mb-1">Summary by <span class="text-muted fw-normal small">(optional: one line per company, department, month…)</span></h2><div class="row g-2">
        @for($i = 0; $i < 3; $i++)<div class="col-md-3"><select name="group[]" class="form-select form-select-sm" aria-label="Group {{ $i + 1 }}"><option value="">-</option>@foreach($fields as $k => [$label, , $type])@if(in_array($type, ['text', 'date']))<option value="{{ $k }}" @selected(($definition['group'][$i] ?? null) === $k)>{{ $label }}</option>@endif @endforeach</select></div>@endfor
        <div class="col-md-3"><select name="agg" class="form-select form-select-sm" aria-label="Numbers as">@foreach(\App\Services\ReportBuilder::AGGREGATES as $k => $v)<option value="{{ $k }}" @selected($definition['agg'] === $k)>Numbers: {{ strtolower($v) }}</option>@endforeach</select></div>
    </div></div>
    <div class="col-12"><h2 class="h6 mb-1">Only show when</h2>
        @for($i = 0; $i < 3; $i++)@php $f = $definition['filters'][$i] ?? []; @endphp
        <div class="row g-2 mb-1"><div class="col-5 col-md-3"><select name="filters[{{ $i }}][field]" class="form-select form-select-sm" aria-label="Field"><option value="">-</option>@foreach($fields as $k => [$label, , $type])@if($type !== 'pct')<option value="{{ $k }}" @selected(($f['field'] ?? null) === $k)>{{ $label }}</option>@endif @endforeach</select></div>
            <div class="col-3 col-md-2"><select name="filters[{{ $i }}][op]" class="form-select form-select-sm" aria-label="Rule">@foreach(\App\Services\ReportBuilder::OPERATORS as $k => $v)<option value="{{ $k }}" @selected(($f['op'] ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-4 col-md-3"><input name="filters[{{ $i }}][value]" class="form-control form-control-sm" value="{{ $f['value'] ?? '' }}" aria-label="Value" placeholder="Dates as 2026-12-31"></div></div>
        @endfor
    </div>
    @if($set['date'])
    <div class="col-6 col-md-2"><label class="form-label small" for="bf">From</label><input type="date" name="from" id="bf" class="form-control form-control-sm" value="{{ $from }}"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="bt">To</label><input type="date" name="to" id="bt" class="form-control form-control-sm" value="{{ $to }}"></div>
    @endif
    <div class="col-6 col-md-3"><label class="form-label small" for="bs">Sort by</label><select name="sort" id="bs" class="form-select form-select-sm"><option value="">First column</option><option value="_count" @selected($definition['sort'] === '_count')>Number</option>@foreach($fields as $k => [$label])<option value="{{ $k }}" @selected($definition['sort'] === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="bd">Order</label><select name="dir" id="bd" class="form-select form-select-sm"><option value="asc">Low to high</option><option value="desc" @selected($definition['dir'] === 'desc')>High to low</option></select></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary btn-sm">Show report</button></div>
</div></form>
@elseif($set['date'])
<form method="GET" class="filter-bar d-flex flex-wrap gap-2 align-items-end"><div><label class="form-label small" for="bf">From</label><input type="date" name="from" id="bf" class="form-control form-control-sm" value="{{ $from }}"></div><div><label class="form-label small" for="bt">To</label><input type="date" name="to" id="bt" class="form-control form-control-sm" value="{{ $to }}"></div><button class="btn btn-primary btn-sm">Apply</button></form>
@endif

@if($data)
@if($data['truncated'])<div class="alert alert-warning">Only the first {{ number_format(\App\Services\ReportBuilder::MAX_ROWS) }} rows are shown. Choose a shorter period or add a filter.</div>@endif
<div class="card"><div class="card-header"><span>{{ $set['title'] }} <small class="text-muted fw-normal">{{ app(\App\Services\EntityContext::class)->label() }}{{ $set['date'] ? ' · ' . show_date($from) . ' – ' . show_date($to) : '' }}</small></span><span class="badge text-bg-light border">{{ count($data['rows']) }} rows</span></div>
<div class="table-responsive"><table class="table table-sm table-hover mb-0">
    @php $isNum = fn ($k) => $k === '_count' || in_array($fields[$k][2], ['num', 'pct']); $fmt = fn ($v, $k) => is_float($v) ? number_format($v, floor($v) == $v ? 0 : 2) : $v; @endphp
    <thead><tr>@foreach($data['columns'] as $k => $label)<th class="{{ $isNum($k) ? 'text-end' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
    <tbody>@forelse($data['rows'] as $row)<tr>@foreach($data['columns'] as $k => $label)<td class="{{ $isNum($k) ? 'text-end' : '' }}">{{ $fmt($row[$k], $k) }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($data['columns']) }}">@include('partials.empty', ['message' => 'Nothing found. Try a longer period or fewer filters.'])</td></tr>@endforelse</tbody>
    @if($data['totals'])<tfoot class="table-light fw-semibold">@foreach($data['totals'] as $row)<tr>@foreach($data['columns'] as $k => $label)<td class="{{ $isNum($k) ? 'text-end' : '' }}">{{ $fmt($row[$k] ?? '', $k) }}</td>@endforeach</tr>@endforeach</tfoot>@endif
</table></div></div>
@if($editing)
<form method="POST" action="{{ route('reports.custom.store') }}" class="card"><div class="card-body d-flex flex-wrap gap-2 align-items-center">@csrf
    <input type="hidden" name="definition" value="{{ json_encode($definition) }}">@if($mine)<input type="hidden" name="saved_id" value="{{ $saved->id }}">@endif
    <input name="name" class="form-control form-control-sm" style="max-width:280px" maxlength="100" required placeholder="Name of this report" aria-label="Report name" value="{{ $mine ? $saved->name : '' }}">
    <div class="form-check"><input type="checkbox" name="is_shared" value="1" class="form-check-input" id="shr" @checked($mine && $saved->is_shared)><label class="form-check-label small" for="shr">Share with everyone who can see reports</label></div>
    <button class="btn btn-sm btn-success">Save report</button>
</div></form>
@endif
@endif
@endsection
