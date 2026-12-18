<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in HTML pages are never stored by the browser, so after Logout the Back button
 * can't bring back a page that looks signed in (it has to ask the server again, which
 * sends it to the login). Matters most on shared counters and the Android app.
 */
class NoStoreForSignedInPages
{
    public function handle(Request $request, Closure $next): Response
    {
        $wasSignedIn = Auth::check();
        $response = $next($request);

        $isHtml = str_contains((string) $response->headers->get('Content-Type'), 'text/html');
        if (($wasSignedIn || Auth::check()) && $isHtml) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
        }

        return $response;
    }
}
