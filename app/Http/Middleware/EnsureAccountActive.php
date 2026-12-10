<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('active:student') or 'active:admin'. Ends sessions of deactivated accounts. */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $user = $request->user($guard);

        if ($user && ! $user->is_active) {
            Auth::guard($guard)->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('status', 'This account has been deactivated. Contact the department.');
        }

        return $next($request);
    }
}
