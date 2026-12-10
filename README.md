# Departmental Fee Payment Portal: M1 to M7

Overlay for a fresh **Laravel 11** project. Not run or tested on my side: no PHP in my sandbox.

## Install

```bash
composer create-project laravel/laravel fees-portal "^11.0"
cd fees-portal
composer require maatwebsite/excel      # pulls in PhpSpreadsheet (needs ext-gd, ext-zip)
```

Copy everything in this zip over the project (say yes to overwrite):
`bootstrap/app.php`, `bootstrap/providers.php`, `config/auth.php`, `config/fees.php`,
`routes/`, `app/`, `database/`, `resources/views/`, `tests/`.

Delete the default `app/Models/User.php` and `database/factories/UserFactory.php`
(nothing uses them now), and the default `tests/Feature/ExampleTest.php` if it fails.

## .env

```
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_DATABASE=fees_portal
DB_USERNAME=...
DB_PASSWORD=...

SESSION_LIFETIME=30            # minutes of inactivity before logout (FR-05)
MAIL_MAILER=log                # reset emails land in storage/logs/laravel.log

SUPER_ADMIN_EMAIL=you@example.test
SUPER_ADMIN_PASSWORD=choose-a-long-one
```

```bash
php artisan migrate --seed
php artisan serve
```

One login page for everyone: `/login`. Students type their registration number; officers and administrators type their email address. (`/admin/login` just redirects there.)

## Tests

```bash
php artisan test
```

They use SQLite in memory (the Laravel 11 `phpunit.xml` already sets this).
If it is commented out in yours, uncomment `DB_CONNECTION` and `DB_DATABASE`.

## What changed from the SRS

- `students.phone` is **required** and is the activation factor (reg no + phone).
  Phones are normalised to 11 digits (`08031234567`), so `+234...` and Excel-stripped zeros match.
- Unactivated students cannot use password reset (it would bypass the phone check).
- `payments` is one row per checkout; `payment_items` holds one line per fee and carries `paid_key`.
- `receipts` points at `payment_item_id`: one checkout can produce up to three receipts.
- `payments.pending_key` (unique, NULL unless pending) stops a second open checkout per student and session.
- Admins have their own reset-token table; students and admins never share a reset broker.
- The import is two-step: upload shows a preview, confirm inserts. Existing reg nos are skipped, never overwritten.

## Check before M3

- The activation limiter allows 10 tries per reg no per hour. That blocks phone brute-forcing but also lets
  someone lock a victim out of activating for an hour. Tune in `AppServiceProvider`.
- `config/fees.php` `reg_no_pattern` is loose until the department confirms the format.
- Seeder leaves `last_receipt_no` at 0. If receipts should continue from the paper books, set it on each body.

## M3 additions

Copy the zip over the project again (overwrite). New or changed in M3:

- `app/Http/Controllers/Admin/`: `SessionController`, `FeeController`, `BodyController`,
  `AdminAccountController`, `AuditLogController`; `StudentController` gained edit, update,
  deactivate, reset activation and level move. `DashboardController` shows the active session.
- `app/Http/Middleware/`: `EnsureAccountActive` (`active:student` / `active:admin`, ends the session of a
  deactivated account on its next request) and `EnsureBodyScope`. Aliases are in `bootstrap/app.php`.
- `PaymentItem::visibleTo($admin)` and `Receipt::visibleTo($admin)`: the only way M6 report queries should read
  payments. Report queries must start from payment items, because one payment can span several bodies.
- `AuditLog` refuses `update()` and `delete()` from the application (the database user should also
  lack UPDATE/DELETE on `audit_logs` in production).
- `Money::toKobo()` and `Money::plain()` for the fee form.
- Views under `resources/views/admin/` (sessions, fees, bodies, accounts, audit, students edit and levels).
- Tests: `tests/Feature/AdminSetupTest.php` (covers T-16 and BR-08) and more in `tests/Unit/MoneyTest.php`.

Decisions made for you, easy to change:

- A body admin gets a starting password typed by the super admin. There is no invitation email yet.
- Level moves are one step at a time (top level first). There is no automatic "promote everyone" button,
  because ND II to HND I depends on admission.
- A fee cannot change body after creation. Deactivating a fee hides it from students; it does not delete it.

## M4: payments

Copy the zip over the project again (overwrite), then:

```bash
php artisan migrate        # adds payments.checkout_url and payments.flag
php artisan db:seed        # fills the three Paystack subaccount codes where they are empty
```

Add to `.env`:

```
PAYSTACK_SECRET_KEY=sk_test_...        # test secret key from the Paystack dashboard
PAYSTACK_REQUIRE_SPLIT=true            # refuse checkout if a body has no subaccount
APP_URL=https://your-ngrok-or-host     # must be reachable by Paystack for the webhook
```

