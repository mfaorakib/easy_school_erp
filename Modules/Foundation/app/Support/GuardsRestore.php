<?php

namespace Modules\Foundation\Support;

use App\Core\Concerns\ManagesTrash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * ManagesTrash plus the two guards the plain trait cannot know about:
 *
 *  - restoreConflict(): bringing a record back must not create a duplicate of a live
 *    one (a class named "Class 6" was re-created after the first was trashed);
 *  - refuseForceDelete(): a hard delete must not cascade into students, payments or
 *    results (the database has ON DELETE CASCADE on most of these relations), so a
 *    controller throws from beforeForceDelete()/bulkDelete() and the kit reports the
 *    record as "still in use" / skipped, exactly as it does for a foreign-key error.
 *
 * Use it instead of `use ManagesTrash;` — the contract (trashModel(), the routes, the
 * flash messages) is unchanged.
 */
trait GuardsRestore
{
    use ManagesTrash {
        restore as protected restoreFromTrash;
        bulk as protected bulkFromTrash;
    }

    /** A message when restoring this record would clash with a live one, else null. */
    protected function restoreConflict(Model $model): ?string
    {
        return null;
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $model = $this->trashQuery()->findOrFail($id);

        if ($model->trashed() && ($why = $this->restoreConflict($model))) {
            return back()->with('error', $why);
        }

        return $this->restoreFromTrash($request, $id);
    }

    /** Bulk restore skips (and reports) records whose restore would clash with a live one. */
    public function bulk(Request $request): RedirectResponse
    {
        $ids = $request->input('ids');
        $skipped = 0;

        if ($request->input('action') === 'restore' && is_array($ids) && $ids !== []) {
            $blocked = [];
            foreach ($this->trashQuery()->whereKey($ids)->get() as $model) {
                if ($model->trashed() && $this->restoreConflict($model)) {
                    $blocked[] = (string) $model->getKey();
                }
            }

            if ($blocked !== []) {
                $skipped = count($blocked);
                $rest = array_values(array_filter($ids, fn ($id) => ! in_array((string) $id, $blocked, true)));

                if ($rest === []) {
                    return back()->with('error', __('kit.bulk_skipped', ['n' => $skipped]));
                }

                $request->merge(['ids' => $rest]);
            }
        }

        $response = $this->bulkFromTrash($request);

        return $skipped > 0 ? $response->with('error', __('kit.bulk_skipped', ['n' => $skipped])) : $response;
    }

    /** Abort a single/bulk operation the same way a foreign-key failure does. */
    protected function refuse(string $reason): never
    {
        throw new QueryException('mysql', $reason, [], new \RuntimeException($reason));
    }
}
