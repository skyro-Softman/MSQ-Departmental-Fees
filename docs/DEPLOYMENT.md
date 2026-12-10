# Deployment guide

## 1. What it needs

- PHP 8.2 or newer with the extensions: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `xmlwriter`, `zip`
- MySQL 8 or MariaDB 10.6+ (InnoDB; receipt numbering depends on row locks)
- Composer 2
- A web server (Apache or Nginx) whose document root is the project's `public/` folder
- HTTPS and a public URL (Paystack must be able to reach `/webhooks/gateway`)
- One cron entry (the scheduler)

Laravel 12 is used because Laravel 11 no longer receives security fixes.

## 2. Local demo on Windows (XAMPP)

The steps used during development:

```
cd C:\projects
composer create-project laravel/laravel fees-portal 12.*
cd fees-portal
composer require maatwebsite/excel barryvdh/laravel-dompdf bacon/bacon-qr-code
```
Unzip the project files over the folder, delete `app\Models\User.php`, `database\factories\UserFactory.php` and the two `ExampleTest.php` files, create the database, copy the settings from `.env.example` into `.env`, then:

```
php artisan migrate:fresh --seed
php artisan serve
php artisan schedule:work        (second window: runs re-verification and backups)
php artisan demo:seed 40         (optional: fictitious students and payments for a demo)
```

## 3. Production (LAMP host)

1. Upload the project (without `vendor/`, `.env`, `node_modules/`).
2. `composer install --no-dev --optimize-autoloader`
3. Copy `.env.example` to `.env` and set:
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://fees.example.edu.ng
   SESSION_SECURE_COOKIE=true
   LOG_STACK=daily
   DB_*  (a dedicated database user, see section 5)
   MAIL_*  (real SMTP, so password reset emails work)
   PAYSTACK_SECRET_KEY=sk_live_...  (only after the department has agreed to go live)
   SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD  (a long password)
   ```
4. `php artisan key:generate`
5. `php artisan migrate --force` then, **once only**, `php artisan db:seed --force`.
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
7. Make `storage/` and `bootstrap/cache/` writable by the web server user.
8. Cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
9. Paystack dashboard: set the webhook URL to `https://<your domain>/webhooks/gateway`.
10. Put the logos and signature scans in `storage/app/private/receipt-assets/` (outside the web root, so the files cannot be downloaded by URL).
11. Log in, change the super admin password, then follow the first-time setup in the user guide.

Never run `demo:seed` on a live system. It refuses when `APP_ENV=production`.

## 4. Going live with real money

This project runs in Paystack's test mode. Before live use:
- The department and each body must agree to adopt it.
- Each body needs its own Paystack subaccount and settlement account. Replace the test subaccount codes on *Fees, Edit details*.
- Replace the test secret key with the live key (`sk_live_...`) in `.env` on the server only, never in the repository.
- Ask Paystack whether the school qualifies for education pricing and update `GATEWAY_*` values (see `config/fees.php`) so the charge added at checkout matches what Paystack actually deducts.
- Run one small real payment end to end and check the split in the Paystack dashboard.
- Decide who handles disputes and refunds (they happen in the Paystack dashboard, not in this system).

## 5. Database account

Give the running application its own MySQL user, not `root`, and no rights to change the table structure. Run `php artisan migrate` as an administrator account (put its details in `.env` only while migrating).

```sql
CREATE USER 'fees_app'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT SELECT, INSERT, UPDATE, DELETE ON fees_portal.* TO 'fees_app'@'localhost';
```

The audit log is append-only in the application (the model refuses to update or delete). To enforce the same inside the database, even against someone with database access, add triggers (as the administrator account). These are recommended hardening and were not exercised by the automated tests:

```sql
DELIMITER //
CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
//
DELIMITER ;
```
Re-create them after any `migrate:fresh`, which drops the table.

## 6. Backups and restore (NFR-04)

`php artisan backup:database` writes a dump to `storage/app/private/backups/` and removes dumps older than 14 days. The scheduler runs it daily at 02:00. On XAMPP set `DB_DUMP_BINARY="C:\xampp\mysql\bin\mysqldump.exe"` in `.env`. Copy the backup files off the server regularly: a backup on the same disk does not survive a disk failure.

**Test the restore** (do this at least once, on a scratch database):
```
mysql -u root -e "CREATE DATABASE fees_restore_test CHARACTER SET utf8mb4;"
mysql -u root fees_restore_test < storage\app\private\backups\fees-portal-YYYYMMDD-HHMMSS.sql
mysql -u root fees_restore_test -e "select count(*) from payments; select count(*) from receipts;"
```
The counts should match the live database. Receipt PDFs are not in the dump: they are rebuilt from the database the first time they are downloaded.

## 7. Updating

Back up, upload the new files, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, then `php artisan optimize:clear` and rebuild the caches (`config:cache`, `route:cache`, `view:cache`). Clear the caches after **every** update: extracting an archive can leave files with older timestamps than the compiled views, and Laravel then keeps serving the old page. On a development machine `php artisan view:clear` is enough.

## 8. Go-live checklist

- [ ] `APP_DEBUG=false`, `APP_ENV=production`, HTTPS working, `SESSION_SECURE_COOKIE=true`
- [ ] Super admin password changed; seeded default not used
- [ ] Real SMTP configured; password reset email received in a test
- [ ] Webhook URL set in Paystack; a test payment confirmed by webhook (not only by the callback page)
- [ ] Cron entry present; `php artisan schedule:list` shows the jobs
- [ ] Backup ran; restore tested on a scratch database
- [ ] Logos and signatures in place; receipts compared with the paper originals
- [ ] Privacy notice reviewed by the department
- [ ] Application database user is not `root`
