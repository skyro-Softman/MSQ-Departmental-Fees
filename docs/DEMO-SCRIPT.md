# Demo script (about 12 minutes)

## Before the demo

```
php artisan migrate:fresh --seed
php artisan demo:seed 40
php artisan serve
php artisan schedule:work       (second window)
```
- Have Paystack's **test** key in `.env`, internet on, and the test card ready (`4084 0840 8408 4081`, CVV `408`, any future expiry).
- Prepare one student who has **not** paid: in the admin, import a one-row CSV (reg. no. `CST/ND/26/9001`, your name, a phone number you can read) and keep it for the live payment.
- Put the logos and signature scans in `storage/app/private/receipt-assets/`.
- Open two browsers: one normal (admin), one private window (student).
- Fallback if the internet or Paystack fails: show the demo data, receipts and reports, and the screenshots of the real payment taken earlier.

Demo logins: super admin from `.env`; students `DEMO/NDI/26/0001` (any `DEMO/...` number) with password `DemoPass123`. All names are fictitious. Create a NACOS body admin on the *Admins* page.

## Flow

1. **The problem (1 min).** Three receipt books, three offices, handwritten receipts that can be lost or forged, no central record.

2. **Super admin setup (2 min).** Log in. *Sessions* (one active), *Fees* (amounts in the database, not code; each body's Paystack subaccount and signatory names), *Admins* (a body admin tied to one body), *Students, Import* (upload a CSV: show the preview with a bad row, the error report, and that existing students are never overwritten).
   - Objective 1: only listed students can use the system.

3. **Student activation and payment (3 min).** In the private window: activate `CST/ND/26/9001` with the phone number (try a wrong phone first: generic refusal). On the dashboard show three unpaid fees. Press Pay: show the summary with the charge shown separately. Pay with the test card on Paystack's page.
   - Show *Confirming your payment*, then *Payment successful* with three receipt numbers.
   - Objectives 2 and 6: one checkout, split to three bodies; amount set by the server; card details never reach our system.

4. **Receipts (2 min).** Download each PDF. Hold it next to a paper receipt. Point out the QR code, "PAID", the amount in words, and that the gateway charge is not printed.
   - Objective 3.

5. **Verification (1 min).** Scan a QR code with a phone (or open the link). Then try a changed character in the link and a made-up number: "Receipt not found".
   - Objective 4.

6. **Body admin view (2 min).** Log in as the NACOS officer: the dashboard chart of collections per day, only NACOS payments, totals, filters, search, export to Excel and PDF, the not-yet-paid list. Try to open a JASE receipt link: not found.
   - Objective 5.

7. **Protection against abuse (1 min).** Show the audit log; the Exceptions page; mention the tests: forged webhook, wrong amount, duplicate payment, same webhook twice. `php artisan test` takes a couple of minutes, so show the earlier result.
   - Objective 6.

## Questions to expect

- *Who receives the money?* Each body's own Paystack subaccount; the department's account only holds the processing charge. Test mode only so far.
- *What if the webhook is missed?* The callback page, a 10-minute re-verify job and the Exceptions page all ask Paystack directly.
- *What if a student pays twice?* The second checkout cannot be created; a late payment on an old link is flagged for a manual refund rather than receipted.
- *Is a student's data safe?* Roles, scoping per body, audit log, minimal verification page, privacy notice, backups. Say plainly what is not done: two-factor login, load testing, a lawyer's review of the privacy notice.
- *Why Laravel 12?* Laravel 11 no longer receives security fixes.
