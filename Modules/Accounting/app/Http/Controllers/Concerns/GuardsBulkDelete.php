<?php

namespace Modules\Accounting\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Lets a controller that uses ManagesTrash keep a business rule on BULK delete
 * ("a head with transactions cannot be deleted") without aborting the whole
 * batch: the blocked records are left out, the rest are trashed, and the user is
 * told how many were skipped. A bulk action must never slip past a rule that the
 * single delete enforces.
 *
 *   use ManagesTrash { bulk as protected trashBulk; }
 *   use GuardsBulkDelete;
 *
 *   public function bulk(Request $request): RedirectResponse
 *   {
 *       return $this->guardedBulk($request, fn () => $this->trashBulk($request));
 *   }
 *
 *   protected function deleteBlocker(Model $model): ?string { ... }   // null = may be deleted
 */
trait GuardsBulkDelete
{
    /** Why this record may not be moved to the trash, or null when it may. */
    abstract protected function deleteBlocker(Model $model): ?string;

    protected function guardedBulk(Request $request, \Closure $trashBulk): RedirectResponse
    {
        $skipped = 0;

        if ($request->input('action') === 'delete' && is_array($request->input('ids'))) {
            $ids = array_values($request->input('ids'));
            $blocked = $this->trashQuery()->whereKey($ids)->get()
                ->filter(fn (Model $m) => ! $m->trashed() && $this->deleteBlocker($m) !== null)
                ->pluck($this->trashQuery()->getModel()->getKeyName())
                ->map(fn ($id) => (string) $id)
                ->all();

            $skipped = count($blocked);
            $request->merge(['ids' => array_values(array_filter($ids, fn ($id) => ! in_array((string) $id, $blocked, true)))]);

            if ($request->input('ids') === [] && $skipped > 0) {
                return back()->with('error', __('a3.bulk_blocked', ['n' => $skipped]));
            }
        }

        $response = $trashBulk();

        return $skipped > 0 && $response instanceof RedirectResponse
            ? $response->with('error', __('a3.bulk_blocked', ['n' => $skipped]))
            : $response;
    }
}
