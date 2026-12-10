<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\GatewayException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;

/** FR-19: payments that need a person. Pending too long, or flagged (mismatch, duplicate). */
class ExceptionController extends Controller
{
    public function index()
    {
        $cutoff = now()->subMinutes(config('fees.exception_after_minutes'));

        $payments = Payment::with('student', 'items.fee')
            ->where(function ($q) use ($cutoff) {
                $q->where(fn ($w) => $w->where('status', Payment::PENDING)->where('created_at', '<', $cutoff))
                    ->orWhere(fn ($w) => $w->whereNotNull('flag')->where('status', '!=', Payment::SUCCESSFUL));
            })
            ->orderByDesc('id')
            ->get();

        return view('admin.exceptions.index', ['payments' => $payments]);
    }

    public function recheck(Payment $payment, PaymentService $payments): RedirectResponse
    {
        try {
            $outcome = $payments->handleVerified($payment) ?? 'still pending at the gateway';
        } catch (GatewayException $e) {
            report($e);

            return back()->with('error', 'Could not reach the payment provider. Try again shortly.');
        }

        AuditLog::record('payment_rechecked', ['payment_id' => $payment->id, 'reference' => $payment->reference, 'outcome' => $outcome]);

        return back()->with('status', "Re-checked {$payment->reference}: {$outcome}.");
    }

    /** After a manual refund or other settlement outside the system. */
    public function resolve(Payment $payment, PaymentService $payments): RedirectResponse
    {
        abort_if($payment->status === Payment::SUCCESSFUL, 422, 'A successful payment cannot be dismissed.');

        $flag = $payment->flag;
        $payment->update(['flag' => null]);
        $payments->closeAsAbandoned($payment);

        AuditLog::record('payment_flag_resolved', ['payment_id' => $payment->id, 'reference' => $payment->reference, 'flag' => $flag]);

        return back()->with('status', "{$payment->reference} marked as handled.");
    }
}
