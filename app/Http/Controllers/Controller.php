<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

abstract class Controller
{
    /**
     * Log in a user without a persistent "remember me" cookie and initialize
     * strict inactivity tracking for the 5-minute auto-logout policy.
     */
    protected function loginWithShortSession(Request $request, User $user): void
    {
        Auth::login($user, false);

        if ($user->remember_token) {
            $user->forceFill(['remember_token' => null])->save();
        }

        $recallerCookie = Auth::guard('web')->getRecallerName();
        if ($request->cookies->has($recallerCookie)) {
            Cookie::queue(Cookie::forget($recallerCookie));
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('last_activity_timestamp', time());
            $request->session()->put('auth_session_nonce', Str::random(24));
        }
    }
}
