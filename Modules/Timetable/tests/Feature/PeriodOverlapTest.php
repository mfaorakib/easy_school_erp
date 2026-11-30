<?php

namespace Modules\Timetable\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Timetable\Models\ClassPeriod;
use Tests\TestCase;

/** Found in the browser: a 15:20-16:00 period saved on top of an existing 15:00-15:40 one. */
class PeriodOverlapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        ClassPeriod::create(['name' => 'P1', 'start_time' => '15:00', 'end_time' => '15:40', 'position' => 1, 'is_active' => true]);
    }

    private function save(string $name, string $from, string $to, bool $active = true)
    {
        return $this->post('/timetable/periods', ['name' => $name, 'start_time' => $from, 'end_time' => $to, 'is_active' => $active ? 1 : 0]);
    }

    public function test_a_period_overlapping_another_is_refused(): void
    {
        $this->save('Overlap', '15:20', '16:00')->assertSessionHasErrors('start_time');

        $this->assertSame(1, ClassPeriod::count());
    }

    public function test_a_period_that_starts_when_the_other_ends_is_fine(): void
    {
        $this->save('Next', '15:40', '16:20')->assertSessionHasNoErrors();

        $this->assertSame(2, ClassPeriod::count());
    }

    public function test_an_inactive_period_may_overlap(): void
    {
        $this->save('Old', '15:10', '15:50', false)->assertSessionHasNoErrors();
    }

    public function test_editing_a_period_does_not_clash_with_itself(): void
    {
        $period = ClassPeriod::first();

        $this->put("/timetable/periods/{$period->id}", ['name' => 'P1 renamed', 'start_time' => '15:00', 'end_time' => '15:45', 'is_active' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame('P1 renamed', $period->fresh()->name);
    }
}
