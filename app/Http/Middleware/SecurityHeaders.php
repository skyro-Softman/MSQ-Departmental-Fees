<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Browser-side hardening applied to every web response. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // No scripts at all, only same-origin styles (plus inline style attributes), images and data: URIs.
        // form-action is deliberately absent: the POST to /pay redirects to Paystack's checkout page.
        $headers->set('Content-Security-Policy',
            "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; base-uri 'self'; frame-ancestors 'none'");

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Pages shown to a logged-in person must not be restorable from the cache after logout.
        $isFile = $response instanceof BinaryFileResponse || $response instanceof StreamedResponse;

        if (! $isFile && (auth('admin')->check() || auth('student')->check())) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
