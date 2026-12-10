@extends('layouts.app')
@section('title', 'Sessions · Departmental Fee Payment Portal')
@section('content')
<h1>Academic sessions</h1>

<form method="post" action="{{ route('admin.sessions.store') }}" class="card">
    @csrf
    <label for="name">New session</label>
    <input id="name" name="name" value="{{ old('name') }}" placeholder="2027/2028" required>
    @error('name')<p class="error">{{ $message }}</p>@enderror
    <button class="full">Add session</button>
</form>

@forelse ($sessions as $s)
    <div class="card fee">
        <div>
            <strong>{{ $s->name }}</strong>
            @if ($s->is_active)<br><span class="badge paid">Active</span>@endif
        </div>
        @unless ($s->is_active)
            <form method="post" action="{{ route('admin.sessions.activate', $s) }}">
                @csrf
                <button class="btn secondary">Make active</button>
            </form>
        @endunless
    </div>
@empty
    <div class="card">No sessions yet. Add the first one above and it becomes active.</div>
@endforelse
<p class="muted">Exactly one session is active. Students pay fees for the active session.</p>
@endsection
