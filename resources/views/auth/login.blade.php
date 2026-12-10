@extends('layouts.app')
@section('title', 'Log in · Departmental Fee Payment Portal')
@section('content')
@include('partials.brand')
<form method="post" action="{{ route('login') }}">
    @csrf
    <label for="login">Registration number or email address</label>
    <input id="login" name="login" value="{{ old('login') }}" placeholder="FPI/HND/SWD/25/009" autocomplete="username" autocapitalize="none" required autofocus>
    <p class="muted" style="margin: .25rem 0 0">Students: your registration number. Officers and administrators: your email address.</p>
    @error('login')<p class="error">{{ $message }}</p>@enderror

    <label for="password">Password</label>
    <input id="password" type="password" name="password" autocomplete="current-password" required>
    @error('password')<p class="error">{{ $message }}</p>@enderror

    <button class="full">Log in</button>
</form>
<p class="center" style="margin-top: 1rem; font-size: .88rem">
    <a href="{{ route('activate') }}">First time? Activate account</a><br>
    <a href="{{ route('password.request') }}">Forgot password?</a>
</p>
<div class="divider"></div>
<p class="center"><a class="strong" style="color: var(--navy)" href="{{ route('verify.form') }}">Verify a receipt</a></p>
@endsection
