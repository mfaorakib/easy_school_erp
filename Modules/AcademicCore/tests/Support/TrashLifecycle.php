<?php

namespace Modules\AcademicCore\Tests\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The reference trash-contract test (soft delete -> Trash tab -> restore -> force delete,
 * bulk, pagination + serial numbers + search, permission denied) as a trait, so every
 * converted resource of this agent's modules proves the same thing the same way.
 *
 * A test class using it supplies: routeBase(), viewVar(), model(), make($name), and
 * (only when a route needs more than the default) the *Url() hooks.
 */
trait TrashLifecycle
{
    /** Route name prefix, e.g. "academic.classes". */
    abstract protected function routeBase(): string;

    /** The view variable holding the paginator on the index page. */
    abstract protected function viewVar(): string;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** A live record whose searchable text contains $name. */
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

    /** Live rows that exist before the test creates any (e.g. the seeded active academic year). */
    protected function baseline(): int
    {
        return 0;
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

    public function test_delete_moves_a_record_to_the_trash_and_the_trash_tab_lists_it(): void
    {
        $m = $this->make('Zebra Alpha');

        $this->delete($this->deleteUrl($m))->assertRedirect();

        $this->assertSoftDeleted($m);
        $this->get($this->indexUrl())->assertOk()
            ->assertViewHas($this->viewVar(), fn ($p) => $p->total() === $this->baseline());
        $this->get($this->indexUrl(['trashed' => 1]))->assertOk()
            ->assertViewHas($this->viewVar(), fn ($p) => $p->total() === 1 && $p->first()->is($m));
    }

    public function test_restore_brings_it_back(): void
    {
        $m = $this->make('Zebra Beta');
        $m->delete();

        $this->post($this->restoreUrl($m))->assertRedirect();

        $this->assertNotSoftDeleted($m);
    }

    public function test_force_delete_only_works_on_a_trashed_record(): void
    {
        $live = $this->make('Live Gamma');
        $this->delete($this->forceUrl($live))->assertSessionHas('error');
        $this->assertNotNull(($this->model())::find($live->getKey()));

        $trashed = $this->make('Gone Delta');
        $trashed->delete();
        $this->delete($this->forceUrl($trashed))->assertSessionHas('status');
        $this->assertNull($this->gone($trashed));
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
    }

    public function test_bulk_with_nothing_selected_is_a_validation_error(): void
    {
        $this->post($this->bulkUrl(), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    public function test_the_list_is_paginated_searchable_and_numbered_across_pages(): void
    {
        foreach (range(1, 25) as $i) {
            $this->make(sprintf('Rec %02d', $i));
        }

        $this->get($this->indexUrl(['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertViewHas($this->viewVar(), fn ($p) => $p->total() === 25 + $this->baseline() && $p->currentPage() === 2 && $p->perPage() === 10)
            ->assertSee('Showing 11–20 of '.(25 + $this->baseline()));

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
