@extends('layouts.app')
@section('title', 'Dashboard · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>{{ $admin->isSuper() ? 'All fees' : ($admin->body->name ?? 'Dashboard') }}</h1>
<p class="muted">{{ $session ? 'Session '.$session->name : 'No active session' }}</p>

@if ($admin->isSuper())
    <div class="stats" style="margin-bottom: 1rem">
        <div class="card"><strong>{{ number_format($studentCount) }}</strong>Students on the list</div>
        <div class="card"><strong>{{ number_format($activatedCount) }}</strong>Accounts activated</div>
    </div>
@endif

@forelse ($lines as $line)
    <div class="card">
        <strong>{{ $line['fee']->name }}</strong>
        <span class="muted">{{ \App\Support\Money::naira($line['fee']->amount_kobo) }}</span>
        <div class="stats" style="margin-top: .5rem">
            <div class="card"><strong>{{ \App\Support\Money::naira($line['collected']) }}</strong>Total collected</div>
            <div class="card"><strong>{{ number_format($line['paid']) }}</strong>Students paid</div>
            <div class="card">
                <strong>{{ number_format($line['unpaid']) }}</strong>
                <a href="{{ route('admin.defaulters.index', ['fee' => $line['fee']->id]) }}">Not yet paid</a>
            </div>
        </div>
        <div class="meter" role="img" aria-label="{{ $line['percent'] }} percent of students have paid"><span style="width: {{ $line['percent'] }}%"></span></div>
        <p class="muted" style="margin: .3rem 0 0">{{ $line['paid'] }} of {{ $line['paid'] + $line['unpaid'] }} students have paid ({{ $line['percent'] }}%)</p>
    </div>
@empty
    <div class="card">Nothing to show yet. An administrator needs to set an active session and fees.</div>
@endforelse

@if ($session)
    @include('admin.charts.daily')

    @if ($admin->isSuper() && $lines->count() > 1)
        @php($maxCollected = max(1, $lines->max('collected')))
        <div class="card">
            <strong>Collected per fee</strong>
            @foreach ($lines as $line)
                <div style="margin-top: .6rem">
                    <div class="fee"><span>{{ $line['fee']->name }}</span><span>{{ \App\Support\Money::naira($line['collected']) }}</span></div>
                    <div class="hbar" style="width: {{ (int) round($line['collected'] / $maxCollected * 100) }}%"></div>
                </div>
            @endforeach
        </div>
    @endif
@endif

<p>
    <a class="btn" href="{{ route('admin.payments.index') }}">View payments</a>
    <a class="btn secondary" href="{{ route('admin.defaulters.index') }}">Not yet paid</a>
    @if ($admin->isSuper())
        <a class="btn secondary" href="{{ route('admin.students.import') }}">Import student list</a>
    @endif
</p>
@endsection
