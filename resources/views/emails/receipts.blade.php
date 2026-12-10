<!doctype html>
<html>
<body style="font-family: Arial, sans-serif; color: #111; line-height: 1.5">
    <p>Hello {{ $payment->student->full_name }},</p>
    <p>Your payment was received. Your receipt PDFs are attached to this email, and you can always download them again from your dashboard.</p>
    <ul>
        @foreach ($payment->items as $item)
            @if ($item->receipt)
                <li>{{ $item->receipt->receipt_code }}: {{ $item->fee->name }}, {{ \App\Support\Money::naira($item->amount_kobo) }}</li>
            @endif
        @endforeach
    </ul>
    <p>Anyone can check that a receipt is genuine by scanning the QR code printed on it.</p>
    <p>This is an automated message. Please do not reply.</p>
</body>
</html>
