<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Models\FeeGroup;
use Tests\TestCase;

/**
 * The reference test for the system-wide trash contract (soft delete -> trash tab
 * -> restore -> force delete, plus bulk actions, search and serial numbers).
 * Copy this shape for any resource converted to <x-ui.table> + ManagesTrash.
 */
class FeeGroupTrashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function group(string $name = 'Zebra Fund'): FeeGroup
    {
        return FeeGroup::create(['name' => $name, 'is_active' => true]);
    }

    public function test_delete_moves_a_group_to_the_trash_and_the_trash_tab_lists_it(): void
    {
        $g = $this->group();

        $this->delete(route('fees.groups.destroy', $g))->assertRedirect();

        $this->assertSoftDeleted($g);
        // (Assert on the view data: the "moved to the trash" toast names the record too.)
        $this->get(route('fees.groups.index'))->assertOk()
            ->assertViewHas('groups', fn ($p) => $p->total() === 0);
        $this->get(route('fees.groups.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('groups', fn ($p) => $p->total() === 1 && $p->first()->is($g));
    }

    public function test_restore_brings_it_back(): void
    {
        $g = $this->group();
        $g->delete();

        $this->post(route('fees.groups.restore', $g->id))->assertRedirect();

        $this->assertNotSoftDeleted($g);
    }

    public function test_force_delete_only_works_on_a_trashed_record(): void
    {
        $live = $this->group('Live');
        $this->delete(route('fees.groups.force', $live->id))->assertSessionHas('error');
        $this->assertNotNull(FeeGroup::find($live->id));

        $trashed = $this->group('Gone');
        $trashed->delete();
        $this->delete(route('fees.groups.force', $trashed->id))->assertSessionHas('status');
        $this->assertNull(FeeGroup::withTrashed()->find($trashed->id));
    }

    public function test_bulk_delete_restore_and_force(): void
    {
        $a = $this->group('A');
        $b = $this->group('B');

        $this->post(route('fees.groups.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post(route('fees.groups.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);

        $this->post(route('fees.groups.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(FeeGroup::withTrashed()->find($b->id));
    }

    public function test_bulk_with_nothing_selected_is_a_validation_error(): void
    {
        $this->post(route('fees.groups.bulk'), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_the_list_is_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 25) as $i) {
            $this->group(sprintf('Group %02d', $i));
        }

        $this->get(route('fees.groups.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertSee('Group 11')
            ->assertDontSee('Group 01')
            ->assertSee('Showing 11–20 of 25');

        $this->get(route('fees.groups.index', ['q' => 'Group 07']))
            ->assertOk()->assertSee('Group 07')->assertDontSee('Group 08');
    }

    public function test_a_user_without_delete_permission_cannot_trash_or_force_delete(): void
    {
        $g = $this->group();
        $this->actingAsRole('teacher');

        $this->delete(route('fees.groups.destroy', $g))->assertForbidden();
        $this->post(route('fees.groups.restore', $g->id))->assertForbidden();
        $this->delete(route('fees.groups.force', $g->id))->assertForbidden();
        $this->post(route('fees.groups.bulk'), ['action' => 'delete', 'ids' => [$g->id]])->assertForbidden();
    }
}
