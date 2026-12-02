<?php

namespace Modules\HumanResource\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a user whose account has been switched off while they were logged in.
 *
 * Switching a login off (a resignation being approved, a staff member made
 * inactive) stops NEW logins, but a session that is already open would keep
 * working until it expired. This closes that gap whatever the session driver is.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user && $user->is_active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401, __('a2.account_disabled'));
            }

            return redirect()->route('login')->withErrors(['identifier' => __('a2.account_disabled')]);
        }

        return $next($request);
    }
}
