@extends('layouts.app')
@section('title', 'My receipts · Departmental Fee Payment Portal')
@section('content')
<h1 class="page-title">My receipts</h1>

@forelse ($receipts as $r)
    <div class="feecard">
        <div class="fee-row">
            <strong class="fee-name">{{ $r->receipt_code }}</strong>
            <a class="btn secondary small" href="{{ route('receipts.download', $r) }}">PDF</a>
        </div>
        <div class="muted">
            {{ $r->item->fee->name }} · {{ \App\Support\Money::naira($r->item->amount_kobo) }}<br>
            Session {{ $r->item->payment->session->name }} · {{ $r->issued_at->format('d-m-Y H:i') }}
        </div>
    </div>
@empty
    <div class="card">You have no receipts yet. They appear here as soon as a payment is confirmed.</div>
@endforelse
@endsection
