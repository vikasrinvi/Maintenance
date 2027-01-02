@extends('layouts.app')
@section('title', $p->purchase_no)
@section('page-title', $p->title)
@section('back', route('purchases.index')) @section('back-title', 'Purchases')
@section('page-actions')@if(in_array($p->status, ['approved', 'ordered', 'received']))<a href="{{ route('purchases.print', $p) }}" target="_blank" class="btn btn-light border"><i class="bi bi-printer"></i> Print the order</a>@endif @can('pm.meetings.manage')<a href="{{ route('meetings.create', ['purchase_id' => $p->id]) }}" class="btn btn-light border"><i class="bi bi-people"></i> Write meeting notes</a>@endcan @endsection
@section('content')
@php
$u = auth()->user(); $steps = array_keys(\App\Models\Purchase::STEPS); $at = array_search($p->status, $steps); $canBuy = $u->hasPermission('pm.purchase.manage') && $u->departmentLimit() === null; $canApprove = $u->hasPermission('pm.purchase.approve');
$low = $p->quotes->min('amount'); $fast = $p->quotes->whereNotNull('delivery_days')->min('delivery_days');
@endphp
@if($p->status === 'rejected')<div class="alert alert-danger"><strong>Not approved.</strong> {{ $p->decision_note }}</div>
@else
<ol class="steps">@foreach(array_values(\App\Models\Purchase::STEPS) as $i => $s)<li class="{{ $i < $at || $p->status === 'received' ? 'done' : ($i === $at ? 'now' : '') }}"><b>{!! $i < $at || $p->status === 'received' ? '<i class="bi bi-check-lg"></i>' : $i + 1 !!}</b><span>{{ $s }}</span></li>@endforeach</ol>
@if($p->nextStep())<p class="lead-note"><strong>Next:</strong> <span>{{ $p->nextStep() }}</span></p>@endif
@endif

