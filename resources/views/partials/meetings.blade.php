{{-- Meeting notes of any record, with a button to write new ones about it.
     @include('partials.meetings', ['of' => $vendor, 'from' => 'vendor_id']) ; $from is a key of Meeting::FROM --}}
@can('pm.meetings.view')
<div class="card"><div class="card-header"><span>Meeting notes (MOM)</span>@can('pm.meetings.manage')<a href="{{ route('meetings.create', [$from => $of->id]) }}" class="btn btn-sm btn-light border"><i class="bi bi-plus-lg"></i> Write notes</a>@endcan</div>
<div class="list-rows">@forelse($of->meetings->take(8) as $m)<a href="{{ route('meetings.show', $m) }}" class="list-row"><span class="grow"><span data-no-translate>{{ $m->title }}</span><small class="d-block text-muted">{{ show_date($m->held_at) }}</small></span></a>@empty<p class="p-3 mb-0 text-muted">No meeting notes yet.</p>@endforelse</div></div>
@endcan
