<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActivateRequest;
use App\Models\Student;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class StudentAuthController extends Controller
{
    private const ACTIVATION_FAILED =
        'We could not activate an account with those details. Check your registration number and '
        .'phone number. If you have already activated, log in instead.';

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('student')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showActivate()
    {
        return view('auth.activate');
    }

    /**
     * First-time activation. The student must be on the uploaded list AND supply the phone
     * number the department has on file. Every mismatch returns the same message.
     */
    public function activate(ActivateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $phone = Phone::normalize($data['phone']);

        $student = Student::where('reg_no', Student::normalizeRegNo($data['reg_no']))->first();

        $matches = $student
            && $student->is_active
            && ! $student->isActivated()
            && $phone !== null
            && hash_equals((string) $student->phone, $phone);

        if (! $matches) {
            return back()->withInput()->withErrors(['reg_no' => self::ACTIVATION_FAILED]);
        }

        $email = strtolower($data['email']);

        if (Student::where('email', $email)->whereKeyNot($student->id)->exists()) {
            return back()->withInput()->withErrors(['email' => 'That email address is already used by another account.']);
        }

        // The whereNull guard makes activation atomic: two simultaneous requests cannot both win.
        $updated = Student::whereKey($student->id)->whereNull('activated_at')->update([
            'email' => $email,
            'password' => Hash::make($data['password']),
            'activated_at' => now(),
            'updated_at' => now(),
        ]);

        if ($updated === 0) {
            return back()->withInput()->withErrors(['reg_no' => self::ACTIVATION_FAILED]);
        }

        Auth::guard('student')->login($student->fresh());
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