<div class="row g-3"><div class="col-lg-8">
    <div class="card"><div class="card-header">List</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Name</th><th class="text-end">How many</th><th class="text-end">Received</th></tr></thead><tbody>@foreach($p->items as $i)<tr><td>{{ $i->name }}</td><td class="text-end">{{ $i->quantity + 0 }} {{ $i->unit }}</td><td class="text-end {{ $i->left <= 0 ? 'text-success fw-semibold' : '' }}">{{ $i->received_qty + 0 }}</td></tr>@endforeach</tbody></table></div></div>

    @if($p->quotes->isNotEmpty() || in_array($p->status, ['asked', 'quotes']))
    <div class="card"><div class="card-header"><span>Quotations</span><span class="badge text-bg-secondary">{{ $p->quotes->count() }}</span></div>
        @if($p->quotes->isNotEmpty())
        <form id="approveForm" method="POST" action="{{ route('purchases.approve', $p) }}" enctype="multipart/form-data">@csrf</form>
        <div class="quotes">@foreach($p->quotes as $q)<div class="quote {{ $q->is_chosen ? 'chosen' : '' }}">
            <div class="d-flex justify-content-between gap-2"><strong>{{ $q->vendor->name }}</strong>@if($q->is_chosen)<span class="badge text-bg-success">Chosen</span>@endif</div>
            <div class="quote-price">{{ money($q->amount, 0) }}</div>
            <div class="d-flex flex-wrap gap-1 mb-1">@if($q->amount == $low && $p->quotes->count() > 1)<span class="badge text-bg-success">Lowest price</span>@endif @if($q->delivery_days !== null && $q->delivery_days == $fast && $p->quotes->count() > 1)<span class="badge text-bg-primary">Fastest</span>@endif</div>
            <div>{{ $q->delivery_days !== null ? $q->delivery_days . ' days to deliver' : 'Delivery not given' }}</div>
            <div class="text-muted">{{ $q->warranty ? 'Warranty: ' . $q->warranty : 'No warranty given' }}</div>
            @if($q->note)<div class="text-muted">{{ $q->note }}</div>@endif
            @foreach($q->attachments as $f)<a href="{{ $f->url }}" target="_blank" class="file-chip"><i class="bi bi-paperclip"></i><span>{{ $f->title ?: $f->file_name }}</span></a>@endforeach
            <div class="quote-foot">@if($p->status === 'quotes' && $canApprove)<label class="btn btn-outline-primary w-100"><input type="radio" name="quote_id" value="{{ $q->id }}" form="approveForm" required> Choose this</label>@endif
            @if($p->status === 'quotes' && $canBuy)<form method="POST" action="{{ route('purchases.quotes.destroy', $q) }}" data-confirm="Remove this quotation?">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0 mt-1">Remove</button></form>@endif</div>
        </div>@endforeach</div>
        @if($p->quotes->count() < 3 && $p->status === 'quotes')<p class="kpi-note px-3">It is better to have 3 quotations before you choose.</p>@endif
        @if($p->status === 'quotes' && $canApprove)<div class="card-body border-top"><label class="form-label" for="dn">Why this one? <span class="text-muted fw-normal">(needed if it is not the lowest price)</span></label><input name="decision_note" id="dn" form="approveForm" class="form-control mb-3" maxlength="250" value="{{ old('decision_note') }}"><button form="approveForm" class="btn btn-success btn-lg">Approve the chosen one</button></div>@endif
        @else<p class="p-3 mb-0 text-muted">No quotation yet.</p>@endif

        @if($canBuy && in_array($p->status, ['asked', 'quotes']))
        <details class="more border-top" @if($p->status === 'asked' || $errors->has('amount')) open @endif><summary class="card-body">Add a quotation</summary><form method="POST" action="{{ route('purchases.quotes.store', $p) }}" enctype="multipart/form-data" class="card-body pt-0 row g-3">@csrf
            <div class="col-sm-7">@include('partials.supplier-pick', ['req' => true])</div>
            <div class="col-sm-5"><label class="form-label required" for="qa">Full price ({{ setting('pm.currency_symbol', '₹') }}, with tax)</label><input type="number" step="0.01" min="1" name="amount" id="qa" class="form-control" required></div>
            <div class="col-sm-4"><label class="form-label" for="qd">Days to deliver</label><input type="number" min="0" name="delivery_days" id="qd" class="form-control"></div>
            <div class="col-sm-4"><label class="form-label" for="qw">Warranty</label><input name="warranty" id="qw" class="form-control" maxlength="80" placeholder="Example: 1 year"></div>
            <div class="col-sm-4"><label class="form-label" for="qn">Note</label><input name="note" id="qn" class="form-control" maxlength="250"></div>
            <div class="col-12">@include('partials.step-files', ['type' => 'quotation'])</div>
            <div class="col-12"><button class="btn btn-primary">Add the quotation</button></div></form></details>
        @endif
    </div>
    @endif

    @if($p->status === 'asked' && $canApprove)
    <details class="card more"><summary class="card-body">Small purchase: approve without a quotation</summary><form method="POST" action="{{ route('purchases.approve', $p) }}" enctype="multipart/form-data" class="card-body pt-0 row g-3">@csrf
        <div class="col-sm-7">@include('partials.supplier-pick')</div><div class="col-sm-5"><label class="form-label required" for="aa">Up to how much?</label><input type="number" step="0.01" min="1" name="amount" id="aa" class="form-control" required></div>
        <div class="col-12">@include('partials.step-files', ['type' => 'document'])</div><div class="col-12"><button class="btn btn-success">Approve</button></div></form></details>
    @endif
    @if($p->status === 'approved' && $canBuy)
    <form method="POST" action="{{ route('purchases.order', $p) }}" enctype="multipart/form-data" class="card"><div class="card-header">Place the order</div><div class="card-body row g-3">@csrf
        <div class="col-sm-6"><label class="form-label" for="on">Order number</label><input name="order_no" id="on" class="form-control" maxlength="60" placeholder="Leave empty to make one"></div><div class="col-sm-6"><label class="form-label" for="oe">Will come on</label><input type="date" name="expected_date" id="oe" class="form-control" min="{{ today()->toDateString() }}"></div>
        <div class="col-12">@include('partials.step-files', ['type' => 'document', 'label' => 'Order paper'])</div><div class="col-12"><button class="btn btn-success btn-lg">Order is placed</button></div></div></form>
    @endif
    @if(in_array($p->status, ['approved', 'ordered']) && $canBuy)
    <details class="card more" @if($p->status === 'ordered') open @endif><summary class="card-body">Things have come</summary><form method="POST" action="{{ route('purchases.receive', $p) }}" enctype="multipart/form-data" class="card-body pt-0">@csrf
        @foreach($p->items as $i)@if($i->left > 0)<label class="list-row px-0" for="r{{ $i->id }}"><span class="grow">{{ $i->name }} <small class="text-muted d-block">{{ $i->left + 0 }} still to come</small></span><input type="number" step="0.01" min="0" max="{{ $i->left + 0 }}" name="received[{{ $i->id }}]" id="r{{ $i->id }}" value="{{ $i->left + 0 }}" class="form-control count-box"></label>@endif @endforeach
        <div class="my-3">@include('partials.step-files', ['type' => 'bill'])</div><button class="btn btn-success btn-lg">Save, it has come</button><p class="kpi-note mt-2 mb-0">Tools and spare parts are added to the store by themselves.</p></form></details>
    @endif
    @if($canApprove && in_array($p->status, ['asked', 'quotes', 'approved']))<details class="more mb-3"><summary>Do not buy this</summary><form method="POST" action="{{ route('purchases.reject', $p) }}" class="d-flex gap-2 mt-2">@csrf<input name="reject_note" class="form-control" placeholder="Why not?" aria-label="Why not?" required maxlength="250"><button class="btn btn-danger">Reject</button></form></details>@endif
