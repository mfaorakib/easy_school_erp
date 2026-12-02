<?php

namespace Modules\Settings\Tests\Feature;

use Modules\Settings\Models\Holiday;

/** Settings > Holidays: the trash contract (as FeeGroupTrashTest) plus ST-2. */
class HolidayTest extends SettingsTestCase
{
    private function holiday(string $title = 'Eid break', string $from = '2026-06-10', string $to = '2026-06-12'): Holiday
    {
        return Holiday::create(['title' => $title, 'from_date' => $from, 'to_date' => $to]);
    }

    // ------------------------------------------------------------ Trash contract

    public function test_delete_moves_a_holiday_to_the_trash_and_the_trash_tab_lists_it(): void
    {
        $h = $this->holiday();

        $this->delete(route('settings.holidays.destroy', $h))->assertRedirect();

        $this->assertSoftDeleted($h);
        $this->get(route('settings.holidays.index'))->assertOk()->assertViewHas('holidays', fn ($p) => $p->total() === 0);
        $this->get(route('settings.holidays.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('holidays', fn ($p) => $p->total() === 1 && $p->first()->is($h));
    }

    public function test_restore_and_force_delete(): void
    {
        $h = $this->holiday();
        $h->delete();

        $this->post(route('settings.holidays.restore', $h->id))->assertRedirect();
        $this->assertNotSoftDeleted($h);

        // A live row can't be force deleted.
        $this->delete(route('settings.holidays.force', $h->id))->assertSessionHas('error');
        $this->assertNotNull(Holiday::find($h->id));

        $h->delete();
        $this->delete(route('settings.holidays.force', $h->id))->assertSessionHas('status');
        $this->assertNull(Holiday::withTrashed()->find($h->id));
    }

    public function test_bulk_delete_restore_and_force(): void
    {
        $a = $this->holiday('A', '2026-03-01', '2026-03-02');
        $b = $this->holiday('B', '2026-04-01', '2026-04-02');

        $this->post(route('settings.holidays.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post(route('settings.holidays.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);

        $this->post(route('settings.holidays.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(Holiday::withTrashed()->find($b->id));

        $this->post(route('settings.holidays.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_the_list_is_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 25) as $i) {
            $day = sprintf('2026-%02d-%02d', ($i % 12) + 1, ($i % 27) + 1);
            $this->holiday(sprintf('Holiday %02d', $i), $day, $day);
        }

        $this->get(route('settings.holidays.index', ['per_page' => 10, 'page' => 2, 'q' => 'Holiday']))
            ->assertOk()->assertSee('Showing 11–20 of 25');

        $this->get(route('settings.holidays.index', ['q' => 'Holiday 07']))
            ->assertOk()->assertSee('Holiday 07')->assertDontSee('Holiday 08');
    }

    public function test_a_user_without_manage_permission_cannot_change_holidays(): void
    {
        $h = $this->holiday();
        $this->actingAsRole('teacher');

        $this->delete(route('settings.holidays.destroy', $h))->assertForbidden();
        $this->post(route('settings.holidays.restore', $h->id))->assertForbidden();
        $this->delete(route('settings.holidays.force', $h->id))->assertForbidden();
        $this->post(route('settings.holidays.bulk'), ['action' => 'delete', 'ids' => [$h->id]])->assertForbidden();
    }

    // ------------------------------------------------------------------- ST-2

    private function data(array $over = []): array
    {
        return $over + ['title' => 'Winter break', 'from_date' => '2026-12-20', 'to_date' => '2026-12-31'];
    }

    public function test_a_holiday_can_be_created_edited_and_shown(): void
    {
        $this->post(route('settings.holidays.store'), $this->data())->assertSessionHasNoErrors()->assertRedirect(route('settings.holidays.index'));

        $h = Holiday::firstOrFail();
        $this->get(route('settings.holidays.show', $h))->assertOk()->assertSee('Winter break')->assertSee('12');

        // Saving a holiday on its own dates is not a clash with itself.
        $this->put(route('settings.holidays.update', $h), $this->data(['title' => 'Winter holidays']))->assertSessionHasNoErrors();
        $this->assertSame('Winter holidays', $h->fresh()->title);
    }

    public function test_an_absurdly_long_holiday_is_refused(): void
    {
        // The QA range: 2026 to 2030, 1,492 days.
        $this->post(route('settings.holidays.store'), $this->data(['from_date' => '2026-12-01', 'to_date' => '2030-12-31']))
            ->assertSessionHasErrors('to_date');
        $this->post(route('settings.holidays.store'), $this->data(['from_date' => '2026-01-01', 'to_date' => '2026-05-01']))
            ->assertSessionHasErrors('to_date');

        $this->assertSame(0, Holiday::count());

        // A school's long break is fine.
        $this->post(route('settings.holidays.store'), $this->data(['from_date' => '2026-06-01', 'to_date' => '2026-07-30']))->assertSessionHasNoErrors();
    }

    public function test_an_end_before_the_start_and_silly_years_are_refused(): void
    {
        $this->post(route('settings.holidays.store'), $this->data(['from_date' => '2026-12-31', 'to_date' => '2026-12-20']))->assertSessionHasErrors('to_date');
        $this->post(route('settings.holidays.store'), $this->data(['from_date' => '1900-01-01', 'to_date' => '1900-01-02']))->assertSessionHasErrors('from_date');
        $this->post(route('settings.holidays.store'), $this->data(['from_date' => '9999-12-30', 'to_date' => '9999-12-31']))->assertSessionHasErrors();
        $this->post(route('settings.holidays.store'), $this->data(['title' => str_repeat('t', 256)]))->assertSessionHasErrors('title');
    }

    public function test_a_duplicate_or_overlapping_holiday_is_refused_and_names_the_clash(): void
    {
        $this->holiday('Eid break', '2026-06-10', '2026-06-12');

        // Exact duplicate.
        $this->post(route('settings.holidays.store'), $this->data(['title' => 'Eid break', 'from_date' => '2026-06-10', 'to_date' => '2026-06-12']))
            ->assertSessionHasErrors('from_date');
        // Overlap at either end, and one that swallows it.
        foreach ([['2026-06-12', '2026-06-14'], ['2026-06-08', '2026-06-10'], ['2026-06-01', '2026-06-30'], ['2026-06-11', '2026-06-11']] as [$f, $t]) {
            $this->post(route('settings.holidays.store'), $this->data(['title' => 'Other', 'from_date' => $f, 'to_date' => $t]))
                ->assertSessionHasErrors('from_date');
        }

        $this->assertStringContainsString('Eid break', session('errors')->first('from_date'));
        $this->assertSame(1, Holiday::count());

        // The next day is free.
        $this->post(route('settings.holidays.store'), $this->data(['title' => 'Next', 'from_date' => '2026-06-13', 'to_date' => '2026-06-13']))->assertSessionHasNoErrors();
        $this->assertSame(2, Holiday::count());
    }

    public function test_editing_cannot_move_a_holiday_onto_another(): void
    {
        $this->holiday('First', '2026-06-10', '2026-06-12');
        $second = $this->holiday('Second', '2026-07-10', '2026-07-12');

        $this->put(route('settings.holidays.update', $second), $this->data(['title' => 'Second', 'from_date' => '2026-06-11', 'to_date' => '2026-06-11']))
            ->assertSessionHasErrors('from_date');
    }

    public function test_a_trashed_holiday_does_not_block_its_dates(): void
    {
        $this->holiday('Old', '2026-06-10', '2026-06-12')->delete();

        $this->post(route('settings.holidays.store'), $this->data(['title' => 'New', 'from_date' => '2026-06-10', 'to_date' => '2026-06-12']))->assertSessionHasNoErrors();
    }
}
