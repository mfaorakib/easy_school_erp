<?php

namespace Modules\Leave\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StudentLeaveApplication;
use Modules\Leave\Services\StudentLeaveService;
use Tests\TestCase;

/**
 * QA SL-1: a student's leave request used to accept overlaps, 2020 dates, a 396-day span, no
 * reason, and staff-only leave types. The rules live in StudentLeaveService (so the parent
 * portal gets them too); the admin side is on the shared kit.
 */
class StudentLeaveTest extends TestCase
{
    use RefreshDatabase;

    private int $studentId;

    private LeaveType $sick;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->studentId = app(StudentAdmissionService::class)->admit(['first_name' => 'Mehedi'] + $this->classAndSection())->id;
        $this->sick = LeaveType::create(['name' => 'Sick', 'days_allowed' => 10, 'is_active' => true, 'for_students' => true]);
    }

    private function data(array $over = []): array
    {
        return $over + [
            'student_id' => $this->studentId, 'leave_type_id' => $this->sick->id,
            'from_date' => now()->addDays(2)->toDateString(), 'to_date' => now()->addDays(3)->toDateString(),
            'reason' => 'Fever',
        ];
    }

    private function applyExpectingError(array $data, string $field): void
    {
        try {
            app(StudentLeaveService::class)->apply($data);
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_a_valid_request_is_saved_as_pending(): void
    {
        $a = app(StudentLeaveService::class)->apply($this->data());

        $this->assertSame('pending', $a->status);
        $this->assertSame(2, $a->days);
    }

    public function test_the_reason_is_required(): void
    {
        $this->applyExpectingError($this->data(['reason' => '']), 'reason');
        $this->applyExpectingError($this->data(['reason' => '   ']), 'reason');
        $this->applyExpectingError(array_diff_key($this->data(), ['reason' => 1]), 'reason');
    }

    public function test_past_and_far_future_dates_are_refused(): void
    {
        $this->applyExpectingError($this->data(['from_date' => '2020-12-03', 'to_date' => '2020-12-04']), 'from_date');
        $this->applyExpectingError($this->data(['from_date' => now()->addYear()->toDateString(), 'to_date' => now()->addYear()->toDateString()]), 'from_date');
        $this->applyExpectingError($this->data(['from_date' => now()->addDays(5)->toDateString(), 'to_date' => now()->addDays(4)->toDateString()]), 'to_date');
    }

    public function test_a_396_day_span_is_refused(): void
    {
        $this->applyExpectingError($this->data([
            'from_date' => now()->addDay()->toDateString(), 'to_date' => now()->addDays(396)->toDateString(),
        ]), 'to_date');
    }

    public function test_overlapping_requests_are_refused(): void
    {
        app(StudentLeaveService::class)->apply($this->data(['from_date' => now()->addDays(3)->toDateString(), 'to_date' => now()->addDays(4)->toDateString()]));

        $this->applyExpectingError($this->data(['from_date' => now()->addDays(4)->toDateString(), 'to_date' => now()->addDays(6)->toDateString()]), 'from_date');

        // A rejected request frees its days.
        StudentLeaveApplication::query()->update(['status' => 'rejected']);
        app(StudentLeaveService::class)->apply($this->data(['from_date' => now()->addDays(4)->toDateString(), 'to_date' => now()->addDays(6)->toDateString()]));
        $this->assertSame(2, StudentLeaveApplication::count());
    }

    public function test_staff_only_leave_types_are_not_available_to_students(): void
    {
        $maternity = LeaveType::create(['name' => 'Maternity Leave', 'days_allowed' => 90, 'is_active' => true, 'for_students' => false]);
        $off = LeaveType::create(['name' => 'Off', 'days_allowed' => 5, 'is_active' => false, 'for_students' => true]);

        $this->applyExpectingError($this->data(['leave_type_id' => $maternity->id]), 'leave_type_id');
        $this->applyExpectingError($this->data(['leave_type_id' => $off->id]), 'leave_type_id');
    }

    public function test_the_admin_list_on_the_kit_trash_lifecycle_review_once_and_edit_rules(): void
    {
        $svc = app(StudentLeaveService::class);
        $a = $svc->apply($this->data());
        $b = $svc->apply($this->data(['from_date' => now()->addDays(10)->toDateString(), 'to_date' => now()->addDays(10)->toDateString()]));

        $this->get(route('leave.student.index'))->assertOk()
            ->assertViewHas('applications', fn ($p) => $p->total() === 2)->assertSee('Mehedi');
        $this->get(route('leave.student.show', $a))->assertOk()->assertSee('Fever');
        $this->get(route('leave.student.edit', $a))->assertOk();

        // The edit goes through the same rules: an error comes back to the form, never a 500.
        $this->put(route('leave.student.update', $a), ['leave_type_id' => $this->sick->id, 'from_date' => '2020-01-01',
            'to_date' => '2020-01-02', 'reason' => 'x'])->assertSessionHasErrors('from_date');
        $this->put(route('leave.student.update', $a), ['leave_type_id' => $this->sick->id, 'from_date' => $a->from_date->toDateString(),
            'to_date' => $a->to_date->toDateString(), 'reason' => ''])->assertSessionHasErrors('reason');
        $this->put(route('leave.student.update', $a), ['leave_type_id' => $this->sick->id, 'from_date' => $a->from_date->toDateString(),
            'to_date' => $a->to_date->toDateString(), 'reason' => 'Cold'])->assertSessionHasNoErrors();
        $this->assertSame('Cold', $a->fresh()->reason);

        $this->post(route('leave.student.review', $a), ['status' => 'approved'])->assertSessionHas('status');
        $this->post(route('leave.student.review', $a), ['status' => 'rejected'])->assertSessionHas('error');
        $this->assertSame('approved', $a->fresh()->status);
        $this->get(route('leave.student.edit', $a))->assertRedirect(route('leave.student.show', $a));

        $this->delete(route('leave.student.destroy', $b))->assertRedirect();
        $this->assertSoftDeleted($b);
        $this->get(route('leave.student.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('applications', fn ($p) => $p->total() === 1 && $p->first()->is($b));
        $this->post(route('leave.student.restore', $b->id));
        $this->assertNotSoftDeleted($b);
        $this->delete(route('leave.student.destroy', $b));
        $this->delete(route('leave.student.force', $b->id))->assertSessionHas('status');
        $this->assertNull(StudentLeaveApplication::withTrashed()->find($b->id));

        $this->post(route('leave.student.bulk'), ['action' => 'delete', 'ids' => [$a->id]]);
        $this->assertSoftDeleted($a);
    }

    public function test_only_leave_approvers_may_use_the_admin_screens(): void
    {
        $a = app(StudentLeaveService::class)->apply($this->data());
        $this->actingAsRole('teacher');

        $this->get(route('leave.student.index'))->assertForbidden();
        $this->delete(route('leave.student.destroy', $a))->assertForbidden();
        $this->post(route('leave.student.review', $a), ['status' => 'approved'])->assertForbidden();
    }
}
