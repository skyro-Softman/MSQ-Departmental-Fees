<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Student;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Serves both guards. The guard comes from the URL (/admin/... is the admin one). */
class PasswordResetController extends Controller
{
    public function create()
    {
        return view('auth.forgot');
    }

    /**
     * One form for everyone: a registration number (student) or an email address (administrator, or a
     * student who prefers to type theirs). The answer is always the same, whether or not an account exists.
     */
    public function store(Request $request): RedirectResponse
    {
        $identifier = trim((string) ($request->input('login') ?? $request->input('reg_no') ?? $request->input('email') ?? ''));

        $request->merge(['login' => $identifier])->validate(['login' => ['required', 'string', 'max:150']]);

        [$broker, $email] = $this->findAccount($identifier);

        if ($broker) {
            Password::broker($broker)->sendResetLink(['email' => $email]);
        }

        return back()->with('status', 'If that account has an email address on file, a reset link has been sent.');
    }

    /** @return array{0: ?string, 1: ?string} [password broker, email address] */
    private function findAccount(string $identifier): array
    {
        if (str_contains($identifier, '@')) {
            $email = strtolower($identifier);

            if (Admin::where('email', $email)->exists()) {
                return ['admins', $email];
            }

            // Only activated students have a verified path to an email address. Letting an unactivated
            // student reset would bypass the phone-number check.
            if (Student::where('email', $email)->whereNotNull('activated_at')->exists()) {
                return ['students', $email];
            }

            return [null, null];
        }

        $email = Student::where('reg_no', Student::normalizeRegNo($identifier))
            ->whereNotNull('activated_at')
            ->whereNotNull('email')
            ->value('email');

        return $email ? ['students', $email] : [null, null];
    }

    public function edit(Request $request, string $token)
    {
        return view('auth.reset', [
            'isAdmin' => $this->isAdmin($request),
            'token' => $token,
            'email' => (string) $request->query('email'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);

        $status = Password::broker($this->broker($request))->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password) {
                $user->forceFill([
                    'password' => $password,            // hashed by the model cast
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }

        return redirect()
            ->route('login')
            ->with('status', 'Password updated. You can log in now.');
    }

    private function isAdmin(Request $request): bool
    {
        return $request->is('admin/*');
    }

    private function broker(Request $request): string
    {
        return $this->isAdmin($request) ? 'admins' : 'students';
    }
}
