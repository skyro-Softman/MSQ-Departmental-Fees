<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * One login page for everyone. A registration number signs a student in; an email address signs in an
 * officer or administrator. Every failure gets the same message, so the page does not reveal which
 * kind of account exists.
 */
class LoginController extends Controller
{
    private const FAILED = 'The registration number or email address, or the password, is incorrect.';

    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);

        // "login" is the field on the page. reg_no and email are still accepted for older forms.
        $identifier = trim((string) ($request->input('login') ?? $request->input('reg_no') ?? $request->input('email') ?? ''));

        if ($identifier === '' || strlen($identifier) > 150) {
            throw ValidationException::withMessages(['login' => 'Enter your registration number or email address.']);
        }

        $isAdmin = str_contains($identifier, '@');
        $guard = $isAdmin ? 'admin' : 'student';

        $credentials = ($isAdmin ? ['email' => strtolower($identifier)] : ['reg_no' => Student::normalizeRegNo($identifier)])
            + ['password' => (string) $request->input('password'), 'is_active' => true];

        if (! Auth::guard($guard)->attempt($credentials)) {
            return back()->withInput(['login' => $identifier])->withErrors(['login' => self::FAILED]);
        }

        // One role at a time in a browser: signing in as one ends any session of the other.
        Auth::guard($isAdmin ? 'student' : 'admin')->logout();

        $request->session()->regenerate();

        if ($isAdmin) {
            AuditLog::record('login', [], Auth::guard('admin')->id());
        }

        return redirect($this->destination($request, $isAdmin));
    }

    /** Back to the page the person was trying to open, but only if it belongs to their role. */
    private function destination(Request $request, bool $isAdmin): string
    {
        $default = route($isAdmin ? 'admin.dashboard' : 'dashboard');
        $intended = $request->session()->pull('url.intended');

        if (! $intended) {
            return $default;
        }

        $path = parse_url($intended, PHP_URL_PATH) ?: '/';
        $intendedIsAdmin = $path === '/admin' || str_starts_with($path, '/admin/');

        return $intendedIsAdmin === $isAdmin ? $intended : $default;
    }
}
