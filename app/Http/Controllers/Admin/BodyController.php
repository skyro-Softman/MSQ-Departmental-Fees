<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Body;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Receipt heading, signatories and the Paystack subaccount. Code, prefix and counter are not editable. */
class BodyController extends Controller
{
    private const FIELDS = [
        'name', 'address', 'gateway_subaccount',
        'signatory_title', 'signatory_name', 'second_signatory_title', 'second_signatory_name',
    ];

    public function edit(Body $body)
    {
        return view('admin.bodies.edit', ['body' => $body]);
    }

    public function update(Request $request, Body $body): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'gateway_subaccount' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_]+$/'],
            'signatory_title' => ['nullable', 'string', 'max:60'],
            'signatory_name' => ['nullable', 'string', 'max:100'],
            'second_signatory_title' => ['nullable', 'string', 'max:60'],
            'second_signatory_name' => ['nullable', 'string', 'max:100'],
        ]);

        $before = $body->only(self::FIELDS);
        $body->update(array_intersect_key($data, array_flip(self::FIELDS)));
        $after = $body->only(self::FIELDS);

        if ($before !== $after) {
            AuditLog::record('body_updated', ['body' => $body->code, 'before' => $before, 'after' => $after]);
        }

        return redirect()->route('admin.fees.index')->with('status', "{$body->code} details saved.");
    }
}
