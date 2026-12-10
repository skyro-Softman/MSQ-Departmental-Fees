<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Services\ReceiptService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptController extends Controller
{
    /** A body admin can only fetch receipts of their own body; others are a 404 (BR-08). */
    public function download(int $receipt, ReceiptService $receipts): StreamedResponse
    {
        $found = Receipt::visibleTo(auth('admin')->user())->findOrFail($receipt);

        return $receipts->download($found);
    }
}
