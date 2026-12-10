@extends('layouts.app')
@section('title', 'Move levels · Departmental Fee Payment Portal')
@section('content')
<h1>Move students to a new level</h1>

<div class="card">
    @foreach ($levels as $l)
        <div class="fee"><span>{{ $l }}</span><span class="muted">{{ $counts[$l] ?? 0 }} students</span></div>
    @endforeach
</div>

<form method="post" action="{{ route('admin.students.levels.move') }}" class="card">
    @csrf
    <label for="from">Move everyone in</label>
    <select id="from" name="from" required>
        @foreach ($levels as $l)<option value="{{ $l }}" @selected(old('from') === $l)>{{ $l }}</option>@endforeach
    </select>
    <label for="to">to</label>
    <select id="to" name="to" required>
        @foreach ($levels as $l)<option value="{{ $l }}" @selected(old('to') === $l)>{{ $l }}</option>@endforeach
    </select>
    @error('from')<p class="error">{{ $message }}</p>@enderror
    @error('to')<p class="error">{{ $message }}</p>@enderror
    <p class="muted">Work from the top down so groups do not merge: HND I to HND II first, then ND II to HND I (only for students admitted to HND), then ND I to ND II. Deactivate graduates from their edit page.</p>
    <button class="full">Move students</button>
</form>
<p><a href="{{ route('admin.students.index') }}">Back to students</a></p>
@endsection
