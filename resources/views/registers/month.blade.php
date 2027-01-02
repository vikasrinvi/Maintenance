@extends('layouts.app')
@section('title', $register->name)
@section('page-title', $register->name)
@section('back', route('registers.show', $register)) @section('back-title', 'Today')
@section('page-actions')<button type="button" class="btn btn-light border" onclick="window.print()"><i class="bi bi-printer"></i> Print</button> @endsection
@section('content')
<div class="day-bar"><a href="{{ route('registers.month', [$register, 'month' => $start->copy()->subMonth()->format('Y-m')]) }}" class="btn btn-light border" aria-label="Month before"><i class="bi bi-chevron-left"></i></a><strong>{{ $start->format('F Y') }}</strong>@if($start->copy()->addMonth()->lte(now()))<a href="{{ route('registers.month', [$register, 'month' => $start->copy()->addMonth()->format('Y-m')]) }}" class="btn btn-light border" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>@endif</div>
<div class="card"><div class="table-responsive"><table class="month no-stack"><thead><tr><th>{{ $register->point_name }}</th>@for($d = 1; $d <= $start->daysInMonth; $d++)<th>{{ $d }}</th>@endfor<th>Problems</th></tr></thead>
<tbody>@forelse($points as $p)<tr><th scope="row">{{ $p->name }}<small>{{ collect([$p->place, $points->pluck('entity_id')->unique()->count() > 1 ? $p->entity?->short_name : null])->filter()->join(' · ') }}</small></th>@for($d = 1; $d <= $start->daysInMonth; $d++)@php $s = $worst->get($p->id . '|' . $d); $day = $start->copy()->day($d); @endphp<td class="{{ $s ? 'm-' . $s : ($day->lt(today()) ? 'm-none' : '') }}" title="{{ $day->format('d M') }}: {{ $s ? \App\Models\Register::STATUSES[$s] : 'Not filled' }}">{{ ['ok' => '✓', 'off' => '–', 'problem' => '✕'][$s] ?? '' }}</td>@endfor<td class="fw-semibold">{{ $problems->get($p->id, 0) ?: '' }}</td></tr>@empty<tr><td colspan="33">@include('partials.empty', ['message' => 'No lines yet'])</td></tr>@endforelse</tbody></table></div>
<div class="card-body legend"><span><i class="m-ok">✓</i> <span>Working</span></span><span><i class="m-off">–</i> <span>Off</span></span><span><i class="m-problem">✕</i> <span>Problem</span></span><span><i class="m-none"></i> <span>Not filled</span></span></div></div>
@endsection
