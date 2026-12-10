@extends('layouts.app')
@section('title', 'Students · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>Students</h1>

<form method="get" class="toolbar">
    <div>
        <label for="q">Search</label>
        <input id="q" name="q" value="{{ $q }}" placeholder="Name or reg. no.">
    </div>
    <div>
        <label for="level">Level</label>
        <select id="level" name="level">
            <option value="">All levels</option>
            @foreach ($levels as $l)
                <option value="{{ $l }}" @selected($level === $l)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <button>Filter</button>
    <a class="btn secondary" href="{{ route('admin.students.import') }}">Import list</a>
    <a class="btn secondary" href="{{ route('admin.students.levels') }}">Move levels</a>
</form>

<div class="table-wrap">
<table>
    <thead><tr><th>Reg. no.</th><th>Name</th><th>Level</th><th>Phone</th><th>Account</th><th></th></tr></thead>
    <tbody>
    @forelse ($students as $s)
        <tr>
            <td>{{ $s->reg_no }}</td>
            <td>{{ $s->full_name }}</td>
            <td>{{ $s->level }}</td>
            <td>{{ $s->phone }}</td>
            <td>{{ ! $s->is_active ? 'Deactivated' : ($s->isActivated() ? 'Activated' : 'Not activated') }}</td>
            <td><a href="{{ route('admin.students.edit', $s) }}">Edit</a></td>
        </tr>
    @empty
        <tr><td colspan="6">No students found. <a href="{{ route('admin.students.import') }}">Import a student list</a>.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

<div class="pager">
    <span>@if ($students->previousPageUrl())<a href="{{ $students->previousPageUrl() }}">Previous</a>@endif</span>
    <span class="muted">Showing {{ $students->firstItem() ?? 0 }}–{{ $students->lastItem() ?? 0 }} of {{ $students->total() }}</span>
    <span>@if ($students->nextPageUrl())<a href="{{ $students->nextPageUrl() }}">Next</a>@endif</span>
</div>
@endsection
