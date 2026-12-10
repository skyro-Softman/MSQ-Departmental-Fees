@extends('layouts.app')
@section('title', 'Exceptions · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>Payments that need attention</h1>
<p class="muted">Pending for more than {{ config('fees.exception_after_minutes') }} minutes, or flagged. A flagged payment means money may have moved without a receipt being issued: check the Paystack dashboard before dismissing it.</p>

<div class="table-wrap">
<table>
    <thead><tr><th>Student</th><th>Reference</th><th>Total</th><th>Fees</th><th>Status</th><th>Started</th><th></th></tr></thead>
    <tbody>
    @forelse ($payments as $p)
        <tr>
            <td>{{ $p->student->full_name }}<br><span class="muted">{{ $p->student->reg_no }}</span></td>
            <td>{{ $p->reference }}</td>
            <td>{{ \App\Support\Money::naira($p->total_kobo) }}</td>
            <td>{{ $p->items->pluck('fee.name')->implode(', ') }}</td>
            <td>
                {{ ucfirst($p->status) }}
                @if ($p->flag)<br><strong class="error" style="font-size: inherit">{{ $p->flag === 'duplicate_payment' ? 'Duplicate payment' : 'Amount mismatch' }}</strong>@endif
            </td>
            <td>{{ $p->created_at->format('d-m-Y H:i') }}</td>
            <td>
                <form method="post" action="{{ route('admin.payments.recheck', $p) }}">@csrf<button class="link">Re-check</button></form>
                @if ($p->flag)
                    <form method="post" action="{{ route('admin.payments.resolve', $p) }}" style="margin-top: .4rem">@csrf<button class="link">Mark handled</button></form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7">Nothing needs attention.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
