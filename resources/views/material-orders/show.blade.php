@extends('layouts.app')
@section('title', $order->order_no)
@section('page-title', 'Order ' . $order->order_no)
@section('back', route('material-orders.index')) @section('back-title', 'Material orders (ERP)')
@section('content')
<div class="card"><div class="card-body"><dl class="detail-list"><dt>Supplier</dt><dd>@if($order->vendor)<a href="{{ route('vendors.show', $order->vendor) }}" data-no-translate>{{ $order->vendor->name }}</a>@endif</dd><dt>Date</dt><dd>{{ show_date($order->order_date) }}</dd>@if($order->delivery_date)<dt>Delivery</dt><dd>{{ show_date($order->delivery_date) }}</dd>@endif<dt>Amount</dt><dd>{{ money($order->amount, 2) }}</dd></dl></div>
<div class="table-responsive"><table class="table mb-0"><thead><tr><th>Item code</th><th>Item</th><th class="text-end">Quantity</th><th class="text-end">Price</th><th class="text-end">Amount</th></tr></thead><tbody>
@foreach($order->lines as $l)<tr><td data-no-translate>{{ $l->item_code }}</td><td data-no-translate>{{ $l->item_name ?? '-' }}</td><td class="text-end">{{ indian_number($l->quantity) }} {{ $l->unit }}</td><td class="text-end">{{ money($l->rate, 2) }}</td><td class="text-end">{{ money($l->amount, 2) }}</td></tr>@endforeach</tbody></table></div></div>
@if($order->lines->whereNull('item_name')->isNotEmpty())<p class="text-muted">Names of raw and packing material come with the table item_mast of the ERP.</p>@endif
@endsection
