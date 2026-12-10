<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Receipt;
use App\Services\PaymentService;

class DashboardController extends Controller
{
    public function index(PaymentService $payments)
    {
        $student = auth('student')->user();
        $session = AcademicSession::active();
        $fees = Fee::with('body')->where('is_active', true)->orderBy('id')->get();

        $paidFeeIds = collect();
        $pendingFeeIds = collect();
        $quote = null;
        $receiptsByFee = collect();

        if ($session) {
            $own = fn ($q) => $q->where('student_id', $student->id)->where('session_id', $session->id);

            $paidFeeIds = PaymentItem::whereNotNull('paid_key')->whereHas('payment', $own)->pluck('fee_id');

            $pendingFeeIds = PaymentItem::whereHas('payment', fn ($q) => $own($q)->where('status', Payment::PENDING))
                ->pluck('fee_id');

            $quote = $payments->quote($student, $session);

            $receiptsByFee = Receipt::whereHas('item.payment', $own)->with('item')->get()->keyBy(fn ($r) => $r->item->fee_id);
        }

        return view('student.dashboard', compact('student', 'session', 'fees', 'paidFeeIds', 'pendingFeeIds', 'quote', 'receiptsByFee'));
    }
}
