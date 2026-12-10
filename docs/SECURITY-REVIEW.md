# Security review

Scope: the application as built through milestone M7, reviewed against the threat table in SRS section 8. "Evidence" names the automated test that exercises the control. A test proves a control works in the test environment, not that nothing else is wrong.

## 1. Controls against the SRS threats

| Threat | Control | Evidence |
|---|---|---|
| Fake payment: forged callback or edited amount | The amount is computed on the server from the database. Success comes only from Paystack's verify API, reached via the signed webhook, the callback page or the re-verify job, and reference, amount and currency must all match. A signed webhook alone changes nothing. | `PaymentFlowTest::one checkout covers every unpaid fee and the server sets the amount`; `WebhookTest::a valid signature alone is not enough`, `a wrong amount is flagged`, `a wrong currency is flagged` |
| Forged webhook | HMAC-SHA512 of the raw body with the secret key, compared in constant time. An empty or missing secret rejects everything. | `WebhookTest::a forged webhook is rejected`, `a webhook with no signature is rejected`, `nothing works without a configured secret` |
| Replayed or duplicate webhook | Event key (event + transaction id) is unique; the confirmation transaction exits if the payment is already successful. | `WebhookTest::the same webhook delivered twice`, `a replay with a new event id` |
| Paying twice for the same fee and session | Application check, plus `UNIQUE paid_key` on payment items, plus a unique `pending_key` so two open checkouts cannot exist. A late payment on an old link is flagged, not receipted. | `PaymentFlowTest::tapping pay twice reuses the open checkout`, `a fully paid student cannot start another checkout`; `ReconciliationTest::a late payment on an old link...`; `IntegrityTest` (database refuses duplicates) |
| Duplicate receipt numbers under load | Body rows locked in id order inside the confirmation transaction; `UNIQUE (body_id, receipt_no)` as a backstop. | `WebhookTest::receipt numbers are sequential per body`; `IntegrityTest::the database refuses a duplicate receipt number` |
| A student reads another student's data | Receipts and payments are looked up by the logged-in student's id; someone else's id is a 404. | `ReceiptTest::a student cannot download someone elses receipt`; `PaymentFlowTest::a student cannot open someone elses payment` |
| A body admin reads another body's payments | Every report query goes through `PaymentItem::visibleTo()`; other bodies' fees and receipts return no data or 404. | `ReportTest::a body admin sees only their own bodys payments`, `...cannot reach another bodys lines by choosing its fee`; `ReceiptTest::a body admin downloads only their own bodys receipts` |
| Password guessing, reg. no. enumeration | Login, activation and password reset are rate limited; the same message for every failure; passwords hashed (bcrypt); session id regenerated on login. | `ActivationTest::unlisted reg no gets the same message as a wrong phone`; `AdminSetupTest` login tests |
| Account takeover at activation | Activation needs the registration number **and** the phone number from the department's list; one atomic activation only; 10 attempts an hour per registration number. | `ActivationTest::wrong phone is rejected`, `an account cannot be activated twice` |
| Forged or guessed receipt links | 32-character random token; typed lookups never reveal the student; both rate limited to 30 a minute; one generic "not found". | `VerificationTest` (all) |
| Leaked secret keys | Keys only in `.env`; never in code or the repository. | Review of the code base: no keys in source |
| CSRF, XSS, SQL injection | Laravel CSRF tokens on all forms (webhook exempt, signature instead); escaped Blade output; parameter binding; validated filters. | `ReportTest::bad filters are rejected not executed` |
| Malicious file upload | Only `.csv` / `.xlsx`, 2 MB limit, parsed by a library, never executed or served. | `StudentImportTest::other file types are refused` |
| Personal data exposure | Verification page shows the minimum; phone and email never shown there; defaulter contact details for the super admin only; exports audited. | `VerificationTest::a genuine qr link shows the limited details`; `ReportTest::contact details are for the super admin only` |

## 2. Added during hardening (M7)

- **Security headers** on every response: `Content-Security-Policy` (no scripts allowed at all), `X-Frame-Options: DENY`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, and HSTS over HTTPS. Pages for logged-in people are sent `no-store`, so the back button after logout does not show them. Tests: `HardeningTest`.
- **Dashboard charts are drawn on the server as SVG**, so the strict policy that forbids all scripts still holds. Charts use the same `visibleTo()` scoping as every report; tests: `ChartTest`.
- **Change password** for students and admins, requiring the current password. Tests: `AccountTest`.
- **Spreadsheet formula injection**: exported cells beginning `=`, `+`, `-`, `@` get a leading apostrophe. Test: `ReportTest::spreadsheet formulas in names are defused`.
- **Audit trail** extended to password changes, payment re-checks, flag resolutions and all report exports.
- **Backups** with the password passed in the environment, not on the command line; pruning only after a successful new backup. Tests: `BackupCommandTest`.

## 3. Residual risks and limitations (be honest about these in the report)

1. **No second factor for admins.** An admin password is the only protection for access to every student's contact details and the fee settings. Recommended future work: two-factor login.
2. **Starting passwords for body admins are typed by the super admin** and handed over in person. There is no forced change on first login.
3. **Activation lock-out.** The hourly cap per registration number stops phone-number guessing but also lets someone block a victim's activation for an hour.
4. **Receipt-number concurrency is not exercised by the automated tests.** They run on SQLite, which ignores row locks. The locking plus the database's unique constraint (tested) mean a race produces an error, never a duplicate number, and the confirmation is retried up to three times if MySQL picks it as a deadlock victim. `php artisan demo:concurrency` runs the real race on MySQL (many processes confirming at the same instant); record its result in `TEST-EVIDENCE.md`.
5. **Webhook signature header.** The system verifies `x-paystack-signature`. Paystack's current documentation marks it deprecated in favour of a newer header that uses a separate signing secret. The old header still works while the account has a secret key; the re-verify job is a safety net if webhooks stop verifying.
6. **Records are append-only in intent.** Amounts, receipts and audit entries are never edited by the application. Payment *status* does change (pending to successful or failed), and flagged payments are resolved by an admin, with every action audited. The database triggers in the deployment guide are recommended to enforce the audit log's append-only rule against someone with direct database access.
7. **Sessions on other devices stay valid after a password change** (only the current session is regenerated). A password reset email also does not end other sessions.
8. **Rate limits use the application cache and the client IP.** Behind a reverse proxy, configure trusted proxies so the real client IP is seen.
9. **Not penetration tested.** This review is by code inspection and automated tests. A real deployment should have an independent security test.
10. **Performance target** (300 concurrent students) has not been load tested.
11. **Test mode only.** No real money has been handled. Settlement accounts, disputes and refunds are outside the system (SRS out-of-scope items).
12. **Signature images are real people's signatures**, cut from photographs of the paper receipts. They are kept outside the web root (`storage/app/private/receipt-assets/`) so they cannot be downloaded by URL, but anyone who receives a receipt PDF can copy the signature from it. Use them only with each officer's permission, and replace them with fresh scans before live use.
13. **Privacy notice is a draft** and has not been reviewed against the Nigeria Data Protection Act 2023 by a lawyer or the polytechnic's data protection officer.
