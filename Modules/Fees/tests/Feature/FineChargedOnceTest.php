<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeRules;
use Modules\Fees\Services\FeeService;
use Tests\TestCase;

/**
 * Late fines on an instalment plan.
 *
 * Found in the browser: a 1,200 fee carrying a 5% late fine was paid in two
 * instalments and the 60 fine was charged on both, because the collect
 * screen pre-fills the fine box with the fine still "due" and that figure
 * ignored what had already been collected.
 */
class FineChargedOnceTest extends TestCase
{
    use RefreshDatabase;

    private FeeAssignment $assignment;

    private FeeService $fees;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        // These tests are about the AUTOMATIC late fine, which is a school setting that is off by default (Fees -> Fee rules).
        app(FeeRules::class)->setAutoLateFine(true);

        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Late'] + $placement);

        $master = FeeMaster::create([
            'fee_group_id' => FeeGroup::create(['name' => 'Monthly', 'is_active' => true])->id,
            'fee_type_id' => FeeType::create(['name' => 'Tuition', 'is_active' => true])->id,
            'class_id' => $placement['class_id'],
            'amount' => 1000,
            'due_date' => now()->subDays(10)->toDateString(),
            'fine_type' => 'percentage',
            'fine_value' => 5,
        ]);

        $this->fees = app(FeeService::class);
        $this->assignment = $this->fees->assignToStudent($master, $student->id);
    }

    public function test_an_overdue_fee_shows_its_fine_before_anything_is_paid(): void
    {
        $this->assertSame(50.0, $this->fees->balance($this->assignment)['fineDue']);
    }

    public function test_the_fine_is_no_longer_due_once_it_has_been_collected(): void
    {
        $this->fees->collect($this->assignment, ['amount' => 400, 'fine' => 50, 'method' => 'Cash']);

        $balance = $this->fees->balance($this->assignment->fresh());

        $this->assertSame(600.0, $balance['due']);
        $this->assertSame(0.0, $balance['fineDue']);
    }

    public function test_a_partly_collected_fine_leaves_only_the_remainder(): void
    {
        $this->fees->collect($this->assignment, ['amount' => 400, 'fine' => 20, 'method' => 'Cash']);

        $this->assertSame(30.0, $this->fees->balance($this->assignment->fresh())['fineDue']);
    }

    public function test_the_collect_screen_does_not_prefill_a_fine_that_was_already_paid(): void
    {
        $this->fees->collect($this->assignment, ['amount' => 400, 'fine' => 50, 'method' => 'Cash']);

        $html = $this->get('/fees/collect?student_id='.$this->assignment->student_id)->getContent();

        $this->assertMatchesRegularExpression('/name="fine"[^>]*value="0"/', $html);
    }
}
