@extends('layouts.app')
@section('title', 'Choose a new password · Departmental Fee Payment Portal')
@section('content')
@include('partials.brand', ['subtitle' => 'Choose a new password'])
<form method="post" action="{{ route($isAdmin ? 'admin.password.update' : 'password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <input type="hidden" name="email" value="{{ old('email', $email) }}">
    @error('email')<p class="error">{{ $message }}</p>@enderror

    <label for="password">New password</label>
    <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required autofocus>
    @error('password')<p class="error">{{ $message }}</p>@enderror

    <label for="password_confirmation">Repeat password</label>
    <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>

    <button class="full">Save new password</button>
</form>
@endsection
