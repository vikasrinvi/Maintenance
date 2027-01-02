@extends('layouts.app')
@section('title', $tool->name)
@section('page-title', $tool->label)
@section('back', route('tools.index')) @section('back-title', 'Tools')
@section('page-actions')@can('pm.purchase.ask')<a href="{{ route('purchases.create', ['tool_id' => $tool->id]) }}" class="btn btn-light border">Ask to buy</a>@endcan @if($tool->mayManage(auth()->user()))<a href="{{ route('tools.edit', $tool) }}" class="btn btn-primary">Change</a>@endif @endsection
@section('content')
<div class="kpis four">@foreach([['Needed', $tool->needed_qty], ['We have', $tool->owned_qty], ['In store', $tool->in_store], ['With people', $tool->out_qty]] as [$l, $v])<div class="kpi"><span class="kpi-label">{{ $l }}</span><span class="kpi-value">{{ $v }}</span></div>@endforeach</div>
@if($tool->mayManage(auth()->user()))@if($tool->in_store)
<details class="card more"><summary class="card-body">Write that one is lost or broken</summary><form method="POST" action="{{ route('tools.gone', $tool) }}" class="card-body pt-0 row g-3">@csrf
    <div class="col-sm-3"><label class="form-label" for="gq">How many?</label><input type="number" min="1" max="{{ $tool->in_store }}" value="1" name="quantity" id="gq" class="form-control"></div>
    <div class="col-sm-4"><label class="form-label" for="gr">What happened?</label><select name="reason" id="gr" class="form-select">@foreach(\App\Models\ToolMove::REASONS as $k => $v)@if(!in_array($k, ['count', 'not_returned']))<option value="{{ $k }}">{{ $v }}</option>@endif @endforeach</select></div>
    <div class="col-sm-5"><label class="form-label" for="gn">Note</label><input name="note" id="gn" class="form-control" maxlength="200"></div>
    <div class="col-12"><button class="btn btn-danger">Save</button></div></form></details>
@endif @endif
<p class="lead-note"><span>Belongs to:</span> <strong>{{ $tool->department?->name ?? 'Common store' }}</strong>@if($tool->place) · <span>Kept at:</span> <strong data-no-translate>{{ $tool->place }}</strong>@endif</p>
<div class="card"><div class="card-header">Tool book</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Date</th><th>What</th><th class="text-end">Quantity</th><th>Person</th><th>Note</th><th>Entered by</th></tr></thead>
<tbody>@forelse($moves as $m)<tr><td>{{ show_datetime($m->created_at) }}</td><td>{{ \App\Models\ToolMove::TYPES[$m->type] ?? $m->type }}</td><td class="text-end">{{ $m->quantity }}</td><td>{{ $m->person ?? '-' }}{{ $m->department ? ', ' . $m->department->name : '' }}</td><td>{{ collect([$m->reason ? \App\Models\ToolMove::REASONS[$m->reason] ?? '' : null, $m->note])->filter()->join('. ') ?: '-' }}</td><td>{{ $m->user?->name ?? '-' }}</td></tr>@empty<tr><td colspan="6">@include('partials.empty', ['message' => 'Nothing written yet.'])</td></tr>@endforelse</tbody></table></div>@if($moves->hasPages())<div class="card-footer">{{ $moves->links() }}</div>@endif</div>
@include('partials.files', ['of' => $tool, 'type' => 'bill', 'canDelete' => $tool->mayManage(auth()->user())])
@endsection
