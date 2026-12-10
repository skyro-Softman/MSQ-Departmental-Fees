@extends('layouts.app')
@section('title', 'Dashboard · Departmental Fee Payment Portal')

@section('hero')
    <div class="hero-top">
        <span class="hello">Hello, {{ \Illuminate\Support\Str::of($student->full_name)->explode(' ')->first() }}</span>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="link">Log out</button></form>
    </div>
    <div class="hero-sub">{{ $student->level }} · {{ config('fees.department') }}</div>
    @if ($session)<span class="session-pill">Session {{ $session->name }}</span>@endif
@endsection

@section('content')
@if (! $session)
    <div class="card">No academic session is active yet. Check back soon.</div>
@else
    @foreach ($fees as $fee)
        @php($paid = $paidFeeIds->contains($fee->id))
        @php($pending = ! $paid && $pendingFeeIds->contains($fee->id))
        <div class="feecard">
            <div class="fee-row">
                <strong class="fee-name">{{ $fee->name }}</strong>
                <span class="badge {{ $paid ? 'paid' : ($pending ? 'pending' : 'unpaid') }}">{{ $paid ? 'Paid ✓' : ($pending ? 'Pending' : 'Unpaid') }}</span>
            </div>
            <div class="fee-amt">{{ \App\Support\Money::nairaShort($fee->amount_kobo) }}</div>
            @if ($paid && $receiptsByFee->has($fee->id))
                <a class="btn secondary small" href="{{ route('receipts.download', $receiptsByFee[$fee->id]) }}">Receipt PDF</a>
            @elseif ($pending)
                <span class="muted">Payment being confirmed</span>
            @elseif (! $paid)
                <a class="btn small" href="{{ route('checkout') }}">Pay now</a>
            @endif
        </div>
    @endforeach

    @if ($quote && $quote['fees']->isNotEmpty())
        <a class="btn green full" href="{{ route('checkout') }}">Pay {{ \App\Support\Money::naira($quote['total']) }}</a>
        <p class="muted center" style="margin-top: .5rem">Covers {{ $quote['fees']->count() }} unpaid {{ $quote['fees']->count() === 1 ? 'fee' : 'fees' }}, including the payment processing charge.</p>
    @else
        <p class="muted center">You have paid every fee for this session.</p>
    @endif
@endif
@endsection
