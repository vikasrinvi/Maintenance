@extends('layouts.guest')
@section('title', 'Login')

@section('content')
<div class="login-wrap">
    <div class="login-card">
        <div class="login-brand">
            @php $logos = \App\Models\Entity::where('is_active', true)->orderBy('name')->get()->map->logoUrl()->filter(); @endphp
            @forelse($logos as $logo)<img src="{{ $logo }}" alt="" class="login-logo">@empty<span class="brand-icon"><i class="bi bi-gear-wide-connected"></i></span>@endforelse
            <div>
                <h1 class="h4 mb-0 fw-bold">Maintenance</h1>
                <small class="text-muted">{{ \App\Models\Entity::where('is_active', true)->orderBy('name')->pluck('name')->join(' · ') ?: setting('pm.company_name', config('app.name')) }}</small>
            </div>
        </div>

        <form method="POST" action="{{ route('language') }}" class="mt-3" data-no-translate>@csrf<button name="language" value="en" class="btn {{ app()->getLocale() === 'hi' ? 'btn-light border' : 'btn-primary' }}">English</button> <button name="language" value="hi" class="btn {{ app()->getLocale() === 'hi' ? 'btn-primary' : 'btn-light border' }}">हिंदी</button></form>
        <h2 class="h5 mt-3 mb-3">Log in</h2>

        <form method="POST" action="{{ route('login.attempt') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="em">Employee code or email</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input type="text" id="em" autocomplete="username" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}"  required autofocus>
                </div>
                @error('email')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="pw">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" id="pw" autocomplete="current-password" name="password" class="form-control"  required>
                </div>
            </div>
            <div class="form-check mb-3">
                <input type="checkbox" name="remember" class="form-check-input" id="remember">
                <label for="remember" class="form-check-label">Remember me</label>
                <a href="{{ route('password.request') }}" class="float-end small">Forgot password?</a>
            </div>
            <button class="btn btn-success btn-lg w-100"><i class="bi bi-box-arrow-in-right me-1"></i> Log in</button>
        </form>

        @if(config('app.env') === 'local' && (config('app.seed_demo_data') || \App\Services\Demo\ShowcaseService::active()))
        <div class="demo-logins mt-4">
            <div class="text-muted small mb-2">Demo accounts (password: <code>password</code>)</div>
            <div class="d-flex flex-wrap gap-1">
                @foreach(['admin', 'employee', 'depthead', 'inspector', 'expert', 'approver', 'supervisor', 'technician', 'safety', 'store', 'operator', 'compliance', 'manager', 'management'] as $demo)
                <button type="button" class="btn btn-outline-secondary btn-sm demo-login" data-email="{{ $demo }}@plant.com">{{ $demo }}</button>
                @endforeach
            </div>
        </div>
        @endif
    </div>
    <p class="text-center text-muted small mt-3">&copy; {{ date('Y') }} {{ \App\Models\Entity::where('is_active', true)->orderBy('name')->pluck('name')->join(' · ') ?: setting('pm.company_name', config('app.name')) }}</p>
</div>
@endsection
