<?php

namespace Modules\Alumni\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Alumni\Models\Alumnus;
use Tests\TestCase;

/** AL-1: a second alumnus with the same email is refused, and junk records can be deleted (and brought back). */
class AlumniEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function payload(array $over = []): array
    {
        return $over + ['name' => 'Old Boy', 'passing_year' => 2015, 'email' => 'old.boy@example.com'];
    }

    public function test_a_second_alumnus_with_the_same_email_is_refused(): void
    {
        $this->post('/alumni', $this->payload())->assertSessionHasNoErrors();

        $this->post('/alumni', $this->payload(['name' => 'Impostor']))->assertSessionHasErrors('email');

        $this->assertSame(1, Alumnus::count());
    }

    public function test_alumni_without_an_email_never_clash_and_editing_keeps_the_own_email(): void
    {
        $this->post('/alumni', $this->payload(['name' => 'One', 'email' => null]))->assertSessionHasNoErrors();
        $this->post('/alumni', $this->payload(['name' => 'Two', 'email' => null]))->assertSessionHasNoErrors();

        $first = Alumnus::create(['name' => 'Kept', 'passing_year' => 2012, 'email' => 'kept@example.com', 'is_active' => true]);
        $this->put('/alumni/'.$first->id, $this->payload(['name' => 'Kept', 'email' => 'kept@example.com']))->assertSessionHasNoErrors();
    }

    public function test_a_trashed_alumnus_does_not_block_the_email_but_cannot_come_back_beside_a_live_one(): void
    {
        $old = Alumnus::create(['name' => 'Gone', 'passing_year' => 2010, 'email' => 'same@example.com', 'is_active' => true]);
        $old->delete();

        $this->post('/alumni', $this->payload(['email' => 'same@example.com']))->assertSessionHasNoErrors();

        $this->post('/alumni/'.$old->id.'/restore')->assertSessionHas('error');
        $this->assertSoftDeleted($old);
    }

    public function test_an_oversized_biography_is_a_field_error_not_a_500(): void
    {
        $this->post('/alumni', $this->payload(['bio' => str_repeat('x', 5000)]))->assertSessionHasErrors('bio');
    }
}
