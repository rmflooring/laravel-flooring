<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthMobile
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('mobile')->check()) {
            // guest() remembers the page, so after logging in you land where you scanned
            return redirect()->guest(route('mobile.login'));
        }

        return $next($request);
    }
}
