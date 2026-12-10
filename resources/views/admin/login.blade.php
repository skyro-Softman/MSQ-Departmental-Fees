@extends('layouts.app')
@section('title', 'Admin log in · Departmental Fee Payment Portal')
@section('content')
@include('partials.brand', ['subtitle' => 'Administrator log in'])
<form method="post" action="{{ route('admin.login') }}">
    @csrf
    <label for="email">Email address</label>
    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
    @error('email')<p class="error">{{ $message }}</p>@enderror

    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    @error('password')<p class="error">{{ $message }}</p>@enderror

    <button class="full">Log in</button>
</form>
<p class="center" style="margin-top: 1rem; font-size: .88rem"><a href="{{ route('admin.password.request') }}">Forgot password?</a></p>
@endsection
