{{-- Step-by-step tracker. Needs $r (request) and $stages (RequestTrackingService::stages) --}}
@php use App\Services\RequestTrackingService as Track; $pending = Track::pendingWith($r); @endphp
<div class="card">
    <div class="card-header"><span>Request tracking</span>
        @if($pending)<span class="small fw-normal">Now with <strong>{{ $pending }}</strong> for {{ Track::human((int) $r->stage_changed_at?->diffInMinutes(now(), true)) }}</span>@endif
    </div>
    <div class="card-body">
        @if($r->status === 'rejected' || $r->status === 'cancelled')
        <div class="alert alert-danger py-2 small"><strong>{{ status_label($r->status) }}</strong> on {{ show_datetime($r->closed_at) }}. {{ $r->closure_remarks }}</div>
        @endif
        <ol class="tracker">
            @foreach($stages as $key => $s)
            <li class="tracker-step {{ $s['state'] }}">
                <span class="tracker-icon"><i class="bi {{ $s['state'] === 'done' ? 'bi-check-lg' : $s['icon'] }}"></i></span>
                <div>
                    <strong>{{ $s['label'] }}</strong>
                    @if($s['state'] === 'current')<span class="badge text-bg-primary">{{ $r->status === 'sent_back' ? 'Sent back, waiting for reply' : 'Waiting' }}</span>
                    @elseif($s['state'] === 'skipped')<span class="small">Skipped{{ $r->is_emergency ? ' (emergency)' : '' }}</span>
                    @elseif($s['state'] === 'not_reached')<span class="small">Not reached</span>@endif
                    @if($s['by'])<div class="small">{{ $s['by'] }}</div>@endif
                    @if($s['remarks'])<div class="small text-muted">{{ \Illuminate\Support\Str::limit($s['remarks'], 180) }}</div>@endif
                    @if($s['files']->isNotEmpty())
                    <div class="tracker-files">@foreach($s['files'] as $file)<a class="file-chip" href="{{ $file->url }}" target="_blank" title="{{ $file->file_name }}"><i class="bi {{ $file->is_image ? 'bi-image' : 'bi-file-earmark-text' }}"></i><span>{{ \App\Models\Attachment::TYPES[$file->category] ?? status_label($file->category) }}: {{ $file->title }}</span></a>@endforeach</div>
                    @endif
                </div>
                <div class="tracker-time">
                    @if($s['left'])<div>{{ show_datetime($s['left']) }}</div>@elseif($s['state'] === 'current')<div>Since {{ show_datetime($s['entered']) }}</div>@endif
                    @if($s['minutes'] && $key !== 'raised' && $key !== 'closed')<div>Took {{ Track::human($s['minutes']) }}{{ $s['state'] === 'current' ? ' so far' : '' }}</div>@endif
                </div>
            </li>
            @endforeach
        </ol>
        <details class="border-top pt-3" @if($errors->has('note') || $errors->has('attachments.*')) open @endif><summary class="btn btn-outline-primary btn-sm">Add a remark or file</summary>
        <form method="POST" action="{{ route('requests.notes.store', $r) }}" enctype="multipart/form-data" class="mt-3">@csrf
            <label class="form-label" for="noteText">Remark</label>
            <textarea name="note" id="noteText" class="form-control mb-2" rows="2" placeholder="Visible to everyone who can open this request">{{ old('note') }}</textarea>
            @include('partials.step-files', ['type' => $r->status === 'closed' ? 'bill' : 'photo'])
            <button class="btn btn-outline-primary btn-sm mt-2">Add to request</button>
        </form></details>
    </div>
</div>
