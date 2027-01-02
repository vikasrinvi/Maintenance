@include('partials.paper', ['title' => $m->meeting_no])
<div class="top"><div><h1>{{ $m->entity?->name ?? setting('pm.company_name') }}</h1>Maintenance department</div><div class="r"><strong>MINUTES OF MEETING</strong><br>{{ $m->meeting_no }}<br>{{ show_datetime($m->held_at) }}</div></div>
<p><strong>Subject:</strong> {{ $m->title }}@if($m->place)<br><strong>Place:</strong> {{ $m->place }}@endif @if($m->assets->isNotEmpty())<br><strong>Machine:</strong> {{ $m->assets->map(fn ($a) => $a->name . ' (' . $a->asset_code . ')')->join(', ') }}@endif @if($m->department)<br><strong>Department:</strong> {{ $m->department->name }}@endif @if($m->next_on)<br><strong>Next meeting:</strong> {{ show_date($m->next_on) }}@endif @if($m->vendor)<br><strong>Supplier:</strong> {{ $m->vendor->name }}@endif</p>
<h2>Present</h2><pre>{{ $m->people }}</pre>
@if($m->discussion)<h2>Discussion</h2><pre>{{ $m->discussion }}</pre>@endif
@if($m->decision)<h2>Decision</h2><pre>{{ $m->decision }}</pre>@endif
@if($m->actions->isNotEmpty())<h2>Action points</h2><table><thead><tr><th>No.</th><th>Work</th><th>Person</th><th>By</th><th>Done</th></tr></thead><tbody>@foreach($m->actions as $n => $a)<tr><td>{{ $n + 1 }}</td><td>{{ $a->task }}</td><td>{{ $a->person }}</td><td>{{ show_date($a->due_date) }}</td><td>{{ $a->done_at ? show_date($a->done_at) : '' }}</td></tr>@endforeach</tbody></table>@endif
<div class="sign"><span>Written by {{ $m->creator?->name }}</span><span>Head of department</span></div></body></html>
