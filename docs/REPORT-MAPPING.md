# Mapping to the project report, requirement coverage and limitations

## 1. Report chapters to material

| Report chapter | Where to find the material |
|---|---|
| Introduction (background, aim, objectives, scope) | SRS section 1 |
| Literature / existing-system review | SRS section 1.4 (paper receipt analysis); Paystack documentation on split payments, webhooks and verification; the Nigeria Data Protection Act 2023 |
| System analysis and requirements | SRS sections 2, 3 and 4 |
| System design | SRS sections 5 to 8. Where the build differs from the design, use section 3 below |
| Implementation | The code base. Screenshots to take: import preview, activation, checkout summary, Paystack page, payment result, the three PDF receipts, verification page, admin payments table, defaulters, exceptions, audit log. `docs/DEPLOYMENT.md` for the environment |
| Testing | `docs/TEST-EVIDENCE.md`: automated results, the T-01 to T-18 table, manual checks with screenshots |
| Security | `docs/SECURITY-REVIEW.md` |
| User guide (appendix) | `docs/USER-GUIDE.md` |
| Summary, conclusion, recommendations | Sections 3 to 5 below |

## 2. Requirement coverage

**Built, with automated tests:** FR-01 to FR-04, FR-06 to FR-27, FR-29 to FR-36, NFR-01 to NFR-03, NFR-08 (see note), NFR-09, BR-01 to BR-08.

**Built, relying on configuration:** FR-05 (automatic logout after inactivity) uses `SESSION_LIFETIME=30` in `.env`. Check it by hand: log in, wait 31 minutes, and reload.

| ID | Status | Note |
|---|---|---|
| FR-06 | Done | Needs working SMTP on the server; locally emails go to the log |
| FR-20 | Done and checked with Paystack test mode | Dynamic split to each body's subaccount; money settles to the subaccount |
| FR-28 | Done, off by default | `EMAIL_RECEIPTS=true` plus SMTP |
| FR-34 | Done | PDF capped at 3,000 rows; Excel/CSV has no cap |
| FR-37 | Done | Dashboard: collections per day (7, 14 or 30 days) as an SVG bar chart with a figures table, a per-fee comparison for the super admin, and a paid-versus-unpaid bar for each fee. Drawn on the server, no JavaScript |
| NFR-04 | Done | Reverification, daily backup command, restore procedure documented. A restore test must be recorded |
| NFR-05 | Not measured | No load test against the 300-student target |
| NFR-06 | Built mobile-first | The 360 px check (T-18) is a manual test to record |
| NFR-07 | Not tested | Browser compatibility not checked here |
| NFR-08 | Done with a nuance | Amounts, receipts and audit entries are never edited or deleted by the application. Payment *status* changes as a payment moves from pending to a final state |
| NFR-10 | Partly | Data minimisation, roles, audit log, a draft privacy notice. No legal review |
| NFR-11 | Done | Environment variables only; see the deployment guide |

## 3. Where the build differs from the SRS (say so in the report)

1. **One combined checkout with a dynamic split** instead of one fee at a time. A student pays every fee still owed in one payment; each body's subaccount receives exactly its fee. `payments` holds one row per checkout and `payment_items` one line per fee; `paid_key` moved to the item.
2. **One receipt per fee, per body**, each with its own number sequence. One checkout therefore produces up to three receipts. Receipts reference the payment item.
3. **Activation needs the phone number** as well as the registration number (SRS FR-03 said registration number only). This stops someone claiming another student's account, because registration numbers are guessable. Phone is now a required column in the student list.
4. **Typed receipt number shows no name or registration number** (SRS 7.5 did). Receipt numbers are sequential, so showing names would let someone read the student list. The QR link shows the full limited details.
5. **Gateway charge formula** includes Paystack's flat fee (waived below ₦2,500) and cap, not only the percentage in SRS Appendix A. Rates are configuration. The ₦2,200 total still comes to ₦2,233.51.
6. **Extra safeguards:** a unique `pending_key` prevents two open checkouts; late success on an abandoned payment is accepted; a payment that would duplicate a paid fee is flagged for refund; an exceptions page and re-check button; webhook event key built from event and transaction id because Paystack documents no event id.
7. **Scheduled commands instead of queued jobs.** Re-verification, abandonment and backups are Artisan commands run by the scheduler. Receipt PDFs are built right after confirmation (and on first download if missing), so no queue worker is needed.
8. **Laravel 12 instead of 11**, because Laravel 11 no longer receives security fixes.
9. **Nigerian time (Africa/Lagos)** is used for dates on receipts and reports.
10. **Visual design follows SRS Figures 9 to 15.** The colours were sampled from the PDF (navy #1f3a5f, teal #0f766e, green #15803d, amber #b45309, red #b91c1c; receipts NACOS #1e88e5, SOT #c2185b, JASE #1a237e). Student screens use the phone layout with a navy header and bottom tabs; admin screens use the navy sidebar. One small difference: the SOT receipt has a "Being payment for" line that the paper original and Figure 14 lack, because FR-23 requires every receipt to show its purpose.
11. **Software name:** Departmental Fee Payment Portal (the SRS called it the Departmental Fees Payment System).
12. **One login page for all roles.** The SRS routes list separate student and admin login areas; the build has a single `/login` (a registration number for students, an email address for officers and administrators).
13. **Receipt images.** NACOS and SOT show their logos and the Federal Polytechnic crest; JASE shows none, as on its paper original and in Figure 15. Signature scans are optional files.
14. **Additions beyond the SRS:** change-password page, privacy notice, security headers, demo data command, level-move tool, report exports in the audit log, receipt email copy.

## 4. Limitations to state in the report

- Runs in Paystack's test mode on fictitious data; no real money has moved. A live deployment needs each body's agreement and settlement account.
- No refunds, part payments or fees outside the three bodies (out of scope in the SRS). Disputes and refunds happen in the Paystack dashboard.
- Receipt-number safety under truly simultaneous payments relies on MySQL row locks, which the SQLite-based automated tests cannot exercise; a manual test is specified.
- No two-factor login for admins; body-admin starting passwords are handed over in person.
- Load testing, cross-browser testing and an independent security test were not done.
- Receipt layouts follow the three paper receipts closely, but logos and signature scans must be supplied by the bodies.

## 5. Recommendations and future work

1. Two-factor login for admins and a forced password change on first login.
2. Pilot with one body in live mode, with a settlement account and an agreed refund process.
3. SMS or WhatsApp notification of receipts, in addition to email.
4. Support for part payments and a refund workflow, with the Paystack refund API.
5. A load test against the 300-student target, and more chart types (for example collections by level).
6. Extend to other school fees and to other departments, with a body administrator interface for logos and signatures.
7. An independent security assessment and a data-protection review before going live.
