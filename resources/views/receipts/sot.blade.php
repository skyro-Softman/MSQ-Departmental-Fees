@include('receipts._receipt', ['theme' => [
    'color' => '#c2185b',
    'title' => 'PAYMENT RECEIPT',
    'addressUpper' => true,
    'levelTopRight' => false,
    'withDepartment' => true,
    'koboSuffix' => ' K',
    'bottom' => ['amount', 'qr', 'sig0'],
    'widths' => [40, 22, 38],
]])
