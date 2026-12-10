@extends('layouts.app')
@section('title', 'Audit log · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>Audit log</h1>

<form method="get" class="toolbar">
    <div>
        <label for="action">Action</label>
        <select id="action" name="action">
            <option value="">All actions</option>
            @foreach ($actions as $a)
                <option value="{{ $a }}" @selected($action === $a)>{{ $a }}</option>
            @endforeach
        </select>
    </div>
    <button>Filter</button>
</form>

<div class="table-wrap">
<table>
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($logs as $log)
        <tr>
            <td>{{ $log->created_at->format('d-m-Y H:i') }}</td>
            <td>{{ $log->admin->name ?? 'System' }}</td>
            <td>{{ $log->action }}</td>
            <td><code style="word-break: break-word">{{ $log->details ? json_encode($log->details, JSON_UNESCAPED_SLASHES) : '' }}</code></td>
            <td>{{ $log->ip_address }}</td>
        </tr>
    @empty
        <tr><td colspan="5">Nothing recorded yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

<div class="pager">
    <span>@if ($logs->previousPageUrl())<a href="{{ $logs->previousPageUrl() }}">Newer</a>@endif</span>
    <span class="muted">{{ $logs->firstItem() ?? 0 }}–{{ $logs->lastItem() ?? 0 }} of {{ $logs->total() }}</span>
    <span>@if ($logs->nextPageUrl())<a href="{{ $logs->nextPageUrl() }}">Older</a>@endif</span>
</div>
@endsection
