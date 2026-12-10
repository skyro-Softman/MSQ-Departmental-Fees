@extends('layouts.app')
@section('title', 'Payments · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
@php($sessionName = $f['session'] === 'all' ? 'all sessions' : 'session '.($sessions->firstWhere('id', (int) $f['session'])->name ?? ''))
<h1>Payments: {{ $admin->isSuper() ? 'all fees' : $fees->pluck('name')->implode(', ') }} · {{ $sessionName }}</h1>

<div class="stats">
    <div class="card"><strong>{{ \App\Support\Money::naira($summary['collected']) }}</strong>Total collected</div>
    <div class="card"><strong>{{ number_format($summary['students']) }}</strong>Students paid</div>
    <div class="card"><strong>{{ number_format($summary['payments']) }}</strong>Payments</div>
    @if ($unpaid)
        <div class="card">
            <strong>{{ number_format($unpaid['count']) }}</strong>
            <a href="{{ route('admin.defaulters.index', ['fee' => $unpaid['fee']->id, 'session' => $f['session']]) }}">Not yet paid ({{ $unpaid['fee']->name }})</a>
        </div>
    @endif
</div>

<form method="get" class="card" style="margin-top: 1rem">
    <div class="toolbar" style="margin-bottom: 0">
        <div>
            <label for="session">Session</label>
            <select id="session" name="session">
                <option value="all" @selected($f['session'] === 'all')>All sessions</option>
                @foreach ($sessions as $s)
                    <option value="{{ $s->id }}" @selected($f['session'] === (string) $s->id)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="fee">Fee</label>
            <select id="fee" name="fee">
                <option value="">All fees</option>
                @foreach ($fees as $fee)
                    <option value="{{ $fee->id }}" @selected($f['fee'] === $fee->id)>{{ $fee->name }}</option>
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
            <label for="status">Status</label>
            <select id="status" name="status">
                @foreach (['successful' => 'Paid', 'pending' => 'Pending', 'failed' => 'Failed', 'abandoned' => 'Abandoned', 'all' => 'All'] as $value => $label)
                    <option value="{{ $value }}" @selected($f['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="toolbar" style="margin: .75rem 0 0">
        <div>
            <label for="from">From</label>
            <input id="from" type="date" name="from" value="{{ $f['from'] }}">
        </div>
        <div>
            <label for="to">To</label>
            <input id="to" type="date" name="to" value="{{ $f['to'] }}">
        </div>
        <div>
            <label for="q">Search</label>
            <input id="q" name="q" value="{{ $f['q'] }}" placeholder="Name, reg. no. or receipt no.">
        </div>
        <button>Filter</button>
    </div>
    @if ($errors->any())
        @foreach ($errors->all() as $message)<p class="error">{{ $message }}</p>@endforeach
    @endif
</form>

@if ($perFee->isNotEmpty())
    <div class="card">
        <strong>Totals per fee</strong>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Fee</th><th>Payments</th><th>Collected</th></tr></thead>
            <tbody>
            @foreach ($perFee as $row)
                <tr><td>{{ $row->fee_name }}</td><td>{{ $row->payments }}</td><td>{{ \App\Support\Money::naira((int) $row->total_kobo) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </div>
@endif

<p class="toolbar" style="margin-bottom: .5rem">
    <a class="btn secondary" href="{{ route('admin.payments.export', array_merge(request()->query(), ['format' => 'xlsx'])) }}">Export Excel</a>
    <a class="btn secondary" href="{{ route('admin.payments.export', array_merge(request()->query(), ['format' => 'csv'])) }}">Export CSV</a>
    <a class="btn secondary" href="{{ route('admin.payments.export', array_merge(request()->query(), ['format' => 'pdf'])) }}">Export PDF</a>
</p>

<div class="table-wrap">
<table>
    <thead>
        <tr><th>Name</th><th>Reg. no.</th><th>Level</th><th>Fee</th><th>Amount</th><th>Date and time</th><th>Receipt no.</th><th>Gateway reference</th><th>Status</th><th></th></tr>
    </thead>
    <tbody>
    @forelse ($items as $item)
        <tr>
            <td>{{ $item->payment->student->full_name }}</td>
            <td>{{ $item->payment->student->reg_no }}</td>
            <td>{{ $item->payment->student->level }}</td>
            <td>{{ $item->fee->name }}</td>
            <td>{{ \App\Support\Money::naira($item->amount_kobo) }}</td>
            <td>{{ ($item->payment->paid_at ?? $item->payment->created_at)->format('d-m-Y H:i') }}</td>
            <td>{{ $item->receipt->receipt_code ?? '' }}</td>
            <td><span class="muted">{{ $item->payment->reference }}</span></td>
            <td><span class="badge {{ $item->payment->status === 'successful' ? 'paid' : ($item->payment->status === 'pending' ? 'pending' : 'unpaid') }}">{{ $item->payment->status === 'successful' ? 'Paid' : ucfirst($item->payment->status) }}</span></td>
            <td>
                @if ($item->receipt)
                    <a href="{{ route('admin.receipts.download', $item->receipt) }}">Receipt</a><br>
                    <a href="{{ route('verify.show', $item->receipt->verify_token) }}">Verify</a>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="10">No payments match these filters.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

<div class="pager">
    <span>@if ($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif</span>
    <span class="muted">Showing {{ $items->firstItem() ?? 0 }}–{{ $items->lastItem() ?? 0 }} of {{ $items->total() }}</span>
    <span>@if ($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</span>
</div>
@endsection
