<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];
        // Error pages in debug mode need inline scripts; production never does.
        if (! config('app.debug')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'";
        }
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        if ($request->user()) {
            // Keep patient pages out of shared-computer browser caches.
            $headers['Cache-Control'] = 'no-store, private';
        }
        if (config('registry.demo') || $request->user()) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }
        foreach ($headers as $name => $value) {
            if ($name === 'Cache-Control' || ! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
