@extends('layouts.app')
@section('title', 'Edit student · Departmental Fee Payment Portal')
@section('content')
<h1>{{ $student->reg_no }}</h1>
<p class="muted">{{ ! $student->is_active ? 'Deactivated' : ($student->isActivated() ? 'Activated' : 'Not activated') }}</p>

<form method="post" action="{{ route('admin.students.update', $student) }}" class="card">
    @csrf @method('PUT')

    <label for="full_name">Full name (appears on receipts)</label>
    <input id="full_name" name="full_name" value="{{ old('full_name', $student->full_name) }}" required>
    @error('full_name')<p class="error">{{ $message }}</p>@enderror

    <label for="level">Level</label>
    <select id="level" name="level" required>
        @foreach ($levels as $l)
            <option value="{{ $l }}" @selected(old('level', $student->level) === $l)>{{ $l }}</option>
        @endforeach
    </select>
    @error('level')<p class="error">{{ $message }}</p>@enderror

    <label for="phone">Phone number</label>
    <input id="phone" name="phone" type="tel" value="{{ old('phone', $student->phone) }}" required>
    <p class="muted">This is what the student uses to activate. Check it before changing it.</p>
    @error('phone')<p class="error">{{ $message }}</p>@enderror

    <label for="email">Email (optional)</label>
    <input id="email" name="email" type="email" value="{{ old('email', $student->email) }}">
    @error('email')<p class="error">{{ $message }}</p>@enderror

    <button class="full">Save changes</button>
</form>

<div class="card">
    <form method="post" action="{{ route('admin.students.toggle', $student) }}">
        @csrf
        <button class="btn secondary">{{ $student->is_active ? 'Deactivate student' : 'Reactivate student' }}</button>
    </form>
    @if ($student->isActivated())
        <form method="post" action="{{ route('admin.students.reset-activation', $student) }}" style="margin-top: .75rem">
            @csrf
            <button class="btn secondary">Reset activation</button>
        </form>
        <p class="muted">Use this when a student has lost access to their email. They activate again with their reg. no. and phone number.</p>
    @endif
</div>
<p><a href="{{ route('admin.students.index') }}">Back to students</a></p>
@endsection
