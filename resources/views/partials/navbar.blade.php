{{-- Top: company name with switch, language, alerts, user. Below: the same sections as on Home (App\Support\Menu). --}}
@php
$user = auth()->user();
$context = app(\App\Services\EntityContext::class);
$companies = $context->options();
$picked = $context->selected() ?? ((int) session('entity_id') ?: null);
$company = $companies->firstWhere('id', $picked) ?? ($companies->count() === 1 ? $companies->first() : null);
$companyName = $company?->name ?? ($companies->isEmpty() ? $context->label() : $companies->map(fn ($c) => ucwords(strtolower($c->short_name ?: $c->name)))->join(' + '));
$sections = \App\Support\Menu::for($user);
$here = \App\Support\Menu::current();
$hindi = app()->getLocale() === 'hi';
@endphp
<header class="erp-head">
    <div class="erp-bar">
        @php $logo = $company ? $company->logoUrl() : $companies->map->logoUrl()->filter()->first(); @endphp
        <a class="erp-brand {{ $logo ? 'with-logo' : '' }}" href="{{ route('dashboard') }}" data-no-translate>@if($logo)<img src="{{ $logo }}" alt="" class="erp-logo">@endif<span><span class="erp-company-name">{{ $companyName }}</span><small>{{ $hindi ? 'मेंटेनेंस विभाग' : 'Maintenance department' }}</small></span></a>
        @if($companies->count() > 1)
        <button type="button" class="head-btn" data-bs-toggle="modal" data-bs-target="#companyModal"><i class="bi bi-building"></i> <span>Change company</span></button>
        @endif
        <div class="erp-tools">
            <form method="POST" action="{{ route('language') }}">@csrf<button name="language" value="{{ $hindi ? 'en' : 'hi' }}" class="head-btn" data-no-translate>{{ $hindi ? 'English' : 'हिंदी' }}</button></form>
            @include('partials.header')
        </div>
    </div>
    <nav class="sections" aria-label="Main menu">
        <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}"><i class="bi bi-house-door"></i><span>Home</span></a>
        @foreach($sections as $key => [$title, , $icon, $items])<a href="{{ count($items) === 1 ? $items[0][3] : route('section', $key) }}" class="{{ $here === $key ? 'active' : '' }}"><i class="bi {{ $icon }}"></i><span>{{ $title }}</span></a>@endforeach
    </nav>
</header>
@if(\App\Services\Demo\ShowcaseService::active())
<div class="demo-note"><strong>Demo data.</strong> <span>{{ \App\Models\CapacityLog::whereNotNull('batch_id')->exists() ? 'Machines, products and amounts are from your ERP. Hours, labour and repairs are samples.' : 'The machines are yours, the work and figures are samples.' }}</span>@php $made = \App\Models\Asset::withoutGlobalScopes()->where('is_demo', true)->value('entity_id'); @endphp @if($made)<span>Sample machines too:</span> <span data-no-translate>{{ $companies->firstWhere('id', $made)?->short_name }}</span>@endif @can('pm.settings.manage') <a href="{{ route('admin.erp.index') }}#demo">Remove it</a>@endcan</div>
@endif

@if($companies->count() > 1)
<div class="modal fade" id="companyModal" tabindex="-1" aria-labelledby="companyTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="companyTitle">Which company?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form method="POST" action="{{ route('entity.switch') }}" class="modal-body company-list">@csrf
        @foreach($companies as $c)<button name="entity_id" value="{{ $c->id }}" class="{{ $picked === $c->id ? 'on' : '' }}" data-no-translate><i class="bi {{ $picked === $c->id ? 'bi-check-circle-fill' : 'bi-circle' }}"></i>{{ $c->name }}</button>@endforeach
        <button name="entity_id" value="" class="{{ $picked ? '' : 'on' }}"><i class="bi {{ $picked ? 'bi-circle' : 'bi-check-circle-fill' }}"></i><span>{{ $companies->count() === 2 ? 'Both companies' : 'All companies' }}</span></button>
    </form>
</div></div></div>
@endif