In the Paystack dashboard (test mode), Settings, API Keys and Webhooks: set the webhook URL to
`https://<APP_URL>/webhooks/gateway`. For a local demo run `ngrok http 8000` and use that URL.
Without a webhook the payment still completes: the callback page and the 10-minute re-verify job ask Paystack directly.

Scheduler (needed for re-verifying and abandoning): one cron entry on the host, or `php artisan schedule:work` while developing.

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

### How a payment works

1. `POST /pay`: the server builds one checkout for every active fee the student has not paid this session.
   The amount comes from the database; nothing is read from the browser. Pending payment and one item per fee are saved.
2. Paystack's initialize call carries a dynamic `split` (flat, `bearer_type: account`): each body's subaccount gets its
   fee, the gateway charge stays with the main account, which also bears Paystack's fee.
3. Success comes only from the verify API, reached through the signed webhook, the callback page, or the re-verify job.
   Reference, amount and currency must all match.
4. One database transaction locks the payment and the body rows (in id order), checks no fee is already paid,
   allocates a receipt number per body, sets `paid_key` on each item and marks the payment successful.
   Replays find it already successful and exit.
5. `PaymentConfirmed` is fired after commit. M5 listens to it to build the PDFs and send the email.

### Things to know

- **Fees:** checked against paystack.com/pricing on 2 Dec 2026: 1.5% + N100, N100 waived under N2,500, capped at N2,000.
  All in `config/fees.php`. Paystack lists different pricing for schools, so ask them if the department qualifies.
- **Webhook signature:** this verifies `x-paystack-signature` (HMAC-SHA512 of the raw body with your secret key).
  Paystack's current docs call that header deprecated in favour of a newer `Paystack-Signature` header that needs a
  separate signing secret generated on the dashboard. The old header still works while you have a secret key. If webhooks stop
  verifying, that is the first place to look.
- **Flagged payments** (`amount_mismatch`, `duplicate_payment`) get no receipt and show on Admin, Exceptions. They mean money may have
  moved: refund or settle in the Paystack dashboard, then press "Mark handled".
- **Concurrency (T-10):** receipt numbers rely on MySQL row locks. SQLite ignores `lockForUpdate`, so the automated tests
  prove numbering is sequential and replay-safe, not that two simultaneous requests are safe. Test that by hand on MySQL:
  fire two webhooks at once (for example two `curl` calls in parallel) and check the numbers.
- Test mode support for dynamic splits is not stated either way in the docs I read. Your first test payment will tell you.

### New tests

`Unit/FeeCalculatorTest`, `Feature/PaystackClientTest` (mocked HTTP), `PaymentFlowTest`, `WebhookTest`, `ReconciliationTest`.
They use `tests/Support/FakeGateway.php`, so no network or Paystack key is needed to run them.

## M5: receipts, QR and verification

Unzip over the project (overwrite), then install two packages and run the tests:

```
composer require barryvdh/laravel-dompdf bacon/bacon-qr-code
php artisan test
```

No new migrations. Nothing to seed.

What is new:

- **Templates:** `resources/views/receipts/nacos.blade.php`, `sot.blade.php`, `jase.blade.php` (one shared layout in `_receipt.blade.php`).
  Colours, headings, labels, amount box and signature blocks follow the three paper receipts. The Advance and Balance boxes
  on the JASE receipt are replaced by "Paid in full". The gateway charge is never printed.
- **PDF:** built with DomPDF when a payment is confirmed (`GenerateReceiptPdfs` listener), stored under `storage/app/private/receipts`,
  and served from that stored file, so every re-download is identical. A missing file is rebuilt on demand.
- **Student:** `/receipts` lists receipts with a PDF button; the payment result page also offers the downloads.
- **Admin:** `/admin/receipts/{id}/download`. A body admin gets a 404 for another body's receipt.
- **Verification:** the QR code opens `/v/{token}` (name, reg. no., fee, amount, session, date). `/verify` accepts a typed receipt number
  but only says whether it is genuine, because receipt numbers are sequential and would otherwise let someone read names off the list.
  Both are rate limited to 30 a minute per address, and show a generic "Receipt not found" for anything else.
- **Time zone:** receipts and reports now use Africa/Lagos (`config/fees.php`). Rows saved earlier were stored in UTC,
  so for a clean demo run `php artisan migrate:fresh --seed` once.

### Logos and signatures

