@extends('layouts.guest')
@section('title', 'Forgot password')
@section('content')
<div class="login-wrap"><div class="login-card">
    <h1 class="h5 mb-2">Forgot your password?</h1>
    <p class="text-muted small">Enter your email and we will send you a link to set a new password.</p>
    @if(session('status'))<div class="alert alert-success small">{{ session('status') }}</div>@endif
    <form method="POST" action="{{ route('password.email') }}">@csrf
        <label class="form-label" for="email">Email</label>
        <input type="email" name="email" id="email" class="form-control" value="{{ old('email') }}" required autofocus>
        @error('email')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        <button class="btn btn-primary w-100 mt-3">Send reset link</button>
    </form>
    <a href="{{ route('login') }}" class="d-block text-center small mt-3">Back to sign in</a>
</div></div>
@endsection
