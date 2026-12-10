# Departmental Fee Payment Portal

A Laravel 11 web app for collecting departmental fees online. Students pay through Paystack, receive PDF receipts with QR verification, and admins manage fees and view reports.

## Features

- **One login page** (`/login`): students use their registration number; officers and administrators use their email address.
- **Student activation** with registration number and phone number. Phones are normalised to 11 digits (`08031234567`).
- **Payments via Paystack** with a split so each body's subaccount receives its own fee. Amounts always come from the database, never the browser.
- **Receipts**: PDF per fee (NACOS, SOT, JASE templates) with a QR code that opens a public verification page.
- **Admin tools**: academic sessions, fees, bodies, officer accounts, student import (Excel/CSV with preview), level moves, audit log.
- **Reports**: filterable payment list, "not yet paid" list, Excel/CSV/PDF exports, dashboard charts.
- **Security**: role-scoped queries, security headers, rate limiting, audit logging, session timeout.

## Requirements

- PHP 8.2+ with `gd` and `zip` extensions
- Composer, Node.js and npm
- MySQL (recommended; receipt numbering relies on row locks)

## Setup

```bash
git clone https://github.com/skyro-Softman/MSQ-Departmental-Fees.git
cd MSQ-Departmental-Fees
composer install
npm install && npm run build
copy .env.example .env        # use "cp" on Linux/macOS
php artisan key:generate
```

Edit `.env` (see below), then:

```bash
php artisan migrate --seed
php artisan serve
```

## Environment

```
APP_NAME="Departmental Fee Payment Portal"
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_DATABASE=fees_portal
DB_USERNAME=...
DB_PASSWORD=...

SESSION_LIFETIME=30              # minutes of inactivity before logout
MAIL_MAILER=log                  # emails go to storage/logs/laravel.log

SUPER_ADMIN_EMAIL=you@example.test
SUPER_ADMIN_PASSWORD=choose-a-long-one

PAYSTACK_SECRET_KEY=sk_test_...
PAYSTACK_REQUIRE_SPLIT=true      # refuse checkout if a body has no subaccount
EMAIL_RECEIPTS=false             # set true to email receipt copies
```

`.env.example` lists every available setting.

## Paystack

1. Add your secret key to `.env`.
2. In the Paystack dashboard, set the webhook URL to `https://<APP_URL>/webhooks/gateway`. For local testing, use `ngrok http 8000`.
3. Run `php artisan db:seed` to fill in the three body subaccount codes where empty.

The webhook is optional: the callback page and the 10-minute re-verify job also confirm payments directly with Paystack.

Fee settings (Paystack charges, time zone, registration number pattern) are in `config/fees.php`.

### How a payment works

1. `POST /pay` builds one checkout for every active fee the student has not yet paid this session.
2. Paystack initialises the payment with a dynamic split between body subaccounts.
3. Success is only accepted from Paystack's verify API (reference, amount and currency must match), reached through the webhook, the callback page, or the re-verify job.
4. One database transaction locks the payment and body rows, allocates receipt numbers, and marks the payment successful. Replays exit safely.
5. A `PaymentConfirmed` event triggers PDF generation and the optional email.

Payments flagged `amount_mismatch` or `duplicate_payment` get no receipt and appear under **Admin, Exceptions**. Refund or settle them in Paystack, then press "Mark handled".

## Scheduler

Needed for re-verifying and abandoning stale payments, and the daily database backup (02:00).

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

During development, run `php artisan schedule:work` instead.

## Receipt logos and signatures

Place PNG or JPG files in `storage/app/private/receipt-assets/` (or set `RECEIPT_ASSETS_DIR`). Missing files show a dashed logo box or a blank signature space.

```
logo-nacos.png   logo-sot.png   logo-fpi-nacos.png   logo-fpi-sot.png   logo-fpi.png (fallback)
signature-nacos-1.png   signature-nacos-2.png
signature-sot-1.png     signature-jase-1.png
```

Printed names under the signatures are set in **Admin, Fees, Edit details** for each body. Use signature images only with the officers' permission.

## Tests

```bash
php artisan test
```

Tests use in-memory SQLite and a fake gateway, so no network or Paystack key is needed. SQLite ignores `lockForUpdate`, so test receipt-number concurrency by hand on MySQL (two webhooks fired at once).

## Useful commands

```bash
php artisan backup:database      # set DB_DUMP_BINARY on XAMPP
php artisan demo:seed 40         # fictitious students and payments (refused in production)
php artisan optimize:clear       # clear cached config and views
```

## Before going live

- Confirm the registration number format in `config/fees.php` (`reg_no_pattern`).
- The activation limiter allows 10 tries per registration number per hour; tune it in `AppServiceProvider`.
- Receipt counters start at 0. If numbering should continue from paper books, set `last_receipt_no` on each body.
- Paystack webhook verification uses the `x-paystack-signature` header. If webhooks stop verifying, check Paystack's current docs for the newer signature header.
- Production database users should lack UPDATE/DELETE on `audit_logs`.
- Switch to live Paystack keys and set `APP_DEBUG=false`.

## Documentation

See the `docs/` folder: `USER-GUIDE.md`, `DEPLOYMENT.md`, `SECURITY-REVIEW.md`, `TEST-EVIDENCE.md`, `DEMO-SCRIPT.md`, `REPORT-MAPPING.md`.
