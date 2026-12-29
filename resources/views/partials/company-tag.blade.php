{{-- Short company name, only while both companies are shown together. Needs $of (a record with an entity) --}}
@if($of->entity && !app(\App\Services\EntityContext::class)->selected() && app(\App\Services\EntityContext::class)->options()->count() > 1)<span class="company-tag" data-no-translate>{{ $of->entity->short_name ?: $of->entity->name }}</span>@endif
