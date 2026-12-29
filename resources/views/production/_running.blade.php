{{-- Cards of what is running now. Needs $running --}}
@php $mayStop = auth()->user()->hasPermission('pm.production.manage'); @endphp
<div class="row g-3">
    @foreach($running as $run)
    @php $minutes = (int) $run->started_at->diffInMinutes(now()); $standard = $run->capacity_hours > 0 ? (int) ($run->capacity_hours * 60) : null; @endphp
    <div class="col-md-6 col-xl-4"><div class="run-card">
        <div class="d-flex justify-content-between gap-2"><strong>{{ $run->asset->asset_code }} – {{ $run->asset->name }}</strong><span class="badge text-bg-success align-self-start">Running</span></div>
        <div class="small text-muted">{{ collect([$run->asset->department?->name, $run->process?->name, $run->item_name, $run->job_no ? 'Job ' . $run->job_no : null, $run->batch_no ? 'Batch ' . $run->batch_no : null])->filter()->join(' · ') }}</div>
        <div class="run-time" data-since="{{ $run->started_at->toIso8601String() }}">{{ \App\Services\RequestTrackingService::human($minutes) }}</div>
        <div class="small text-muted">Since {{ show_datetime($run->started_at) }}{{ $run->operator ? ' · ' . $run->operator->name : '' }}</div>
        @if($standard)
        <div class="meter mt-2"><span class="{{ $minutes > $standard ? 'late' : '' }}" style="width:{{ min(100, round($minutes / $standard * 100)) }}%"></span></div>
        <div class="small {{ $minutes > $standard ? 'text-danger' : 'text-muted' }}">{{ $minutes > $standard ? \App\Services\RequestTrackingService::human($minutes - $standard) . ' over the standard time of ' : 'Standard time ' }}{{ $run->capacity_hours + 0 }} h</div>
        @endif
        @if($mayStop)
        <details class="mt-2"><summary class="btn btn-sm btn-danger">Stop</summary>
            <form method="POST" action="{{ route('production.stop', $run) }}" class="row g-2 mt-1">@csrf
                <div class="col-6"><label class="form-label small" for="o{{ $run->id }}">Output{{ $run->unit ? ' (' . $run->unit . ')' : '' }}</label><input type="number" step="0.01" min="0" name="output_quantity" id="o{{ $run->id }}" class="form-control form-control-sm" required></div>
                <div class="col-6"><label class="form-label small" for="t{{ $run->id }}">Stopped at</label><input type="datetime-local" name="stopped_at" id="t{{ $run->id }}" class="form-control form-control-sm" min="{{ $run->started_at->format('Y-m-d\TH:i') }}"></div>
                <div class="col-6"><label class="form-label small" for="s{{ $run->id }}">Reason</label><select name="stop_reason" id="s{{ $run->id }}" class="form-select form-select-sm">@foreach(\App\Models\CapacityLog::STOP_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="col-6"><label class="form-label small" for="k{{ $run->id }}">Remarks</label><input name="remarks" id="k{{ $run->id }}" class="form-control form-control-sm" maxlength="255"></div>
                <div class="col-12"><button class="btn btn-sm btn-danger">Stop now</button> <span class="form-text">Leave the time empty to stop now.</span></div>
            </form>
        </details>
        @endif
    </div></div>
    @endforeach
</div>
