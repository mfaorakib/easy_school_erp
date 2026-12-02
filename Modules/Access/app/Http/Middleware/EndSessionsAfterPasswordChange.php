<?php

namespace Modules\Access\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Laravel's AuthenticateSession (QA PW-2): a session started under an old password is signed out
 * on its next request, so changing or resetting a password ends the account's OTHER sessions.
 *
 * One addition: the session also remembers WHICH account it was stamped for. If a request arrives
 * for a different account (a fresh sign-in that reused the session, or a test switching users with
 * actingAs) the session is simply re-stamped for that account instead of being thrown out. A session
 * that really belongs to the account keeps both stamps, so a stolen one is still ended by a
 * password change.
 */
class EndSessionsAfterPasswordChange extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        if ($request->hasSession() && ($user = $request->user())) {
            $driver = $this->auth->getDefaultDriver();
            $session = $request->session();

            if ($session->get('password_hash_user_'.$driver) !== $user->getAuthIdentifier()) {
                $session->forget('password_hash_'.$driver);
                $session->put('password_hash_user_'.$driver, $user->getAuthIdentifier());
            }
        }

        return parent::handle($request, $next);
    }
}
