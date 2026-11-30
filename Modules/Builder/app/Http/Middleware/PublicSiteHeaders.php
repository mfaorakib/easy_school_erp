<?php

namespace Modules\Builder\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser-hardening headers for the public website only.
 *
 * Deliberately NOT a Content-Security-Policy: the Custom HTML block exists to
 * let an editor paste arbitrary markup and script (an embed, an analytics
 * tag), so a strict CSP would break that by design. These three are safe for
 * any page:
 *
 *  - nosniff            stops a stored file being reinterpreted as script;
 *  - SAMEORIGIN         stops other sites framing the school's pages
 *                       (clickjacking) while the admin live preview, which is
 *                       same-origin, keeps working;
 *  - Referrer-Policy    stops full page URLs leaking to external links.
 */
class PublicSiteHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
