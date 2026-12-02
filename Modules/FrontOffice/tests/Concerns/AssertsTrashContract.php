<?php

namespace Modules\FrontOffice\Tests\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * The system-wide trash contract (docs/UI-KIT.md), asserted once for any resource:
 * delete -> trash tab -> restore -> force delete, bulk actions, numbered pagination
 * and "no delete permission -> 403". Copy of the shape of Fees' FeeGroupTrashTest.
 */
trait AssertsTrashContract
{
    /**
     * @param  Closure(string): Model  $make  creates one record; the argument is a unique label
     * @param  string  $prefix  route-name prefix, e.g. "module.things" (needs .index .destroy .restore .force .bulk)
     * @param  string  $viewVar  the paginator variable the index view receives
     * @param  array<string, mixed>  $query  extra query-string the index needs (e.g. a type filter)
     */
    protected function assertTrashLifecycle(Closure $make, string $prefix, string $viewVar, array $query = []): void
    {
        $a = $make('Alpha');

        // delete -> soft deleted, gone from Active, present in Trash
        $this->delete(route("{$prefix}.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route("{$prefix}.index", $query))->assertOk()
            ->assertViewHas($viewVar, fn ($p) => $p->total() === 0);
        $this->get(route("{$prefix}.index", $query + ['trashed' => 1]))->assertOk()
            ->assertViewHas($viewVar, fn ($p) => $p->total() === 1 && $p->first()->is($a));

        // restore
        $this->post(route("{$prefix}.restore", $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        // force delete: refused for a live row, allowed for a trashed one
        $this->delete(route("{$prefix}.force", $a->id))->assertSessionHas('error');
        $this->assertNotNull($a::query()->find($a->id));
        $a->delete();
        $this->delete(route("{$prefix}.force", $a->id))->assertSessionHas('status');
        $this->assertNull($a::withoutGlobalScopes()->withTrashed()->find($a->id));

        // bulk: delete, restore, force
        $b = $make('Bravo');
        $c = $make('Charlie');
        $this->post(route("{$prefix}.bulk"), ['action' => 'delete', 'ids' => [$b->id, $c->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->assertSoftDeleted($c);
        $this->post(route("{$prefix}.bulk"), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route("{$prefix}.bulk"), ['action' => 'force', 'ids' => [$c->id]]);
        $this->assertNull($c::withoutGlobalScopes()->withTrashed()->find($c->id));

        $this->post(route("{$prefix}.bulk"), ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    /** 25 rows -> page 2 of 10 reads "Showing 11–20 of 25", and the serial column continues. */
    protected function assertNumberedPagination(Closure $make, string $prefix, string $viewVar, array $query = []): void
    {
        foreach (range(1, 25) as $i) {
            $make(sprintf('Row%02d', $i));
        }

        $this->get(route("{$prefix}.index", $query + ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11–20 of 25')
            ->assertViewHas($viewVar, fn ($p) => $p->firstItem() === 11 && $p->count() === 10);
    }

    protected function assertDeleteNeedsPermission(Closure $make, string $prefix): void
    {
        $m = $make('Guarded');
        $this->actingAsRole('teacher');

        $this->delete(route("{$prefix}.destroy", $m))->assertForbidden();
        $this->post(route("{$prefix}.restore", $m->id))->assertForbidden();
        $this->delete(route("{$prefix}.force", $m->id))->assertForbidden();
        $this->post(route("{$prefix}.bulk"), ['action' => 'delete', 'ids' => [$m->id]])->assertForbidden();
    }
}
