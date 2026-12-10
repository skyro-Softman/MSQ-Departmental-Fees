<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Services\ReceiptService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptController extends Controller
{
    public function index()
    {
        $receipts = Receipt::whereHas('item.payment', fn ($q) => $q->where('student_id', auth('student')->id()))
            ->with('body', 'item.fee', 'item.payment.session')
            ->orderByDesc('id')
            ->get();

        return view('student.receipts', ['receipts' => $receipts]);
    }

    public function download(Receipt $receipt, ReceiptService $receipts): StreamedResponse
    {
        $receipt->load('item.payment');

        // Someone else's receipt looks exactly like one that does not exist.
        abort_unless($receipt->item->payment->student_id === auth('student')->id(), 404);

        return $receipts->download($receipt);
    }
}
