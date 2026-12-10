@extends('layouts.app')
@php($isNew = ! $fee->exists)
@section('title', ($isNew ? 'Add fee' : 'Edit fee').' · Departmental Fee Payment Portal')
@section('content')
<h1>{{ $isNew ? 'Add a fee' : 'Edit '.$fee->name }}</h1>

<form method="post" action="{{ $isNew ? route('admin.fees.store') : route('admin.fees.update', $fee) }}" class="card">
    @csrf
    @unless ($isNew) @method('PUT') @endunless

    @if ($isNew)
        <label for="body_id">Collecting body</label>
        <select id="body_id" name="body_id" required>
            @foreach ($bodies as $b)
                <option value="{{ $b->id }}" @selected(old('body_id') == $b->id)>{{ $b->code }}: {{ $b->name }}</option>
            @endforeach
        </select>
        @error('body_id')<p class="error">{{ $message }}</p>@enderror
    @else
        <p class="muted">Collected by {{ $fee->body->code }}.</p>
    @endif

    <label for="name">Fee name</label>
    <input id="name" name="name" value="{{ old('name', $fee->name) }}" required>
    @error('name')<p class="error">{{ $message }}</p>@enderror

    <label for="amount">Amount (₦)</label>
    <input id="amount" name="amount" inputmode="decimal" value="{{ old('amount', $fee->amount_kobo ? \App\Support\Money::plain($fee->amount_kobo) : '') }}" required>
    @error('amount')<p class="error">{{ $message }}</p>@enderror
    @unless ($isNew)<p class="muted">A new amount applies to payments from now on. Receipts already issued do not change.</p>@endunless

    <label><input type="checkbox" name="is_active" value="1" style="width: auto" @checked(old('is_active', $fee->is_active))> Students can pay this fee</label>

    <button class="full">Save fee</button>
</form>
<p><a href="{{ route('admin.fees.index') }}">Back to fees</a></p>
@endsection
