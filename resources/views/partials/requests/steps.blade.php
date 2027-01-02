{{-- Five steps in a line, and in plain words who has to do something now. Needs $r and $stages --}}
@php
    use App\Services\RequestTrackingService as Track;
    $groups = [['Asked', ['raised']], ['Checked', ['inspection', 'assessment']], ['Approved', ['approval']], ['Repair', ['assignment', 'repair']], ['Tested and closed', ['verification', 'closed']]];
    $stage = Track::stageFor($r->status); $dead = in_array($r->status, ['rejected', 'cancelled']);
    $at = $r->status === 'closed' ? 5 : collect($groups)->search(fn ($g) => in_array($stage, $g[1]));
    $pending = Track::pendingWith($r);
    $what = ['inspection' => 'Somebody has to look at the problem.', 'assessment' => 'Write what to repair and what it costs.', 'approval' => $r->status === 'sent_back' ? 'There is a question. Please answer it.' : 'The cost has to be approved.', 'assignment' => 'A technician has to be chosen and start.', 'repair' => 'The repair is going on.', 'verification' => 'Test the work and close it.'][$stage] ?? null;
@endphp
@if(!$dead)
<ol class="steps">@foreach($groups as $i => [$name])<li class="{{ $i < $at ? 'done' : ($i === $at ? 'now' : '') }}"><b>{!! $i < $at ? '<i class="bi bi-check-lg"></i>' : $i + 1 !!}</b><span>{{ $name }}</span></li>@endforeach</ol>
@if($what && $r->isOpen())<p class="lead-note"><strong>Next:</strong> <span>{{ $what }}</span> @if($pending)<span class="d-block"><span>Waiting for</span> <strong>{{ $pending }}</strong></span>@endif
    @if($r->workOrder && in_array($stage, ['assignment', 'repair', 'verification']))@can('pm.workorders.view')<a href="{{ route('work-orders.show', $r->workOrder) }}" class="btn btn-success mt-2"><i class="bi bi-tools"></i> Open the repair job</a>@endcan @endif</p>@endif
@endif
