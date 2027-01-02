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
        <div class="run-head"><div class="grow"><strong data-no-translate>{{ $run->asset->name }}</strong><small data-no-translate>{{ collect([$run->asset->asset_code, $run->asset->department?->name])->filter()->join(' · ') }}</small></div><span class="run-state"><i class="bi bi-{{ $paused ? 'pause-fill' : 'play-fill' }}"></i> <span>{{ $paused ? 'Stopped' : 'Running' }}</span></span></div>
        <div class="run-job"><span data-no-translate>{{ collect([$run->process?->name, $run->item_name, $run->batch_no])->filter()->join(' · ') }}</span>@if($run->labour_count) · <span>{{ $run->labour_count }} labour</span>@endif</div>
        <div class="run-time" @if(!$paused) data-since="{{ now()->subMinutes($minutes)->toIso8601String() }}" @endif>{{ $human($minutes) }}</div>
        @if($standard)
        <div class="meter"><span class="{{ $minutes > $standard ? 'late' : '' }}" style="width:{{ min(100, round($minutes / $standard * 100)) }}%"></span></div>
        <div class="run-line">@if($minutes > $standard)<strong class="text-danger">{{ $human($minutes - $standard) }} late</strong>@else<span>{{ $human($standard - $minutes) }} left</span>@endif<span>Normal time {{ $human($standard) }}</span></div>
        @endif
        <div class="run-line"><span>Since {{ show_datetime($run->started_at) }}</span>@if($soFar)<span>Should be made by now: {{ indian_number($round($soFar)) }} {{ $run->unit }}</span>@endif</div>
        @if($paused)<div class="run-line"><strong>{{ \App\Models\MachineStop::REASONS[$run->pause_reason] ?? '' }}</strong><span>Since {{ show_datetime($run->paused_at) }}</span></div>@endif
        @if($mayStop)
        <div class="run-acts">
            @if($paused)<form method="POST" action="{{ route('production.resume', $run) }}">@csrf<button class="btn btn-success w-100"><i class="bi bi-play-fill"></i> <span>Start again</span></button></form>
            @else<details><summary class="btn btn-warning"><i class="bi bi-pause-fill"></i> <span>Stop</span></summary>
            <form method="POST" action="{{ route('production.pause', $run) }}" class="stop-form" data-rate="{{ $run->ratedPerHour() }}" data-unit="{{ $run->unit }}" data-minutes="{{ $minutes }}">@csrf
                <span class="form-label">Why does it stop?</span><div class="reason-list">@foreach(\App\Models\MachineStop::REASONS as $k => $v)<label><input type="radio" name="reason" value="{{ $k }}" required><span>{{ $v }}</span></label>@endforeach</div>
                @include('production._stop-fields', ['id' => 'p' . $run->id, 'must' => false])
                <button class="btn btn-warning btn-lg w-100">Stop now</button></form></details>@endif
            <details><summary class="btn btn-danger"><i class="bi bi-stop-fill"></i> <span>Finish</span></summary>
            <form method="POST" action="{{ route('production.stop', $run) }}" class="stop-form" data-rate="{{ $run->ratedPerHour() }}" data-unit="{{ $run->unit }}" data-minutes="{{ $minutes }}" @if($paused) data-paused="1" @endif>@csrf<input type="hidden" name="stop_reason" value="completed">
                @include('production._stop-fields', ['id' => 'f' . $run->id, 'must' => true])
                <button class="btn btn-danger btn-lg w-100">Finish now</button>
            </form></details>
        </div>
        @endif
    </div>
    @endforeach
</div>
