@include('receipts._receipt', ['theme' => [
    'color' => '#1a237e',
    'headingColor' => '#1f2937',
    'headingCase' => 'normal',
    'logos' => false,                       // no logos on the paper original or in Figure 15
    'title' => 'CASH RECEIPT',
    'subtitle' => '(A PUBLICATION OF THE SCHOOL OF TECHNOLOGY, FEDERAL POLYTECHNIC, IDAH)',
    'publication' => true,
    'dateLabel' => 'Date',
    'purposeLabel' => 'Being Payment for:',
    'purpose' => 'JASE (journal fee, '.$session->name.')',
    'amountStyle' => 'total',
    'koboSuffix' => ' K',
    'note' => 'Paid in full (no advance or balance)',
    'bottom' => ['amount', 'qr', 'sig0'],
    'widths' => [40, 22, 38],
]])
