@extends('layouts.app')
@section('title', 'Not yet paid · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>Not yet paid: {{ $f['fee']->name }}</h1>
<p class="muted">Active students with no successful payment of this fee for session {{ $f['session']->name }}.</p>

<form method="get" class="card">
    <div class="toolbar" style="margin-bottom: 0">
        <div>
            <label for="fee">Fee</label>
            <select id="fee" name="fee">
                @foreach ($fees as $fee)
                    <option value="{{ $fee->id }}" @selected($f['fee']->id === $fee->id)>{{ $fee->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="session">Session</label>
            <select id="session" name="session">
                @foreach ($sessions as $s)
                    <option value="{{ $s->id }}" @selected($f['session']->id === $s->id)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="level">Level</label>
            <select id="level" name="level">
                <option value="">All levels</option>
                @foreach ($levels as $l)
                    <option value="{{ $l }}" @selected($f['level'] === $l)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="q">Search</label>
            <input id="q" name="q" value="{{ $f['q'] }}" placeholder="Name or reg. no.">
        </div>
        <button>Filter</button>
    </div>
</form>

<p class="toolbar" style="margin-bottom: .5rem">
    <strong style="flex: 0 0 auto">{{ number_format($students->total()) }} students</strong>
    <a class="btn secondary" href="{{ route('admin.defaulters.export', array_merge(request()->query(), ['format' => 'xlsx'])) }}">Export Excel</a>
    <a class="btn secondary" href="{{ route('admin.defaulters.export', array_merge(request()->query(), ['format' => 'csv'])) }}">Export CSV</a>
    <a class="btn secondary" href="{{ route('admin.defaulters.export', array_merge(request()->query(), ['format' => 'pdf'])) }}">Export PDF</a>
</p>

<div class="table-wrap">
<table>
    <thead>
        <tr>
            <th>Reg. no.</th><th>Name</th><th>Level</th>
            @if ($admin->isSuper())<th>Phone</th><th>Email</th>@endif
            <th>Account</th>
        </tr>
    </thead>
    <tbody>
    @forelse ($students as $s)
        <tr>
            <td>{{ $s->reg_no }}</td>
            <td>{{ $s->full_name }}</td>
            <td>{{ $s->level }}</td>
            @if ($admin->isSuper())<td>{{ $s->phone }}</td><td>{{ $s->email }}</td>@endif
            <td>{{ $s->isActivated() ? 'Activated' : 'Not activated' }}</td>
        </tr>
    @empty
        <tr><td colspan="{{ $admin->isSuper() ? 6 : 4 }}">Everyone has paid, or no student matches these filters.</td></tr>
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
