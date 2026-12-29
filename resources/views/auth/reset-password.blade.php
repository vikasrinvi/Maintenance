@extends('layouts.guest')
@section('title', 'Set new password')
@section('content')
<div class="login-wrap"><div class="login-card">
    <h1 class="h5 mb-3">Set a new password</h1>
    <form method="POST" action="{{ route('password.update') }}">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label class="form-label" for="email">Email</label>
        <input type="email" name="email" id="email" class="form-control" value="{{ old('email', $email) }}" required>
        @error('email')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        <label class="form-label mt-3" for="password">New password (at least 8 characters)</label>
        <input type="password" name="password" id="password" class="form-control" minlength="8" required autocomplete="new-password">
        @error('password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        <label class="form-label mt-3" for="password_confirmation">Repeat new password</label>
        <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required autocomplete="new-password">
        <button class="btn btn-primary w-100 mt-3">Save password</button>
    </form>
</div></div>
@endsection
