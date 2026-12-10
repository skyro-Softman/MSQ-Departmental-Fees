<?php

namespace App\Http\Controllers\Student;

use App\Exceptions\CheckoutException;
use App\Exceptions\GatewayException;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    /** The checkout summary: fees, gateway charge, total. Nothing is created here. */
    public function summary()
    {
        $student = auth('student')->user();
        $session = AcademicSession::active();

        if (! $session) {
            return redirect()->route('dashboard')->with('error', 'No academic session is active yet.');
        }

        $quote = $this->payments->quote($student, $session);

        if ($quote['fees']->isEmpty()) {
            return redirect()->route('dashboard')->with('status', 'You have paid every fee for this session.');
        }

        return view('student.checkout', ['session' => $session] + $quote);
    }

    /** Creates the pending payment and sends the student to the gateway. No amount is read from the request. */
    public function start(): RedirectResponse
    {
        try {
            $payment = $this->payments->startCheckout(auth('student')->user());
        } catch (CheckoutException $e) {
            return redirect()->route('dashboard')->with('error', $e->getMessage());
        }

        return redirect()->away($payment->checkout_url);
    }

    /** Where the gateway sends the browser back. Shows Pending, then Paid once confirmed. */
    public function callback(Request $request)
    {
        $reference = (string) ($request->query('reference') ?: $request->query('trxref'));

        // Scoped to the logged-in student: someone else's reference is a 404.
        $payment = Payment::where('reference', $reference)
            ->where('student_id', auth('student')->id())
            ->firstOrFail();

        // The webhook may not have arrived yet (or cannot reach a local machine). Ask the gateway
        // directly, but no more than once every few seconds however often the page refreshes.
        if ($payment->status === Payment::PENDING && Cache::add("callback-verify:{$payment->id}", 1, 5)) {
            try {
                $this->payments->handleVerified($payment);
            } catch (GatewayException $e) {
                report($e);
            }
        }

        $payment->refresh()->load('items.fee', 'items.receipt');

        return view('student.payment-result', ['payment' => $payment]);
    }
}
