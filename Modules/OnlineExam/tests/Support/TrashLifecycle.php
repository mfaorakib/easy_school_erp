<?php

namespace Modules\OnlineExam\Tests\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The system-wide trash contract (see docs/UI-KIT.md) as a reusable test: soft delete ->
 * Trash tab -> restore -> force delete, bulk actions, pagination + serial numbers + search,
 * and permission denied. Shaped like Modules/Fees/tests/Feature/FeeGroupTrashTest.
 *
 * A test class using it supplies routeBase(), viewVar(), model(), make($name) and, only when a
 * route needs more than the default, the *Url() hooks. `make()` must produce a record whose
 * searchable text contains $name.
 */
trait TrashLifecycle
{
    /** Route name prefix, e.g. "onlineexam.groups". */
    abstract protected function routeBase(): string;

    /** The view variable holding the paginator on the index page. */
    abstract protected function viewVar(): string;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function make(string $name): Model;

    protected function indexUrl(array $query = []): string
    {
        return route($this->routeBase().'.index', $query);
    }

    protected function deleteUrl(Model $m): string
    {
        return route($this->routeBase().'.destroy', $m->getKey());
    }

    protected function restoreUrl(Model $m): string
    {
        return route($this->routeBase().'.restore', $m->getKey());
    }

    protected function forceUrl(Model $m): string
    {
        return route($this->routeBase().'.force', $m->getKey());
    }

    protected function bulkUrl(): string
    {
        return route($this->routeBase().'.bulk');
    }

    /** A role that holds the view permission but never the delete permission. */
    protected function deniedRole(): string
    {
        return 'teacher';
    }

    private function gone(Model $m): ?Model
    {
        return ($this->model())::withTrashed()->find($m->getKey());
    }

    public function test_delete_restore_and_force_delete_follow_the_trash_contract(): void
    {
        $m = $this->make('Zebra Alpha');

        // Delete = soft delete: gone from the Active tab, listed in the Trash tab.
        $this->delete($this->deleteUrl($m))->assertRedirect();
        $this->assertSoftDeleted($m);
        $this->get($this->indexUrl())->assertOk()
            ->assertViewHas($this->viewVar(), fn ($p) => $p->total() === 0);
        $this->get($this->indexUrl(['trashed' => 1]))->assertOk()
            ->assertViewHas($this->viewVar(), fn ($p) => $p->total() === 1 && $p->first()->is($m));

        // Restore brings it back.
        $this->post($this->restoreUrl($m))->assertRedirect();
        $this->assertNotSoftDeleted($m);

        // Force delete refuses a live record, and removes a trashed one for good.
        $this->delete($this->forceUrl($m))->assertSessionHas('error');
        $this->assertNotNull(($this->model())::find($m->getKey()));

        $m->delete();
        $this->delete($this->forceUrl($m))->assertSessionHas('status');
        $this->assertNull($this->gone($m));
    }

    public function test_bulk_delete_restore_and_force(): void
    {
        $a = $this->make('Bulk A');
        $b = $this->make('Bulk B');

        $this->post($this->bulkUrl(), ['action' => 'delete', 'ids' => [$a->getKey(), $b->getKey()]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post($this->bulkUrl(), ['action' => 'restore', 'ids' => [$a->getKey()]]);
        $this->assertNotSoftDeleted($a);

        $this->post($this->bulkUrl(), ['action' => 'force', 'ids' => [$b->getKey()]]);
        $this->assertNull($this->gone($b));

        $this->post($this->bulkUrl(), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_the_list_is_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 25) as $i) {
            $this->make(sprintf('Rec %02d', $i));
        }

        $this->get($this->indexUrl(['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertViewHas($this->viewVar(), fn ($p) => $p->total() === 25 && $p->currentPage() === 2 && $p->perPage() === 10)
            ->assertSee('Showing 11–20 of 25');

        $this->get($this->indexUrl(['q' => 'Rec 07']))
            ->assertOk()
            ->assertViewHas($this->viewVar(), fn ($p) => $p->total() === 1);
    }

    public function test_a_user_without_delete_permission_cannot_trash_restore_or_force_delete(): void
    {
        $m = $this->make('Protected Eps');
        $this->actingAsRole($this->deniedRole());

        $this->delete($this->deleteUrl($m))->assertForbidden();
        $this->post($this->restoreUrl($m))->assertForbidden();
        $this->delete($this->forceUrl($m))->assertForbidden();
        $this->post($this->bulkUrl(), ['action' => 'delete', 'ids' => [$m->getKey()]])->assertForbidden();
    }
}
