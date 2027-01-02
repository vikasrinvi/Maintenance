@extends('layouts.app')
@section('title', 'Purchases')
@section('page-title', 'Purchases and quotations')
@section('page-actions')@can('pm.purchase.ask')<a href="{{ route('purchases.create') }}" class="btn btn-primary"><i class="bi bi-cart-plus"></i> Ask to buy</a>@endcan @endsection
@section('content')
<div class="chips">@foreach(['open' => ['Open', $counts->except(['received', 'rejected'])->sum()]] + collect(\App\Models\Purchase::STATUSES)->map(fn ($v, $k) => [$v, $counts->get($k, 0)])->all() + ['all' => ['All', $counts->sum()]] as $k => [$v, $n])<a href="{{ route('purchases.index', ['show' => $k]) }}" class="{{ $show === $k ? 'on' : '' }}"><span>{{ $v }}</span> <b>{{ $n }}</b></a>@endforeach</div>
<form class="search-line" method="GET">@include('partials.keep-dates')<input type="hidden" name="show" value="{{ $show }}"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search" aria-label="Search"><button class="btn btn-primary">Search</button></form>
<div class="card"><div class="list-rows">@forelse($purchases as $p)
    <a href="{{ route('purchases.show', $p) }}" class="list-row"><span class="grow"><strong>{{ $p->title }}</strong> @include('partials.company-tag', ['of' => $p])<span class="d-block">{{ $p->items->take(3)->map(fn ($i) => ($i->quantity + 0) . ' ' . $i->name)->join(', ') }}{{ $p->items->count() > 3 ? ' +' . ($p->items->count() - 3) : '' }}</span><small class="text-muted">{{ $p->purchase_no }} · {{ show_date($p->created_at) }} · {{ $p->asker?->name }}</small></span>
        <span class="text-end">{!! status_badge($p->status, \App\Models\Purchase::STATUSES[$p->status]) !!}<small class="d-block mt-1">@if($p->amount)<strong>{{ money($p->amount, 0) }}</strong>@elseif($p->quotes_count)<span>{{ $p->quotes_count }} quotations</span>, <span>from</span> {{ money($p->quotes_min_amount, 0) }}@endif</small></span></a>
    @empty<div class="p-3">@include('partials.empty', ['message' => 'Nothing here.'])</div>@endforelse</div>@if($purchases->hasPages())<div class="card-footer">{{ $purchases->links() }}</div>@endif</div>
@endsection
