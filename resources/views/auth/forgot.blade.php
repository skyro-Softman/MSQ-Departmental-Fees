@extends('layouts.app')
@section('title', 'Reset password · Departmental Fee Payment Portal')
@section('content')
@include('partials.brand', ['subtitle' => 'Reset your password'])
<form method="post" action="{{ route('password.email') }}">
    @csrf
    <label for="login">Registration number or email address</label>
    <input id="login" name="login" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" required autofocus>
    @error('login')<p class="error">{{ $message }}</p>@enderror
    <p class="muted" style="margin: .3rem 0 0">We email the reset link to the address on your account.</p>

    <button class="full">Email me a reset link</button>
</form>
<p class="center" style="margin-top: 1rem; font-size: .88rem"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
