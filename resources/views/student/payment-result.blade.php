@extends('layouts.app')
@section('title', 'Payment · Departmental Fee Payment Portal')
@if ($payment->status === 'pending')
    @push('head')<meta http-equiv="refresh" content="6">@endpush
@endif
@section('content')
@if ($payment->status === 'successful')
    <div class="tick" aria-hidden="true">✓</div>
    <h1 class="center" style="color: var(--green)">Payment successful</h1>
    <p class="muted center" style="margin-top: -.6rem">{{ $payment->paid_at->format('d-m-Y · H:i') }}</p>

    @foreach ($payment->items as $item)
        <div class="feecard center">
            <div class="strong" style="color: var(--navy)">Receipt no. {{ $item->receipt->receipt_code ?? 'being issued' }}</div>
            <div class="muted">{{ $item->fee->name }} · {{ \App\Support\Money::naira($item->amount_kobo) }}</div>
            @if ($item->receipt)
                <img src="{{ app(\App\Services\ReceiptService::class)->qr($item->receipt) }}" alt="QR code to verify this receipt" width="96" height="96" style="margin-top: .4rem">
                <div class="muted" style="font-style: italic">Scan to verify</div>
                <a class="btn full" href="{{ route('receipts.download', $item->receipt) }}">Download receipt (PDF)</a>
            @endif
        </div>
    @endforeach
    <a class="btn secondary full" href="{{ route('dashboard') }}">Back to dashboard</a>

@elseif ($payment->status === 'pending')
    <h1>Confirming your payment</h1>
    <div class="card">
        <p style="margin-top: 0">This page refreshes by itself. Do not pay again. If you were charged, your receipt appears here as soon as the payment is confirmed.</p>
        <p class="muted" style="margin-bottom: 0">Reference {{ $payment->reference }}</p>
    </div>
    <p><a href="{{ route('dashboard') }}">Back to dashboard</a></p>

@else
    <div class="tick bad" aria-hidden="true">✗</div>
    <h1 class="center" style="color: var(--red)">Payment not completed</h1>
    <div class="card">
        <p style="margin-top: 0">This payment did not go through, and you have not been charged for it. You can try again.</p>
        <p class="muted" style="margin-bottom: 0">Reference {{ $payment->reference }}</p>
    </div>
    <a class="btn green full" href="{{ route('checkout') }}">Try again</a>
@endif
@endsection
