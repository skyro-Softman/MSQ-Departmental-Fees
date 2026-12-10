@include('receipts._receipt', ['theme' => [
    'color' => '#1e88e5',
    'title' => 'CASH RECEIPT',
    'bottom' => ['sig0', 'amount', 'qr', 'sig1'],
    'widths' => [27, 30, 16, 27],
]])
