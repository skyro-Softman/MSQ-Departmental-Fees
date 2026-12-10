@extends('layouts.app')
@section('title', 'Genuine receipt · Departmental Fee Payment Portal')
@section('content')
<div class="verdict ok"><span class="tick" aria-hidden="true">✓</span><span>Genuine receipt</span></div>

<div class="facts">
    <div><small>Receipt no.</small><strong>{{ $receipt->receipt_code }}</strong></div>
    <div><small>Issued by</small><strong>{{ $receipt->body->code }}</strong></div>
    @if ($full)
        <div><small>Paid by</small><strong>{{ $receipt->item->payment->student->full_name }}</strong></div>
        <div><small>Reg. no.</small><strong>{{ $receipt->item->payment->student->reg_no }}</strong></div>
    @endif
    <div><small>Fee</small><strong>{{ $receipt->item->fee->name }}</strong></div>
    <div><small>Amount</small><strong>{{ \App\Support\Money::naira($receipt->item->amount_kobo) }}</strong></div>
    <div><small>Session</small><strong>{{ $receipt->item->payment->session->name }}</strong></div>
    <div><small>Date</small><strong>{{ ($receipt->item->payment->paid_at ?? $receipt->issued_at)->format('d-m-Y H:i') }}</strong></div>
</div>

@unless ($full)
    <p class="muted" style="margin-top: .8rem">To see who paid, scan the QR code printed on the receipt.</p>
@endunless
<p class="center" style="margin-top: 1rem"><a href="{{ route('verify.form') }}">Verify another receipt</a></p>
@endsection
