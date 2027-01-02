<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Home') | {{ setting('pm.company_name', config('app.name')) }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" rel="stylesheet">
    @stack('styles')
</head>
<body>
@include('partials.navbar')

<main class="pm-content">
    @hasSection('page-title')
    @php
        // "Back" always goes one level up, never to a surprise
        $here = \App\Support\Menu::current();
        $section = $here ? (\App\Support\Menu::for(auth()->user())[$here] ?? null) : null;
        $up = request()->routeIs('section') || !$section || count($section[3]) < 2 ? ['Home', route('dashboard')] : [$section[0], route('section', $here)];
    @endphp
    <a href="@yield('back', $up[1])" class="back-link"><i class="bi bi-arrow-left"></i> <span>@yield('back-title', $up[0])</span></a>
    <div class="page-head">
        <h1>@yield('page-title')</h1>
        <div class="page-actions">@yield('page-actions')</div>
    </div>
    @endif

    @include('partials.validation-errors')
    @include('partials.page-tools')

    @yield('content')
</main>

@include('partials.footer')
<nav class="phone-bar" aria-label="Quick menu"><a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'on' : '' }}"><i class="bi bi-house-door-fill"></i><span>Home</span></a>@can('pm.requests.create')<a href="{{ route('requests.create') }}" class="{{ request()->routeIs('requests.create') ? 'on' : '' }}"><i class="bi bi-megaphone-fill"></i><span>Problem</span></a>@endcan<a href="{{ route('menu') }}" class="{{ request()->routeIs('menu') ? 'on' : '' }}"><i class="bi bi-grid-fill"></i><span>Menu</span></a></nav>
@include('partials.toast')

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
</body>
</html>
