@extends('layouts.app')
@section('title', 'Receipt not found · Departmental Fee Payment Portal')
@section('content')
<div class="verdict bad"><span class="tick bad" aria-hidden="true">✗</span><span>Receipt not found</span></div>
<p>This code does not match any receipt. Check the link or code. The receipt may be forged.</p>
<form method="post" action="{{ route('verify.lookup') }}">
    @csrf
    <label for="code">Enter receipt code</label>
    <input id="code" name="code" placeholder="NACOS-0999" autocapitalize="characters" required>
    <button class="full">Verify</button>
</form>
@endsection
