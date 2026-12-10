@extends('layouts.app')
@section('title', 'Activate account · Departmental Fee Payment Portal')
@section('content')
@include('partials.brand', ['subtitle' => 'Activate your account'])
<p class="muted">Use the registration number and phone number the department has on your record.</p>
<form method="post" action="{{ route('activate') }}">
    @csrf
    <label for="reg_no">Registration number</label>
    <input id="reg_no" name="reg_no" value="{{ old('reg_no') }}" autocapitalize="characters" required autofocus>
    @error('reg_no')<p class="error">{{ $message }}</p>@enderror

    <label for="phone">Phone number</label>
    <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" autocomplete="tel" required>
    @error('phone')<p class="error">{{ $message }}</p>@enderror

    <label for="email">Email address</label>
    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required>
    <p class="muted" style="margin: .2rem 0 0">Used for password resets and receipt copies.</p>
    @error('email')<p class="error">{{ $message }}</p>@enderror

    <label for="password">Choose a password</label>
    <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required>
    @error('password')<p class="error">{{ $message }}</p>@enderror

    <label for="password_confirmation">Repeat password</label>
    <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>

    <button class="full">Activate account</button>
</form>
<p class="center" style="margin-top: 1rem; font-size: .88rem"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
