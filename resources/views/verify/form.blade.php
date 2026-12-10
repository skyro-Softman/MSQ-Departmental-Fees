@extends('layouts.app')
@section('title', 'Verify a receipt · Departmental Fee Payment Portal')
@section('content')
<h1 class="page-title">Verify a receipt</h1>
<p class="muted">Scan the QR code on the receipt, or type the receipt number printed on it.</p>
<form method="post" action="{{ route('verify.lookup') }}">
    @csrf
    <label for="code">Enter receipt code</label>
    <input id="code" name="code" value="{{ old('code') }}" placeholder="NACOS-0132" autocapitalize="characters" required autofocus>
    <button class="full">Verify</button>
</form>
<p class="center" style="margin-top: 1rem; font-size: .88rem"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
