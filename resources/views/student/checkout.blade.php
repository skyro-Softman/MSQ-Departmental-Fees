@extends('layouts.app')
@section('title', 'Confirm payment · Departmental Fee Payment Portal')
@section('content')
<h1 class="page-title">Confirm payment</h1>

<div class="sumcard">
    <div class="row"><span>Session</span><span>{{ $session->name }}</span></div>
    @foreach ($fees as $fee)
        <div class="row"><span>{{ $fee->name }}</span><span>{{ \App\Support\Money::naira($fee->amount_kobo) }}</span></div>
    @endforeach
    <hr>
    <div class="row"><span>Fee amount</span><span>{{ \App\Support\Money::naira($fee_total) }}</span></div>
    <div class="row"><span>Gateway charge</span><span>{{ \App\Support\Money::naira($charge) }}</span></div>
    <hr>
    <div class="row total"><span>Total to pay</span><span>{{ \App\Support\Money::naira($total) }}</span></div>
</div>

<p class="muted center" style="font-style: italic">The gateway charge is added to cover payment processing. Each body receives its full fee.</p>

<form method="post" action="{{ route('pay') }}">
    @csrf
    <button class="btn green full">Pay {{ \App\Support\Money::naira($total) }}</button>
</form>
<p class="muted center" style="margin: .8rem 0 .3rem">Secured checkout by Paystack</p>
<p class="center strong"><a href="{{ route('dashboard') }}">Cancel</a></p>
@endsection
