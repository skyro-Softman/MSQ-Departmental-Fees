<?php

return [

    'department' => 'Computer Science',

    'timezone' => 'Africa/Lagos',

    // Open decision #3 in the SRS: the registration number format.
    // Loose by default; tighten it once the department confirms the format.
    'reg_no_pattern' => '/^[A-Z0-9][A-Z0-9\/\-]{3,29}$/',

    'levels' => ['ND I', 'ND II', 'HND I', 'HND II'],

    // Paystack Nigeria local pricing, checked against paystack.com/pricing on 2 Dec 2026:
    // 1.5% + N100, the N100 waived below N2,500, total fee capped at N2,000.
    // Schools can apply for different pricing; change these values if Paystack grants it.
    'gateway' => [
        'rate_bps' => (int) env('GATEWAY_RATE_BPS', 150),                    // 150 = 1.5%
        'flat_kobo' => (int) env('GATEWAY_FLAT_KOBO', 10000),                // N100
        'flat_waived_below_kobo' => (int) env('GATEWAY_FLAT_WAIVED_BELOW_KOBO', 250000), // N2,500
        'cap_kobo' => (int) env('GATEWAY_CAP_KOBO', 200000),                 // N2,000
    ],

    // Email the receipts to the student after payment. Needs working SMTP (MAIL_* in .env).
    'email_receipts' => (bool) env('EMAIL_RECEIPTS', false),

    // Build receipt PDFs as soon as a payment is confirmed. (They are always built on first download.)
    'build_pdfs_on_confirm' => true,

    // Logos and signature scans. They live in resources/, which is tracked by Git and copied into the
    // Docker image, so they reach Render. (storage/ is git-ignored and, on Render, wiped on every deploy.)
    // They are outside public/, so nobody can download the signature files by URL: the receipt code reads
    // them from disk. See resources/receipt-assets/README.txt.
    'receipt_assets' => env('RECEIPT_ASSETS_DIR', resource_path('receipt-assets')),

    'backup' => [
        // On XAMPP: C:\xampp\mysql\bin\mysqldump.exe
        'dump_binary' => env('DB_DUMP_BINARY', 'mysqldump'),
        'directory' => env('DB_BACKUP_DIR', storage_path('app/private/backups')),
        'keep_days' => 14,
    ],

    // An unpaid checkout younger than this is reused when the student taps Pay again.
    'checkout_reuse_minutes' => 30,
    // Pending payments are abandoned after this long (after one last check with the gateway).
    'abandon_after_hours' => 24,
    // Pending payments older than this appear on the super admin's exceptions list.
    'exception_after_minutes' => 60,

    // Seeded super admin. Leave the password empty to get a random one printed by the seeder.
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Department Admin'),
        'email' => env('SUPER_ADMIN_EMAIL', 'admin@example.test'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

];
