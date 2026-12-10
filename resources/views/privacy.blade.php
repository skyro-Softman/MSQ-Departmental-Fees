@extends('layouts.app')
@section('title', 'Privacy notice · Departmental Fee Payment Portal')
@section('content')
<h1>Privacy notice</h1>
<p class="muted">Draft for the department's review. It describes what this system does with personal data, in line with the Nigeria Data Protection Act 2023.</p>

<div class="card">
    <h2 style="margin-top: 0">What we keep</h2>
    <p>Your name, registration number, level, phone number and email address, taken from the department's student list and what you enter when you activate your account. For every payment: which fees, the amount, the date and time, the payment reference and the receipt numbers.</p>

    <h2>Why</h2>
    <p>To let you pay the NACOS, School of Technology Students Association and JASE fees online, to issue receipts that can be checked, and to give each body a record of who has paid. Your phone number is used to confirm it is really you when you activate your account.</p>

    <h2>Who can see it</h2>
    <p>You can see your own payments and receipts. An officer of a body sees the payments for their own fee only. The department's system administrator can see all students and payments. Anyone holding a receipt can scan its QR code to confirm it is genuine: that page shows the receipt number, issuer, your name and registration number, the fee, amount, session and date. It never shows your phone number, email address or payment reference.</p>

    <h2>Card and bank details</h2>
    <p>You pay on Paystack's own page. This system never receives or stores your card or bank details. Paystack handles them under its own privacy policy.</p>

    <h2>How long we keep it</h2>
    <p>Payment and receipt records are kept as the departmental financial record and are not deleted by the system. Ask the department what retention period applies.</p>

    <h2>Your rights</h2>
    <p>You may ask the department to correct your details or to explain what is held about you. Contact the department's system administrator.</p>
</div>
<p><a href="{{ url()->previous() === url()->current() ? route('login') : url()->previous() }}">Back</a></p>
@endsection
