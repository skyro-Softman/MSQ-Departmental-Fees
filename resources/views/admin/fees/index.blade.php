@extends('layouts.app')
@section('title', 'Fees · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>Fees and bodies</h1>
<p><a class="btn" href="{{ route('admin.fees.create') }}">Add a fee</a></p>

@foreach ($bodies as $body)
    <div class="card">
        <div class="fee">
            <div>
                <strong>{{ $body->code }}</strong> <span class="muted">{{ $body->name }}</span><br>
                <span class="muted">
                    Receipts so far: {{ $body->last_receipt_no }} ·
                    Paystack subaccount: {{ $body->gateway_subaccount ?: 'not set' }}
                </span>
            </div>
            <a href="{{ route('admin.bodies.edit', $body) }}">Edit details</a>
        </div>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Fee</th><th>Amount</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($body->fees as $fee)
                <tr>
                    <td>{{ $fee->name }}</td>
                    <td>{{ \App\Support\Money::naira($fee->amount_kobo) }}</td>
                    <td>{{ $fee->is_active ? 'Active' : 'Inactive' }}</td>
                    <td><a href="{{ route('admin.fees.edit', $fee) }}">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="4">No fees for this body yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
@endforeach
@endsection
