<?php

namespace Modules\FrontOffice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Head-counts on the visitor book and enquiry forms died with a 500 when typed too large. */
class FrontOfficeLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_an_oversized_visitor_head_count_is_a_field_error(): void
    {
        $this->post('/front-office/visitors', ['name' => 'V', 'visit_date' => date('Y-m-d'), 'no_of_person' => 99999999999])->assertSessionHasErrors('no_of_person');
    }

    public function test_an_oversized_enquiry_child_count_is_a_field_error(): void
    {
        $this->post('/front-office/enquiries', ['name' => 'E', 'enquiry_date' => date('Y-m-d'), 'status' => 'active', 'no_of_child' => 99999999999])->assertSessionHasErrors('no_of_child');
    }

    public function test_normal_entries_save(): void
    {
        $this->post('/front-office/visitors', ['name' => 'V', 'visit_date' => date('Y-m-d'), 'no_of_person' => 2])->assertSessionHasNoErrors();
        $this->post('/front-office/enquiries', ['name' => 'E', 'enquiry_date' => date('Y-m-d'), 'status' => 'active', 'no_of_child' => 2])->assertSessionHasNoErrors();
    }
}
