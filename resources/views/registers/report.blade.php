@extends('layouts.app')
@section('title', 'Report of the day')
@section('page-title', 'Report of the day')
@php $link = fn ($d, $more = []) => route('registers.report', ['date' => $d->toDateString()] + $more); @endphp
@section('page-actions')<a href="{{ $link($date, ['export' => 'csv']) }}" class="btn btn-success"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a> <a href="{{ $link($date, ['export' => 'pdf']) }}" class="btn btn-danger"><i class="bi bi-file-earmark-pdf"></i> PDF</a> <button type="button" class="btn btn-light border" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>@endsection
@section('content')
<div class="day-bar"><a href="{{ $link($date->copy()->subDay()) }}" class="btn btn-light border" aria-label="Day before"><i class="bi bi-chevron-left"></i></a><strong>{{ $date->isToday() ? 'Today' : $date->format('l') }}, {{ $date->format('d M Y') }}</strong>@if(!$date->isToday())<a href="{{ $link($date->copy()->addDay()) }}" class="btn btn-light border" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>@endif
    <form method="GET" class="no-print"><input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control" data-autosubmit aria-label="Date"></form></div>
<div class="day-sums">@foreach($registers as $r)<div class="day-sum"><strong>{{ $r['register']->name }}</strong>
    <div class="split" role="img" aria-label="{{ $r['ok'] }} / {{ $r['total'] }}">@foreach(['ok', 'off', 'problem', 'open'] as $k)@if($r[$k])<span class="s-{{ $k }}" style="flex:{{ $r[$k] }}"></span>@endif @endforeach</div>
    <div class="split-key"><span><i class="s-ok"></i>{{ $r['ok'] }} <span>Working</span></span>@if($r['off'])<span><i class="s-off"></i>{{ $r['off'] }} <span>Off</span></span>@endif @if($r['problem'])<span class="text-danger fw-semibold"><i class="s-problem"></i>{{ $r['problem'] }} <span>Problem</span></span>@endif @if($r['open'])<span><i class="s-open"></i>{{ $r['open'] }} <span>Not checked</span></span>@endif</div></div>@endforeach</div>
@foreach($sections as $s)
<div class="card"><div class="card-header"><span>{{ $s['title'] }}</span><span class="badge text-bg-light border">{{ count($s['rows']) }}</span></div>
    @if($s['rows'])<div class="table-responsive"><table class="table mb-0"><thead><tr>@foreach($s['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead><tbody>@foreach($s['rows'] as $row)<tr class="{{ ($row['state'] ?? '') === 'problem' ? 'table-danger' : '' }}">@foreach($s['columns'] as $k => $c)<td @if($k !== 'status') data-no-translate @endif>{{ $row[$k] ?? '' }}</td>@endforeach</tr>@endforeach</tbody></table></div>
    @else<p class="card-body text-muted mb-0">Nothing on this day.</p>@endif</div>
@endforeach
@endsection
