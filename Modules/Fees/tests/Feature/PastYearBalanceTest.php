<?php

namespace Modules\Fees\Tests\Feature;

use App\Core\Support\Context;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/**
 * FeeMaster and FeeDiscount are year-scoped. Once another year becomes the active one, a PAST
 * year's assignment could no longer find its own master or discounts, so FeeService::balance()
 * read it as an amount of 0 and a due of 0 - the student's old fees silently looked settled
 * (found while building the student profile's all-years fee tab).
 */
class PastYearBalanceTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function makeNextYearActive(): AcademicYear
    {
        AcademicYear::query()->update(['is_active' => false]);
        $next = AcademicYear::create([
            'title' => 'Next Session', 'year' => (int) date('Y') + 1,
            'start_date' => (date('Y') + 1).'-01-01', 'end_date' => (date('Y') + 1).'-12-31', 'is_active' => true,
        ]);
        Context::flush();

        return $next;
    }

    public function test_a_past_years_fee_keeps_its_amount_discount_and_due_after_the_year_changes(): void
    {
        $a = $this->assignment(1000);
        $a->discounts()->attach($this->discount(['name' => 'Staff child', 'amount_type' => 'percentage', 'amount' => 10])->id);
        $this->pay($a, 300);

        $before = app(FeeService::class)->balance(FeeAssignment::find($a->id));
        $this->assertSame(1000.0, $before['amount']);
        $this->assertSame(100.0, $before['discount']);
        $this->assertSame(600.0, $before['due']);

        $this->makeNextYearActive();

        // A plain lookup now hides last year's row, so read it across years, as the profile does.
        $old = FeeAssignment::allYears()->findOrFail($a->id);
        $after = app(FeeService::class)->balance($old);

        $this->assertSame($before['amount'], $after['amount']);
        $this->assertSame($before['discount'], $after['discount']);
        $this->assertSame($before['due'], $after['due']);
        $this->assertSame('partial', $after['status']);
    }

    public function test_a_past_years_assignment_read_with_eager_loads_is_not_zeroed_either(): void
    {
        $a = $this->assignment(800);
        $this->makeNextYearActive();

        // The shape carryForwardUnpaid() and the profile use: allYears() + eager relations.
        $old = FeeAssignment::allYears()->with(['master', 'discounts', 'payments'])->findOrFail($a->id);
        $balance = app(FeeService::class)->balance($old);

        $this->assertSame(800.0, $balance['amount']);
        $this->assertSame(800.0, $balance['due']);
        $this->assertSame('unpaid', $balance['status']);
    }

    public function test_the_active_years_own_balance_is_unchanged(): void
    {
        $a = $this->assignment(500);
        $this->pay($a, 500);

        $balance = app(FeeService::class)->balance(FeeAssignment::find($a->id));

        $this->assertSame(500.0, $balance['amount']);
        $this->assertEquals(0, $balance['due']);   // max(0, …) yields an int 0 when settled
        $this->assertSame('paid', $balance['status']);
    }
}
