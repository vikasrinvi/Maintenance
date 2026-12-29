@include('partials.paper', ['title' => 'Order ' . ($p->order_no ?? $p->purchase_no)])
<div class="top"><div><h1>{{ $p->entity?->name ?? setting('pm.company_name') }}</h1>Maintenance department</div><div class="r"><strong>PURCHASE ORDER</strong><br>{{ $p->order_no ?? $p->purchase_no }}<br>{{ show_date($p->order_date ?? $p->approved_at) }}</div></div>
<p><strong>To:</strong> {{ $p->vendor?->name ?? '________________' }}@if($p->vendor?->address)<br>{{ $p->vendor->address }}@endif @if($p->vendor?->phone)<br>Phone: {{ $p->vendor->phone }}@endif @if($p->vendor?->gst_number)<br>GST: {{ $p->vendor->gst_number }}@endif</p>
<table><thead><tr><th>No.</th><th>Item</th><th class="r">Quantity</th></tr></thead><tbody>@foreach($p->items as $n => $i)<tr><td>{{ $n + 1 }}</td><td>{{ $i->name }}</td><td class="r">{{ $i->quantity + 0 }} {{ $i->unit }}</td></tr>@endforeach</tbody></table>
@php $q = $p->quotes->firstWhere('is_chosen', true); @endphp
<p><strong>Total amount, tax included:</strong> {{ money($p->amount) }}@if($p->expected_date)<br><strong>Delivery by:</strong> {{ show_date($p->expected_date) }}@endif @if($q?->warranty)<br><strong>Warranty:</strong> {{ $q->warranty }}@endif</p>
<div class="sign"><span>Prepared by</span><span>Approved by {{ $p->approver?->name }}</span><span>Supplier</span></div></body></html>
