<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\StudentAuthController;
use App\Http\Controllers\Student;
use App\Http\Controllers\VerifyController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

// TEMPORARY: database connection check. Delete this route once the DB connects.
Route::get('/dbcheck', function () {
    $c = config('database.connections.mysql');
    $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']}";
    $f = '/etc/secrets/isrgrootx1.pem';

    $out = ['env_ca' => env('MYSQL_ATTR_SSL_CA'), 'openssl' => OPENSSL_VERSION_TEXT];
    if (is_readable($f)) {
        $l = file($f, FILE_IGNORE_NEW_LINES);
        $out['secret_lines'] = count($l);
        $out['secret_first'] = $l[0] ?? null;
        $out['secret_last'] = end($l);
    }

    $tests = [
        'secret_file' => [$f, true],
        'debian_bundle' => ['/etc/ssl/certs/ca-certificates.crt', true],
        'alpine_bundle' => ['/etc/ssl/cert.pem', true],
        'secret_no_verify' => [$f, false],
    ];

    foreach ($tests as $name => [$ca, $verify]) {
        if (!file_exists($ca)) { $out[$name] = 'file missing'; continue; }
        try {
            new PDO($dsn, $c['username'], $c['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::MYSQL_ATTR_SSL_CA => $ca,
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => $verify,
            ]);
            $out[$name] = 'CONNECTED';
        } catch (Throwable $e) {
            $out[$name] = $e->getMessage();
        }
    }
    return $out;
});

// Gateway server-to-server calls. CSRF-exempt (see bootstrap/app.php); the signature is the protection.
Route::post('/webhooks/gateway', WebhookController::class)->name('webhooks.gateway');

Route::view('/privacy', 'privacy')->name('privacy');

// Public receipt verification (the QR code opens /v/{token}). Rate limited, changes nothing.
Route::get('/v/{token}', [VerifyController::class, 'show'])->middleware('throttle:verify')->name('verify.show');
Route::get('/verify', [VerifyController::class, 'form'])->name('verify.form');
Route::post('/verify', [VerifyController::class, 'lookup'])->middleware('throttle:verify')->name('verify.lookup');

/* ----------------------------------------------------------------- Student */

