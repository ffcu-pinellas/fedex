<?php

namespace App\Http\Middleware;

class SecureHeaders
{
    public function handle($request, \Closure $next)
    {
        $response = $next($request);
        $response->headers->remove('X-Powered-By');
        $response->headers->set('Referrer-Policy', 'no-referrer-when-downgrade');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        return $response;
    }
}
