<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Body;
use App\Models\Fee;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FeeController extends Controller
{
    public function index()
    {
        return view('admin.fees.index', [
            'bodies' => Body::with(['fees' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.fees.form', ['fee' => new Fee(['is_active' => true]), 'bodies' => Body::orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'body_id' => ['required', 'exists:bodies,id'],
            'name' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'string', 'max:20'],
        ]);

        $fee = Fee::create([
            'body_id' => $data['body_id'],
            'name' => trim($data['name']),
            'amount_kobo' => $this->kobo($data['amount']),
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditLog::record('fee_created', [
            'fee_id' => $fee->id, 'name' => $fee->name,
            'amount_kobo' => $fee->amount_kobo, 'is_active' => $fee->is_active,
        ]);

        return redirect()->route('admin.fees.index')->with('status', "Fee “{$fee->name}” added.");
    }

    public function edit(Fee $fee)
    {
        return view('admin.fees.form', ['fee' => $fee->load('body'), 'bodies' => null]);
    }

    /**
     * FR-11: a new amount only affects payments created from now on. payment_items keeps its own
     * snapshot of the amount, so issued receipts never change.
     */
    public function update(Request $request, Fee $fee): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'string', 'max:20'],
        ]);

        $before = $fee->only(['name', 'amount_kobo', 'is_active']);

        $fee->update([
            'name' => trim($data['name']),
            'amount_kobo' => $this->kobo($data['amount']),
            'is_active' => $request->boolean('is_active'),
        ]);

        $after = $fee->only(['name', 'amount_kobo', 'is_active']);

        if ($before !== $after) {
            AuditLog::record('fee_updated', ['fee_id' => $fee->id, 'before' => $before, 'after' => $after]);
        }

        return redirect()->route('admin.fees.index')->with('status', 'Fee saved. It applies to new payments only.');
    }

    private function kobo(string $input): int
    {
        $kobo = Money::toKobo($input);

        if ($kobo === null || $kobo < 100) {
            throw ValidationException::withMessages([
                'amount' => 'Enter an amount in naira, at least 1, with up to two decimal places (for example 700 or 700.50).',
            ]);
        }

        return $kobo;
    }
}