Put PNG or JPG files in `storage\app\private\receipt-assets\` (outside the web root, so signature files cannot be downloaded by URL). Missing files show a dashed LOGO box or a blank signature space. The JASE receipt has no logos, as on the paper original.

```
logo-nacos.png   logo-sot.png   logo-fpi-nacos.png   logo-fpi-sot.png   (logo-fpi.png is used if a body has no crest of its own)
signature-nacos-1.png (Fin. Sec.)   signature-nacos-2.png (President)
signature-sot-1.png                 signature-jase-1.png
```

The printed names under the signatures come from Admin, Fees, "Edit details" for each body.

### Not verified here

I could not run DomPDF in my sandbox. If the QR code is missing from a PDF, or the layout breaks, send me the PDF
(or a screenshot): the QR is an SVG, which DomPDF normally handles, and the fallback is a PNG QR.

## M6: reports

Unzip over the project (overwrite). No new packages, no migrations.

- **Payments** (`/admin/payments`): filters for session, fee, level, status, date range and search (name, reg. no., receipt no.).
  Cards show total collected, students paid, payments and (for one fee and session) students not yet paid.
  The super admin also gets totals per fee. Each row shows name, reg. no., level, fee, amount, date and time, receipt no.,
  gateway reference and status, with links to the receipt PDF and the public verification page.
- **Scope:** every query starts from payment items and goes through `PaymentItem::visibleTo()`, so a body admin only ever
  sees their own body's lines, whatever they type in the URL.
- **Totals** count successful payments only. Pending, failed and abandoned payments can be listed but never add to "collected".
- **Exports:** Excel, CSV and PDF of exactly what the filters select. PDF is capped at 3,000 rows (use Excel beyond that).
  Names that start with `=`, `+`, `-` or `@` get a leading apostrophe so a spreadsheet cannot run them as formulas.
  Every export is written to the audit log with its filters and row count.
- **Not yet paid** (`/admin/defaulters`): active students with no successful payment of the chosen fee for the chosen session.
  Phone and email columns appear for the super admin only; a body admin gets name, reg. no., level and activation status.
- **Dashboards:** both roles now show collected, paid and not-yet-paid per fee for the active session.
- Charts (FR-37, a "Could") are not built.

Tests: `tests/Feature/ReportTest.php`.

## M7: hardening and write-up

Unzip over the project (overwrite). No new packages and no migrations.

New code:
- `SecurityHeaders` middleware (CSP, frame, nosniff, referrer, HSTS over HTTPS, `no-store` for logged-in pages)
- `/account`, `/admin/account`: change your own password
- `/privacy`: draft privacy notice, linked from every page
- `php artisan backup:database` (scheduled daily at 02:00; set `DB_DUMP_BINARY` on XAMPP)
- Emailed receipt copies, off unless `EMAIL_RECEIPTS=true`
- `php artisan demo:seed 40`: fictitious students and payments for demos (refuses in production)
- `.env.example` lists every setting

Documents in `docs/`: `USER-GUIDE.md`, `DEPLOYMENT.md`, `SECURITY-REVIEW.md`, `TEST-EVIDENCE.md`, `DEMO-SCRIPT.md`, `REPORT-MAPPING.md`.

## FR-37: dashboard charts

Both admin dashboards now show collections per day (7, 14 or 30 days) as an SVG bar chart with a "Show the figures" table,
a paid-versus-unpaid bar for each fee, and (super admin) a collected-per-fee comparison. Drawn on the server, so no
JavaScript and nothing for the Content-Security-Policy to block. Tests: `BarChartTest`, `ChartTest`.

After unzipping, run `php artisan optimize:clear` so Laravel does not serve old compiled pages.

## Design matched to the SRS mock-ups

The screens and receipts follow SRS section 7 (Figures 9 to 15), using colours sampled from the PDF.
The software is named **Departmental Fee Payment Portal**.

After unzipping:

```
php artisan optimize:clear
php artisan db:seed          # refreshes the receipt headings and signature labels to match Figures 13 to 15
```

Also set `APP_NAME="Departmental Fee Payment Portal"` in `.env` (it is used as the sender name of emails).
`db:seed` never resets receipt counters, your Paystack subaccount codes, or signatory names.
Tests: `tests/Feature/BlueprintStyleTest.php` locks in the name, palette and screen structure.

## One login page, logos and signatures

- **One login page.** `/login` serves students (registration number), officers and administrators (email address).
  A guest who opens an admin page is sent to `/login` and returned there after signing in. `/admin/login` redirects.
  `/forgot-password` is shared too: type a registration number or an email address.
- **Receipt images** are read from `storage/app/private/receipt-assets/` (change with `RECEIPT_ASSETS_DIR`).
  `receipt-assets.zip` has the NACOS and SOT logos, the Federal Polytechnic crest in each body's colour, and the four
  signatures, cut from the paper receipts. Extract it in the project folder. **Signatures belong to the officers:
  use them only with permission and replace them with fresh scans before any live use.**
- Tests: `UnifiedLoginTest`, `ReceiptAssetsTest` (uses a temporary folder, never your real images).
"# MSQ-Departmental-Fee" 
"# MSQ-Departmental-Fee" 
"# MSQ-Departmental-Fees" 
