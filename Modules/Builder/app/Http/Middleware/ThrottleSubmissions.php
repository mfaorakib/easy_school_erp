<?php

namespace Modules\Builder\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Spam guard for the public contact / newsletter forms: a handful of
 * submissions per minute per visitor address.
 *
 * Replaces the stock `throttle:5,1`. Its refusal is a bare "429 Too Many
 * Requests" error page, which strands a real visitor who sent their sixth
 * message with no form and no explanation. This one answers with a page in the
 * site's own layout that says how long to wait and links back, still as a 429
 * (and a Retry-After header) so clients and monitors see the right status.
 */
class ThrottleSubmissions
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $key = 'builder-submit:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $wait = RateLimiter::availableIn($key);

            if ($request->expectsJson()) {
                return response()->json(
                    ['message' => "Too many submissions. Please try again in {$wait} seconds."],
                    429,
                    ['Retry-After' => $wait],
                );
            }

            return response()
                ->view('builder::public.throttled', ['wait' => $wait, 'back' => $this->backUrl($request)], 429)
                ->header('Retry-After', (string) $wait);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        return $next($request);
    }

    /** Where "go back" should lead: the page the form was on, if it is on this site. */
    private function backUrl(Request $request): string
    {
        $previous = (string) url()->previous();

        return parse_url($previous, PHP_URL_HOST) === $request->getHost()
            ? strtok($previous, '#')
            : url('/');
    }
}
