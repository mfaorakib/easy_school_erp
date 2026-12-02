<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every parameter-less GET page of the whole system, opened as a super-admin
 * against an empty database, must render without a server error.
 *
 * This is the safety net for the UI-kit rollout: a Blade typo in any of the
 * ~450 views is otherwise invisible until someone clicks into that page.
 * (Pages that need a record id are covered by each module's own smoke test.)
 */
class AllPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** URIs that are not pages (file streams, side-effect GETs, third-party callbacks). */
    private const SKIP = [
        'up', 'logout', 'sanctum/csrf-cookie', 'storage', 'sw.js', 'broadcasting/auth',
    ];

    public function test_every_plain_get_page_renders_without_a_server_error(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $failures = [];
        $checked = 0;

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = $route->uri();
            if (str_contains($uri, '{') || str_starts_with($uri, 'api/') || str_starts_with($uri, '_')) {
                continue;
            }
            if (in_array($uri, self::SKIP, true) || str_contains($uri, 'logout') || str_contains($uri, 'download') || str_contains($uri, 'export')) {
                continue;
            }

            $checked++;
            try {
                $status = $this->get('/'.ltrim($uri, '/'))->getStatusCode();
            } catch (\Throwable $e) {
                $failures[] = "{$uri} -> exception: ".substr($e->getMessage(), 0, 160);

                continue;
            }

            if ($status >= 500) {
                $failures[] = "{$uri} -> HTTP {$status}";
            }
        }

        $this->assertGreaterThan(100, $checked, 'Expected to exercise well over 100 pages.');
        $this->assertSame([], $failures, "Pages that failed:\n".implode("\n", $failures));
    }
}
