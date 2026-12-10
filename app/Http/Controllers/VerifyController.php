<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use Illuminate\Http\Request;

/** Public. Changes nothing. Never shows email, phone, gateway reference or any other payment. */
class VerifyController extends Controller
{
    private const WITH = ['body', 'item.fee', 'item.payment.student', 'item.payment.session'];

    public function form()
    {
        return view('verify.form');
    }

    /** Opened from the QR code. The token is 32 random characters, so valid links cannot be guessed. */
    public function show(string $token)
    {
        $receipt = preg_match('/^[A-Za-z0-9]{32}$/', $token)
            ? Receipt::with(self::WITH)->where('verify_token', $token)->first()
            : null;

        return $receipt
            ? view('verify.result', ['receipt' => $receipt, 'full' => true])
            : $this->notFound();
    }

    /**
     * Typed receipt code. Codes are sequential and easy to enumerate, so this answer leaves out the
     * student's name and reg. no.: it only says whether the receipt is genuine. The QR code gives the rest.
     */
    public function lookup(Request $request)
    {
        $code = strtoupper(trim((string) $request->input('code')));

        $receipt = preg_match('/^[A-Z]{2,10}-\d{1,8}$/', $code)
            ? Receipt::with(self::WITH)->where('receipt_code', $code)->first()
            : null;

        return $receipt
            ? view('verify.result', ['receipt' => $receipt, 'full' => false])
            : $this->notFound();
    }

    private function notFound()
    {
        return response()->view('verify.not-found', [], 404);
    }
}
