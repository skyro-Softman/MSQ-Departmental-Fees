@extends('layouts.app')
@section('title', 'Add body admin · Departmental Fee Payment Portal')
@section('content')
<h1>Add a body admin</h1>
<form method="post" action="{{ route('admin.accounts.store') }}" class="card">
    @csrf
    <label for="name">Name</label>
    <input id="name" name="name" value="{{ old('name') }}" required>
    @error('name')<p class="error">{{ $message }}</p>@enderror

    <label for="email">Email address</label>
    <input id="email" name="email" type="email" value="{{ old('email') }}" required>
    @error('email')<p class="error">{{ $message }}</p>@enderror

    <label for="body_id">Body</label>
    <select id="body_id" name="body_id" required>
        @foreach ($bodies as $b)
            <option value="{{ $b->id }}" @selected(old('body_id') == $b->id)>{{ $b->code }}: {{ $b->name }}</option>
        @endforeach
    </select>
    <p class="muted">This admin will only ever see this body's payments.</p>
    @error('body_id')<p class="error">{{ $message }}</p>@enderror

    <label for="password">Starting password</label>
    <input id="password" name="password" type="text" minlength="10" autocomplete="off" required>
    <p class="muted">At least 10 characters.</p>
    @error('password')<p class="error">{{ $message }}</p>@enderror

    <button class="full">Create account</button>
</form>
<p><a href="{{ route('admin.accounts.index') }}">Back to admin accounts</a></p>
@endsection
