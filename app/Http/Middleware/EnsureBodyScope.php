<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A body admin without a body is a broken account: refuse rather than guess. */
class EnsureBodyScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        abort_if($admin && ! $admin->isSuper() && ! $admin->body_id, 403);

        return $next($request);
    }
}
