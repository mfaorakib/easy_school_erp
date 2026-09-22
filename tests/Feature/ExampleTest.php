<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * The app boots and its public entry point answers.
     *
     * "/" is the school's public site (Builder), served to anonymous
     * visitors. The original version of this test asserted 200 too, but ran
     * against sqlite::memory: with no pdo_sqlite installed, so it errored
     * rather than failing on behaviour.
     */
    public function test_the_public_site_is_served_to_guests(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_the_login_page_is_reachable(): void
    {
        $this->get('/login')->assertOk();
    }
}
