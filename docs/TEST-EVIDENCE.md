# Test evidence

## 1. Automated tests

Run with `php artisan test`. Last full run recorded before the M7 additions: **153 passed (955 assertions)**, 4 December 2026, on Windows with PHP 8.5 and Laravel 12, using an in-memory SQLite database and a fake payment gateway. After adding the M7 tests, record the new totals here:

| Date | Command | Result |
|---|---|---|
| 4 Dec 2026 | `php artisan test` (through M6) | 153 passed, 955 assertions |
|  | `php artisan test` (M7) |  |

Test classes: `Unit` (AmountInWords, FeeCalculator, Money, Phone); `Feature` (Activation, AdminSetup, StudentImport, PaymentFlow, PaystackClient, Webhook, Reconciliation, Receipt, Verification, Report, Hardening, Account, PasswordReset, BackupCommand, ReceiptEmail, DemoSeed, Integrity).

## 2. SRS test plan (section 9) against the evidence

| ID | Scenario | Automated evidence | Manual check |
|---|---|---|---|
| T-01 | Listed student activates | `ActivationTest::listed student with matching phone can activate` | Activated a student in the browser (record screenshot) |
| T-02 | Unlisted reg. no. refused | `ActivationTest::unlisted reg no gets the same message...` | |
| T-03 | Upload with duplicate and missing level | `StudentImportTest::preview flags bad rows and confirm imports only valid ones` | Import in the browser: use a file with a duplicate and a missing level (record screenshot) |
| T-04 | Successful payment end to end | `WebhookTest::a confirmed payment issues one receipt per body`; `ReceiptTest::a student downloads their own receipt as a pdf` | **Real Paystack test payment done**: receipts issued, PDF downloaded |
| T-05 | Callback before webhook | `PaymentFlowTest::callback shows pending then paid...` | To record: the Pending page, then Paid |
| T-06 | Invalid signature | `WebhookTest::a forged webhook is rejected...` | `curl` check in the README |
| T-07 | Wrong amount | `WebhookTest::a wrong amount is flagged and never confirmed` | |
| T-08 | Same webhook twice | `WebhookTest::the same webhook delivered twice...`, `a replay with a new event id...` | |
| T-09 | Pay the same fee twice | `PaymentFlowTest::a fully paid student cannot start another checkout`; `IntegrityTest` | |
| T-10 | Simultaneous payments | `WebhookTest::receipt numbers are sequential per body...`; `IntegrityTest::...duplicate receipt number` | **Manual, see section 3** |
| T-11 | Failed or cancelled payment | `PaymentFlowTest::a failed payment shows try again...`; `ReconciliationTest::the reverify job marks failures...` | |
| T-12 | Webhook missed | `ReconciliationTest::the reverify job confirms a payment whose webhook never came` | |
| T-13 | Body admin opens another body's data | `ReportTest::...cannot reach another bodys lines...`; `ReceiptTest::a body admin downloads only their own bodys receipts` | To record: a NACOS admin sees NACOS only; a JASE receipt link is not found |
| T-14 | Student opens another's receipt | `ReceiptTest::a student cannot download someone elses receipt` | |
| T-15 | QR and altered token | `VerificationTest::a genuine qr link...`, `an unknown or altered token...` | To record: scan a QR code with a phone |
| T-16 | Fee changed after a payment | `AdminSetupTest::changing a fee leaves issued amounts untouched...` | |
| T-17 | Export 500 payments | `ReportTest::csv export matches the filter and the scope`, `excel and pdf exports are real files` | **Manual, section 3** |
| T-18 | 360 px phone screen | none | **Manual, section 3** |

## 3. Manual checks to perform and record

For each, note the date, the result and a screenshot to put in the report.

1. **Concurrent receipt numbering (T-10).** On MySQL run `php artisan demo:concurrency 10` (try 10, 20 and 30). It creates fictitious pending payments, starts one PHP process for each, makes them all confirm at the same instant, then checks that every body's receipt numbers are unique and consecutive and that every counter is right. It prints how closely the confirmations started together (normally a few milliseconds) and PASSED or FAILED. Screenshot the result. Optionally also pay with two real Paystack test cards at the same moment in two browsers, then run:
   `select receipt_code, count(*) from receipts group by receipt_code having count(*) > 1;` (must return no rows) and
   `select body_id, min(receipt_no), max(receipt_no), count(*) from receipts group by body_id;` (max minus min plus 1 must equal count).
2. **500-row export (T-17).** `php artisan demo:seed 500`, open Payments, filter by a level, export Excel and PDF, and confirm the row counts and total match the screen. (The PDF cap is 3,000 rows.)
3. **Small phone (T-18).** In Chrome press F12, choose the device toolbar, set the width to 360 px, and walk through log in, dashboard, checkout summary and the receipts page. There must be no sideways scrolling and the buttons must be tappable.
4. **Real webhook.** Run `ngrok http 8000`, set `APP_URL` to the ngrok address, put `<address>/webhooks/gateway` in Paystack's test-mode webhook setting, pay, and check `select * from webhook_events;` shows a processed `charge.success`.
5. **Split settlement.** In the Paystack dashboard open the test transaction and confirm the three subaccounts show ₦1,000, ₦500 and ₦700.
6. **Receipt layout.** Put each generated receipt next to the paper original. Note any differences.
7. **QR scan on a phone** and the typed-number page.
8. **Backup and restore.** Run `php artisan backup:database`, restore it into a scratch database, and compare row counts (see `DEPLOYMENT.md`).
9. **Browsers (NFR-07).** Open the student and admin pages in Chrome, Firefox, Edge and Safari if one is available.
10. **Performance (NFR-05).** Time the dashboard and a PDF download on a 4G connection. A load test for 300 concurrent students has not been run; a tool such as `ab` or k6 against a staging server would do it.
