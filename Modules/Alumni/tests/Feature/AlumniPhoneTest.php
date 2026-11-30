<?php

namespace Modules\Alumni\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Found in the browser: "abc" was saved as an alumnus's phone number. */
class AlumniPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_a_non_numeric_phone_is_refused(): void
    {
        $this->post('/alumni', ['name' => 'Old Boy', 'passing_year' => 2015, 'phone' => 'abc'])->assertSessionHasErrors('phone');
    }

    public function test_a_real_phone_is_accepted(): void
    {
        $this->post('/alumni', ['name' => 'Old Boy', 'passing_year' => 2015, 'phone' => '01712345678'])->assertSessionHasNoErrors();
    }
}
