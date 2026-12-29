{{-- One number: $title, $value, $unit, $was (period before), $up ('good'|'bad': what a rise means), optional $points, $link, $points_suffix --}}
@php
    $diff = $value !== null && $was !== null ? round($value - $was, 1) : null;
    $isPoints = $unit === '%';
    $shown = $diff === null || $diff == 0 ? null : ($isPoints ? abs($diff) . ' points' : ($was > 0 ? round(abs($diff) / $was * 100) . '%' : null));
    $good = $diff !== null && (($diff > 0) === ($up === 'good'));
    $line = collect($points ?? [])->filter(fn ($p) => $p !== null);
    $text = $value === null ? '–' : ($unit === '₹' ? setting('pm.currency_symbol', '₹') . ' ' . money_short($value) : (floor($value) == $value || $value >= 1000 ? number_format($value) : $value) . $unit);
@endphp
@if(!empty($link))<a href="{{ $link }}" class="kpi">@else<div class="kpi">@endif
    <span class="kpi-label">{{ $title }}</span>
    <span class="kpi-value">{{ $text }}</span>
    <span class="kpi-note">
        @if($shown)
        <span class="{{ $good ? 'is-good' : 'is-bad' }}"><i class="bi bi-arrow-{{ $diff > 0 ? 'up' : 'down' }}-short"></i>{{ $shown }}</span> vs before
        @else
        {{ $diff !== null ? 'Same as before' : 'No earlier figure' }}
        @endif
    </span>
    @if($line->count() > 1)
    @php $min = $line->min(); $span = max(0.0001, $line->max() - $min); $n = count($points) - 1; $xy = $line->map(fn ($p, $i) => round($i / $n * 120, 1) . ',' . round(26 - ($p - $min) / $span * 22, 1))->join(' '); @endphp
    <svg class="spark" viewBox="0 0 120 28" preserveAspectRatio="none" aria-hidden="true"><polyline points="{{ $xy }}" fill="none" stroke="#407843" stroke-width="1.5" vector-effect="non-scaling-stroke"/></svg>
    @endif
@if(!empty($link))</a>@else</div>@endif
