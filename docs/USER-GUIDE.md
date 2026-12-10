# User guide

Departmental Fee Payment Portal, Department of Computer Science, Federal Polytechnic Idah.

## 1. Students

**Activate your account (first time only)**
1. Open the portal and choose *Activate your account*.
2. Enter your registration number and the **phone number the department has on your record**, then an email address and a password (at least 8 characters).
3. If it says it cannot activate you, check both numbers. The message is the same whether the registration number is unknown or the phone does not match. Ask the department to check your record. If you have activated before, log in instead.

**Log in** with your registration number and password. Everyone uses the same login page: students type their registration number; officers and administrators type their email address. You are logged out automatically after 30 minutes of doing nothing.

**Pay your fees**
1. On the dashboard you see each fee for the session with its status: *Paid*, *Pending* or *Unpaid*.
2. Press **Pay**. The summary lists the fees you still owe, the payment processing charge and the total. The charge covers the payment provider; each body receives its full fee.
3. Press **Pay** again. You are taken to Paystack's own page. Your card or bank details are entered there and never reach this system.
4. You are sent back to the portal. It shows *Confirming your payment* and refreshes by itself until the payment is confirmed. **Do not pay again** while it says this.
5. When confirmed, the page lists a receipt number for each fee with a **Download PDF** link.

If you tap Pay twice, or leave and come back, you get the same open checkout, not a second one. A payment that fails or is cancelled can simply be tried again.

**Receipts.** *Receipts* in the menu lists every receipt you have, each with a PDF button. A re-download is identical to the original. If email is switched on, a copy is also sent to your email address.

**Forgot your password?** Choose *Forgot your password?* on the login page and enter your registration number. A reset link is emailed to the address you gave when you activated. The page gives the same answer whether or not the account exists. If you no longer have access to that email, ask the department to reset your activation.

**Change your password** under *Account*.

## 2. Anyone: checking a receipt

Scan the QR code on a receipt, or open *Verify a receipt* on the login page and type the receipt number.
- The QR code shows: receipt number, issuer, who paid, registration number, fee, amount, session, date and time.
- Typing a number only says whether it is genuine, and shows the issuer, fee, amount, session and date, but not the student's name.
- Anything else shows *Receipt not found*. A receipt that says this may be forged.

## 3. Body officers (NACOS, SOT, JASE)

You see your own body's payments only.

- **Dashboard:** for the active session, the total collected, the students who have paid and the students who have not, for your fee, with a bar showing the share who have paid and a chart of what was collected each day (choose 7, 14 or 30 days; hover a bar for the amount, or open *Show the figures*).
- **Payments:** filter by session, fee, level, status and date range, or search by name, registration number or receipt number. Each row shows the student, amount, date and time, receipt number, Paystack reference and status, with links to the receipt PDF and its verification page. *Total collected* counts successful payments only.
- **Export Excel / CSV / PDF:** exports exactly what the filters show. Every export is recorded in the audit log.
- **Defaulters:** students with no successful payment of your fee for the session you choose, with the same exports.
- **Account:** change your password (at least 10 characters).

## 4. Super admin (department system administrator)

**First-time setup, in this order**
1. Log in on the normal login page with the email address and password of the account created by the installer, and change the password under *Account*.
2. **Sessions:** add the academic session (for example 2026/2027) and make it active. Exactly one session is active.
3. **Fees:** check each fee's name and amount. For each body choose *Edit details* and fill in the Paystack subaccount code, the receipt heading and address, and the names under each signature line.
4. **Logos and signatures:** put the image files in `storage/app/private/receipt-assets/` (see the README in that folder). Until then receipts show a LOGO box and a blank signature space. The JASE receipt has no logos, as on the paper original. Use a signature only with its owner's permission.
5. **Admins:** create one body admin for each officer who needs reports. Give them the starting password in person and ask them to change it.
6. **Students:** import the student list (CSV or Excel with `reg_no`, `full_name`, `level`, `phone`; optional `email`). Check the preview, fix any rows listed as errors (you can download them), then confirm. Existing students are never overwritten.
7. Tell students to activate their accounts using their registration number and the phone number you uploaded.

**Each new session**
- Add the new session and make it active.
- Move levels with *Students*, *Move levels*, from the top level down (HND I to HND II first, then ND II to HND I for students admitted to HND, then ND I to ND II).
- Deactivate graduates from their edit page.
- A changed fee amount applies to new payments only. Receipts already issued never change.

**When a student has a problem**
- *Cannot activate:* check their registration number and phone number under *Students*, edit if wrong.
- *Lost access to their email:* open the student and choose *Reset activation*. They activate again with registration number and phone.
- *Paid but no receipt:* open *Exceptions*. Pending payments older than an hour are listed. Press *Re-check*: it asks Paystack and issues the receipts if the payment succeeded.
- *Flagged payments* (amount mismatch or duplicate payment) get no receipt because money may have moved incorrectly. Check the transaction on the Paystack dashboard, refund or settle it there, then press *Mark handled*.

**Audit log** records student list uploads, fee, session, body and admin account changes, logins, password changes, level moves, payment re-checks and every report export. It cannot be edited from the application.
