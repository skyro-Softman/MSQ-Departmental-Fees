@extends('layouts.app')
@section('title', 'Change password · Departmental Fee Payment Portal')
@section('content')
<h1 class="page-title">Change your password</h1>
<form method="post" action="{{ route($isAdmin ? 'admin.account.password' : 'account.password') }}">
    @csrf @method('PUT')

    <label for="current_password">Current password</label>
    <input id="current_password" name="current_password" type="password" autocomplete="current-password" required autofocus>
    @error('current_password')<p class="error">{{ $message }}</p>@enderror

    <label for="password">New password</label>
    <input id="password" name="password" type="password" minlength="{{ $isAdmin ? 10 : 8 }}" autocomplete="new-password" required>
    <p class="muted" style="margin: .2rem 0 0">At least {{ $isAdmin ? 10 : 8 }} characters, and different from the current one.</p>
    @error('password')<p class="error">{{ $message }}</p>@enderror

    <label for="password_confirmation">Repeat new password</label>
    <input id="password_confirmation" name="password_confirmation" type="password" minlength="{{ $isAdmin ? 10 : 8 }}" autocomplete="new-password" required>

    <button class="full">Change password</button>
</form>

@unless ($isAdmin)
    <div class="divider"></div>
    <form method="post" action="{{ route('logout') }}">@csrf<button class="btn secondary full" style="margin-top: 0">Log out</button></form>
@endunless
@endsection
