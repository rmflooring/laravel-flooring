<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Time limits for DESKTOP (web guard) logins only — the mobile app (/m, installer
 * portal) keeps its own long-lived "always remember" login on the mobile guard.
 *
 *  - Idle timeout: SESSION_LIFETIME (minutes without activity)
 *  - Logged out when the browser closes: SESSION_EXPIRE_ON_CLOSE
 *  - Hard cap: DESKTOP_SESSION_MAX_HOURS after signing in, however active
 *
 * Desktop "Remember me" is gone; any old desktop remember cookie is deleted here.
 */
class EnforceDesktopSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $web     = Auth::guard('web');
        $session = $request->session();

        // Old "Remember me" cookie from before 2026-12-01 — remove it
        if ($request->cookies->has($web->getRecallerName())) {
            Cookie::queue(Cookie::forget($web->getRecallerName()));
        }

        // Only a real desktop login has the web guard's key in the session (a phone
        // user browsing desktop pages is bridged in by SyncMobileAuth without it)
        if (! $session->has($web->getName())) {
            return $next($request);
        }

        $startedAt = $session->get('desktop_login_at');
        $maxHours  = (float) config('session.desktop_max_hours', 12);

        if (! $startedAt) {
            $session->put('desktop_login_at', now()->timestamp);
        } elseif ($maxHours > 0 && now()->timestamp - $startedAt > $maxHours * 3600) {
            // logoutCurrentDevice, not logout(): logout() rotates the user's remember
            // token, which would also sign them out of the mobile app on their phone
            $web->logoutCurrentDevice();
            $session->forget('desktop_login_at');
            $session->regenerate();

            $message = 'For security you were signed out after ' . rtrim(rtrim(number_format($maxHours, 1), '0'), '.') . ' hours. Please sign in again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 401)
                : redirect()->guest(route('login'))->with('status', $message);
        }

        return $next($request);
    }
}
