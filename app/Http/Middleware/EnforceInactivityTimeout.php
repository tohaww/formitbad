<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnforceInactivityTimeout
{
    /**
     * Enforce automatic logout after the configured session lifetime (default 60 minutes),
     * across both open tabs and closed tab/browser sessions, and block persistent
     * remember-me logins.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->hasSession()) {
            return $next($request);
        }

        if (Auth::guard('web')->check()) {
            $lifetimeMinutes = max(1, (int) config('session.lifetime', 60));
            $timeoutSeconds = $lifetimeMinutes * 60;
            $lastActivity = $request->session()->get('last_activity_timestamp');
            $now = time();

            $isViaRemember = Auth::guard('web')->viaRemember();
            $isTimedOut = $lastActivity !== null && ($now - (int) $lastActivity) >= $timeoutSeconds;

            if ($isViaRemember || $isTimedOut) {
                $user = Auth::guard('web')->user();
                if ($user && $user->remember_token) {
                    $user->forceFill(['remember_token' => null])->save();
                }

                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $recallerCookie = Auth::guard('web')->getRecallerName();
                if ($request->cookies->has($recallerCookie)) {
                    Cookie::queue(Cookie::forget($recallerCookie));
                }

                $durationLabel = $lifetimeMinutes >= 60 && $lifetimeMinutes % 60 === 0
                    ? ($lifetimeMinutes / 60) . ' jam'
                    : $lifetimeMinutes . ' menit';
                $timeoutMessage = "Sesi Anda telah berakhir otomatis karena tidak aktif selama {$durationLabel}. Silakan login kembali.";

                if ($request->expectsJson() || $request->is('api/*') || $request->is('session/keep-alive')) {
                    return response()->json([
                        'status' => 'error',
                        'message' => $timeoutMessage,
                        'redirect' => route('login'),
                    ], 401);
                }

                if ($this->isPublicRoute($request)) {
                    return $next($request);
                }

                return redirect()
                    ->route('login')
                    ->with('message', $timeoutMessage);
            }

            $request->session()->put('last_activity_timestamp', $now);

            if (!$request->session()->has('auth_session_nonce')) {
                $request->session()->put('auth_session_nonce', Str::random(24));
            }
        }

        return $next($request);
    }

    protected function isPublicRoute(Request $request): bool
    {
        return $request->is('/', 'login', 'privacy', 'terms', 'f/*', 'auth/google*');
    }
}
