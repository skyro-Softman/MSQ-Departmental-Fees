<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SessionController extends Controller
{
    public function index()
    {
        return view('admin.sessions.index', [
            'sessions' => AcademicSession::orderByDesc('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => [
                'bail', 'required', 'regex:/^\d{4}\/\d{4}$/', 'unique:academic_sessions,name',
                function (string $attribute, mixed $value, \Closure $fail) {
                    [$from, $to] = array_map('intval', explode('/', $value));
                    if ($to !== $from + 1) {
                        $fail('The second year must follow the first, for example 2026/2027.');
                    }
                },
            ],
        ], [
            'name.regex' => 'Write the session as 2026/2027.',
        ]);

        // The very first session becomes active so the system is usable straight away.
        $session = AcademicSession::create([
            'name' => $data['name'],
            'is_active' => ! AcademicSession::exists(),
        ]);

        AuditLog::record('session_created', ['name' => $session->name, 'active' => $session->is_active]);

        return back()->with('status', "Session {$session->name} added.");
    }

    /** Exactly one session is active: switching is one transaction. */
    public function activate(AcademicSession $session): RedirectResponse
    {
        $previous = AcademicSession::active();

        DB::transaction(function () use ($session) {
            AcademicSession::where('is_active', true)->update(['is_active' => false]);
            $session->update(['is_active' => true]);
        });

        AuditLog::record('session_activated', [
            'from' => $previous?->name,
            'to' => $session->name,
        ]);

        return back()->with('status', "Session {$session->name} is now active.");
    }
}
