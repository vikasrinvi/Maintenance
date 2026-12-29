{{-- Cards of what is running now. Needs $running --}}
@php $mayStop = auth()->user()->hasPermission('pm.production.manage'); $human = fn ($m) => \App\Services\RequestTrackingService::human((int) $m); @endphp
<div class="run-grid">
    @foreach($running as $run)
    @php
        $minutes = $run->workedMinutes(); $paused = (bool) $run->paused_at;
        $standard = $run->isBatch() && $run->capacity_hours > 0 ? (int) round($run->capacity_hours * 60) : null;
        $soFar = $run->ratedPerHour() ? min($run->isBatch() ? (float) $run->rated_capacity : INF, $run->ratedPerHour() * $minutes / 60) : null;
        $round = fn ($n) => $n >= 100 ? round($n) : round($n, 1);
    @endphp
    <div class="run-card {{ $paused ? 'paused' : '' }} {{ $standard && $minutes > $standard ? 'over' : '' }}">
        <div class="run-head"><div class="grow"><strong data-no-translate>{{ $run->asset->name }}</strong><small data-no-translate>{{ collect([$run->asset->asset_code, $run->asset->department?->name])->filter()->join(' · ') }}</small></div><span class="run-state"><i class="bi bi-{{ $paused ? 'pause-fill' : 'play-fill' }}"></i> <span>{{ $paused ? 'Paused' : 'Running' }}</span></span></div>
        <div class="run-job"><span data-no-translate>{{ collect([$run->process?->name, $run->item_name, $run->batch_no])->filter()->join(' · ') }}</span></div>
        <div class="run-time" @if(!$paused) data-since="{{ now()->subMinutes($minutes)->toIso8601String() }}" @endif>{{ $human($minutes) }}</div>
        @if($standard)
        <div class="meter"><span class="{{ $minutes > $standard ? 'late' : '' }}" style="width:{{ min(100, round($minutes / $standard * 100)) }}%"></span></div>
        <div class="run-line">@if($minutes > $standard)<strong class="text-danger">{{ $human($minutes - $standard) }} late</strong>@else<span>{{ $human($standard - $minutes) }} left</span>@endif<span>Normal time {{ $human($standard) }}</span></div>
        @endif
        <div class="run-line"><span>Since {{ show_datetime($run->started_at) }}</span>@if($soFar)<span>Should be made by now: {{ indian_number($round($soFar)) }} {{ $run->unit }}</span>@endif</div>
        @if($paused)<div class="run-line"><strong>{{ \App\Models\CapacityLog::PAUSE_REASONS[$run->pause_reason] ?? '' }}</strong><span>Since {{ show_datetime($run->paused_at) }}</span></div>@endif
        @if($mayStop)
        <div class="run-acts">
            @if($paused)<form method="POST" action="{{ route('production.resume', $run) }}">@csrf<button class="btn btn-success w-100"><i class="bi bi-play-fill"></i> <span>Go on</span></button></form>
            @else<details><summary class="btn btn-light border"><i class="bi bi-pause-fill"></i> <span>Pause</span></summary><form method="POST" action="{{ route('production.pause', $run) }}" class="pause-list">@csrf<span class="form-label">Why?</span>@foreach(\App\Models\CapacityLog::PAUSE_REASONS as $k => $v)<button name="reason" value="{{ $k }}" class="btn btn-light border">{{ $v }}</button>@endforeach</form></details>@endif
            <details><summary class="btn btn-danger"><i class="bi bi-stop-fill"></i> <span>Stop</span></summary>
            <form method="POST" action="{{ route('production.stop', $run) }}" class="stop-form">@csrf
                <label class="form-label" for="o{{ $run->id }}">How much was made?</label>
                <div class="input-group"><input type="number" step="any" min="0" inputmode="decimal" name="output_quantity" id="o{{ $run->id }}" class="form-control form-control-lg" required><select name="output_unit" class="form-select form-select-lg" aria-label="Unit" style="max-width:130px">@foreach(\App\Support\Units::like($run->unit) as $u)<option>{{ $u }}</option>@endforeach</select></div>
                @if($run->isBatch() && $run->rated_capacity > 0)<div class="fill-row">@foreach(['Full' => 1, 'Three quarters' => .75, 'Half' => .5] as $word => $part)<button type="button" class="btn btn-light border" data-fill="#o{{ $run->id }}" data-value="{{ round($run->rated_capacity * $part, 2) }}"><span>{{ $word }}</span> <small data-no-translate>{{ round($run->rated_capacity * $part, 2) + 0 }}</small></button>@endforeach</div>@endif
                <label class="form-label" for="s{{ $run->id }}">Why does it stop?</label><select name="stop_reason" id="s{{ $run->id }}" class="form-select">@foreach(\App\Models\CapacityLog::STOP_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                <details class="more"><summary>More details (optional)</summary><label class="form-label mt-2" for="t{{ $run->id }}">Stopped earlier? At</label><input type="datetime-local" name="stopped_at" id="t{{ $run->id }}" class="form-control" min="{{ $run->started_at->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}">
                <label class="form-label mt-2" for="k{{ $run->id }}">Remarks</label><input name="remarks" id="k{{ $run->id }}" class="form-control" maxlength="255"></details>
                <button class="btn btn-danger btn-lg w-100">Stop now</button>
            </form></details>
        </div>
        @endif
    </div>
    @endforeach
</div>
