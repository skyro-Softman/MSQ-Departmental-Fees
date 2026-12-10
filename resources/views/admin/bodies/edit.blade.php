@extends('layouts.app')
@section('title', 'Edit '.$body->code.' · Departmental Fee Payment Portal')
@section('content')
<h1>{{ $body->code }} details</h1>
<p class="muted">Receipt prefix ({{ $body->receipt_prefix }}) and the receipt counter cannot be edited.</p>

<form method="post" action="{{ route('admin.bodies.update', $body) }}" class="card">
    @csrf @method('PUT')

    <label for="name">Name on receipts</label>
    <input id="name" name="name" value="{{ old('name', $body->name) }}" required>
    @error('name')<p class="error">{{ $message }}</p>@enderror

    <label for="address">Address block</label>
    <textarea id="address" name="address" rows="3" style="width: 100%; font: inherit; padding: .65rem .75rem; color: var(--ink); background: var(--bg); border: 1px solid var(--line); border-radius: 6px">{{ old('address', $body->address) }}</textarea>
    @error('address')<p class="error">{{ $message }}</p>@enderror

    <label for="gateway_subaccount">Paystack subaccount code</label>
    <input id="gateway_subaccount" name="gateway_subaccount" value="{{ old('gateway_subaccount', $body->gateway_subaccount) }}" placeholder="ACCT_xxxxxxxx">
    @error('gateway_subaccount')<p class="error">{{ $message }}</p>@enderror

    <label for="signatory_title">First signature: title</label>
    <input id="signatory_title" name="signatory_title" value="{{ old('signatory_title', $body->signatory_title) }}">
    <label for="signatory_name">First signature: name</label>
    <input id="signatory_name" name="signatory_name" value="{{ old('signatory_name', $body->signatory_name) }}">

    <label for="second_signatory_title">Second signature: title (optional)</label>
    <input id="second_signatory_title" name="second_signatory_title" value="{{ old('second_signatory_title', $body->second_signatory_title) }}">
    <label for="second_signatory_name">Second signature: name (optional)</label>
    <input id="second_signatory_name" name="second_signatory_name" value="{{ old('second_signatory_name', $body->second_signatory_name) }}">

    <button class="full">Save details</button>
</form>
<p><a href="{{ route('admin.fees.index') }}">Back to fees</a></p>
@endsection