// One login page for students, officers and administrators. Anyone already signed in is sent to their own area.
Route::middleware('guest:student,admin')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    Route::get('/activate', [StudentAuthController::class, 'showActivate'])->name('activate');
    Route::post('/activate', [StudentAuthController::class, 'activate'])->middleware('throttle:activate');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::middleware(['auth:student', 'active:student'])->group(function () {
    Route::get('/dashboard', [Student\DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [StudentAuthController::class, 'logout'])->name('logout');

    Route::get('/checkout', [Student\PaymentController::class, 'summary'])->name('checkout');
    Route::post('/pay', [Student\PaymentController::class, 'start'])->middleware('throttle:10,1')->name('pay');
    Route::get('/payment/callback', [Student\PaymentController::class, 'callback'])->name('payment.callback');

    Route::get('/account', [AccountController::class, 'edit'])->name('account');
    Route::put('/account/password', [AccountController::class, 'update'])->middleware('throttle:10,1')->name('account.password');

    Route::get('/receipts', [Student\ReceiptController::class, 'index'])->name('receipts.index');
    Route::get('/receipts/{receipt}/download', [Student\ReceiptController::class, 'download'])->name('receipts.download');
});

/* ------------------------------------------------------------------- Admin */

Route::prefix('admin')->name('admin.')->group(function () {
    // The old admin address still works for bookmarks: it goes to the one login page.
    Route::redirect('/login', '/login')->name('login');

    // Password reset links sent to administrators open here. The request form is the shared /forgot-password.
    Route::middleware('guest:student,admin')->group(function () {
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
    });

    // Logout stays outside 'active' so a deactivated admin can still end their session.
    Route::post('/logout', [AdminAuthController::class, 'logout'])->middleware('auth:admin')->name('logout');

    Route::middleware(['auth:admin', 'active:admin', 'body.scope'])->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/account', [AccountController::class, 'edit'])->name('account');
        Route::put('/account/password', [AccountController::class, 'update'])->middleware('throttle:10,1')->name('account.password');
        Route::get('/receipts/{receipt}/download', [Admin\ReceiptController::class, 'download'])->name('receipts.download');

        // M6: reports. Both roles; every query is scoped by PaymentItem::visibleTo().
        Route::get('/payments', [Admin\PaymentReportController::class, 'index'])->name('payments.index');
        Route::get('/payments/export/{format}', [Admin\PaymentReportController::class, 'export'])
            ->whereIn('format', ['xlsx', 'csv', 'pdf'])->name('payments.export');
        Route::get('/defaulters', [Admin\PaymentReportController::class, 'defaulters'])->name('defaulters.index');
        Route::get('/defaulters/export/{format}', [Admin\PaymentReportController::class, 'defaultersExport'])
            ->whereIn('format', ['xlsx', 'csv', 'pdf'])->name('defaulters.export');
    });

    Route::middleware(['auth:admin', 'active:admin', 'body.scope', 'super'])->group(function () {
        Route::get('/students', [Admin\StudentController::class, 'index'])->name('students.index');
        Route::get('/students/import', [Admin\StudentController::class, 'importForm'])->name('students.import');
        Route::post('/students/import', [Admin\StudentController::class, 'importPreview'])->name('students.import.preview');
        Route::post('/students/import/confirm', [Admin\StudentController::class, 'importConfirm'])->name('students.import.confirm');
        Route::get('/students/import/{token}/errors', [Admin\StudentController::class, 'errorReport'])->name('students.import.errors');

        Route::get('/students/levels', [Admin\StudentController::class, 'levelForm'])->name('students.levels');
        Route::post('/students/levels', [Admin\StudentController::class, 'levelMove'])->name('students.levels.move');
        Route::get('/students/{student}/edit', [Admin\StudentController::class, 'edit'])->name('students.edit');
        Route::put('/students/{student}', [Admin\StudentController::class, 'update'])->name('students.update');
        Route::post('/students/{student}/toggle', [Admin\StudentController::class, 'toggle'])->name('students.toggle');
        Route::post('/students/{student}/reset-activation', [Admin\StudentController::class, 'resetActivation'])->name('students.reset-activation');

        Route::get('/sessions', [Admin\SessionController::class, 'index'])->name('sessions.index');
        Route::post('/sessions', [Admin\SessionController::class, 'store'])->name('sessions.store');
        Route::post('/sessions/{session}/activate', [Admin\SessionController::class, 'activate'])->name('sessions.activate');

        Route::get('/fees', [Admin\FeeController::class, 'index'])->name('fees.index');
        Route::get('/fees/create', [Admin\FeeController::class, 'create'])->name('fees.create');
        Route::post('/fees', [Admin\FeeController::class, 'store'])->name('fees.store');
        Route::get('/fees/{fee}/edit', [Admin\FeeController::class, 'edit'])->name('fees.edit');
        Route::put('/fees/{fee}', [Admin\FeeController::class, 'update'])->name('fees.update');

        Route::get('/bodies/{body}/edit', [Admin\BodyController::class, 'edit'])->name('bodies.edit');
        Route::put('/bodies/{body}', [Admin\BodyController::class, 'update'])->name('bodies.update');

        Route::get('/accounts', [Admin\AdminAccountController::class, 'index'])->name('accounts.index');
        Route::get('/accounts/create', [Admin\AdminAccountController::class, 'create'])->name('accounts.create');
        Route::post('/accounts', [Admin\AdminAccountController::class, 'store'])->name('accounts.store');
        Route::post('/accounts/{account}/toggle', [Admin\AdminAccountController::class, 'toggle'])->name('accounts.toggle');

        Route::get('/audit-logs', [Admin\AuditLogController::class, 'index'])->name('audit.index');

        Route::get('/exceptions', [Admin\ExceptionController::class, 'index'])->name('exceptions.index');
        Route::post('/payments/{payment}/recheck', [Admin\ExceptionController::class, 'recheck'])->name('payments.recheck');
        Route::post('/payments/{payment}/resolve', [Admin\ExceptionController::class, 'resolve'])->name('payments.resolve');
    });
});
