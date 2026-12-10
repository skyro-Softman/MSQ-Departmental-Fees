<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Change your own password. Serves both guards; /admin/... is the admin one. */
class AccountController extends Controller
{
    public function edit(Request $request)
    {
        return view('account.password', ['isAdmin' => $this->isAdmin($request)]);
    }

    public function update(Request $request): RedirectResponse
    {
        $guard = $this->isAdmin($request) ? 'admin' : 'student';

        $data = $request->validate([
            'current_password' => ['required', 'current_password:'.$guard],
            'password' => ['required', 'string', 'min:'.($guard === 'admin' ? 10 : 8), 'max:100', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user($guard);
        $user->forceFill(['password' => $data['password']])->save();   // hashed by the model cast

        if ($guard === 'admin') {
            AuditLog::record('password_changed', [], $user->id);
        }

        return back()->with('status', 'Your password has been changed.');
    }

    private function isAdmin(Request $request): bool
    {
        return $request->is('admin/*');
    }
}