</div>
<div class="col-lg-4">
    <div class="card"><div class="card-body"><dl class="facts"><dt>Number</dt><dd>{{ $p->purchase_no }}</dd><dt>Asked by</dt><dd>{{ $p->asker?->name }}, {{ show_date($p->created_at) }}</dd>@if($p->department)<dt>Department</dt><dd>{{ $p->department->name }}</dd>@endif @if($p->reason)<dt>Why</dt><dd>{{ $p->reason }}</dd>@endif @if($p->needed_by)<dt>Needed by</dt><dd>{{ show_date($p->needed_by) }}</dd>@endif
        @if($p->vendor)<dt>Supplier</dt><dd>@can('pm.amc.view')<a href="{{ route('vendors.show', $p->vendor) }}">{{ $p->vendor->name }}</a>@else{{ $p->vendor->name }}@endcan @if($p->vendor->phone)<br><a href="tel:{{ $p->vendor->phone }}"><i class="bi bi-telephone"></i> {{ $p->vendor->phone }}</a>@endif</dd>@endif
        @if($p->amount)<dt>Amount</dt><dd><strong>{{ money($p->amount, 0) }}</strong></dd>@endif @if($p->approver)<dt>Approved by</dt><dd>{{ $p->approver->name }}, {{ show_date($p->approved_at) }}@if($p->decision_note)<br><small>{{ $p->decision_note }}</small>@endif</dd>@endif
        @if($p->order_no)<dt>Order</dt><dd>{{ $p->order_no }}, {{ show_date($p->order_date) }}@if($p->expected_date && $p->status === 'ordered')<br><small class="{{ $p->expected_date->lt(today()) ? 'text-danger' : '' }}">Will come on {{ show_date($p->expected_date) }}</small>@endif</dd>@endif
        @if($p->request)<dt>Request</dt><dd><a href="{{ route('requests.show', $p->request) }}">{{ $p->request->request_no }}</a></dd>@endif @if($p->workOrder)<dt>Repair job</dt><dd><a href="{{ route('work-orders.show', $p->workOrder) }}">{{ $p->workOrder->wo_no }}</a></dd>@endif</dl></div></div>
    @include('partials.meetings', ['of' => $p, 'from' => 'purchase_id'])
    @include('partials.files', ['of' => $p, 'type' => 'bill', 'canDelete' => auth()->user()->hasPermission('pm.purchase.manage')])
    <details class="card more"><summary class="card-body">What happened so far</summary><div class="card-body pt-0">@include('partials.history', ['history' => $p->history])</div></details>
</div></div>
@endsection
