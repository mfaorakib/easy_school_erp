<?php

namespace Modules\FrontOffice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Found in the browser: "abc" was accepted as a phone number on the visitor
 * book, call log and enquiry forms; a visitor could leave before arriving;
 * and an enquiry's follow-up could be booked before the enquiry itself.
 */
class FrontOfficeRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_a_non_numeric_phone_is_refused_on_every_form(): void
    {
        $today = date('Y-m-d');

        $this->post('/front-office/visitors', ['name' => 'V', 'visit_date' => $today, 'phone' => 'abc'])->assertSessionHasErrors('phone');
        $this->post('/front-office/call-logs', ['name' => 'C', 'phone' => 'abc', 'call_type' => 'incoming', 'call_date' => $today])->assertSessionHasErrors('phone');
        $this->post('/front-office/enquiries', ['name' => 'E', 'phone' => 'abc', 'enquiry_date' => $today, 'status' => 'active'])->assertSessionHasErrors('phone');
    }

    public function test_real_phone_numbers_are_accepted(): void
    {
        $today = date('Y-m-d');

        $this->post('/front-office/visitors', ['name' => 'V', 'visit_date' => $today, 'phone' => '01712345678'])->assertSessionHasNoErrors();
        $this->post('/front-office/call-logs', ['name' => 'C', 'phone' => '+8801712345678', 'call_type' => 'incoming', 'call_date' => $today])->assertSessionHasNoErrors();
    }

    public function test_a_visitor_cannot_leave_before_arriving(): void
    {
        $this->post('/front-office/visitors', ['name' => 'V', 'visit_date' => date('Y-m-d'), 'in_time' => '11:00', 'out_time' => '09:00'])
            ->assertSessionHasErrors('out_time');
    }

    public function test_a_visitor_leaving_after_arriving_is_fine(): void
    {
        $this->post('/front-office/visitors', ['name' => 'V', 'visit_date' => date('Y-m-d'), 'in_time' => '09:00', 'out_time' => '09:30'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_follow_up_before_the_enquiry_date_is_refused(): void
    {
        $this->post('/front-office/enquiries', [
            'name' => 'E', 'enquiry_date' => date('Y-m-d'), 'status' => 'active', 'next_follow_up_date' => date('Y-m-d', strtotime('-10 days')),
        ])->assertSessionHasErrors('next_follow_up_date');
    }
}
