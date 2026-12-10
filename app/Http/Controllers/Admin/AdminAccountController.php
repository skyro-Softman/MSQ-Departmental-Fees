<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Body;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminAccountController extends Controller
{
    public function index()
    {
        return view('admin.accounts.index', [
            'accounts' => Admin::with('body')->orderBy('role')->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.accounts.create', ['bodies' => Body::orderBy('id')->get()]);
    }

    /** FR-07: a body admin is tied to exactly one body. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:admins,email'],
            'body_id' => ['required', 'exists:bodies,id'],
            'password' => ['required', 'string', 'min:10', 'max:100'],
        ]);

        $account = Admin::create([
            'name' => trim($data['name']),
            'email' => strtolower($data['email']),
            'body_id' => $data['body_id'],
            'role' => 'body',
            'password' => $data['password'],
            'is_active' => true,
        ]);

        AuditLog::record('admin_created', [
            'admin_id' => $account->id, 'email' => $account->email, 'body_id' => $account->body_id,
        ]);

        return redirect()->route('admin.accounts.index')
            ->with('status', 'Account created. Give the officer the password in person, and ask them to change it with “Forgot your password?”.');
    }

    public function toggle(Admin $account): RedirectResponse
    {
        abort_if($account->id === auth('admin')->id(), 422, 'You cannot deactivate your own account.');

        $account->update(['is_active' => ! $account->is_active]);

        AuditLog::record($account->is_active ? 'admin_activated' : 'admin_deactivated', [
            'admin_id' => $account->id, 'email' => $account->email,
        ]);

        return back()->with('status', $account->is_active ? 'Account reactivated.' : 'Account deactivated. Their session ends on their next request.');
    }
}
