<?php

namespace App\Core\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Restore, force-delete and bulk actions for a controller whose resource uses
 * SoftDeletes. This is the system-wide "soft delete + trash" contract:
 *
 *   destroy()       the controller's own method — a plain `$model->delete()` (soft)
 *   restore($id)    brings a trashed record back
 *   forceDestroy($id)   deletes a TRASHED record permanently (never a live one)
 *   bulk()          POST ids[] + action = delete | restore | force
 *
 * Usage in a controller:
 *
 *     use ManagesTrash;
 *     protected function trashModel(): string { return FeeGroup::class; }
 *
 *     // middleware: delete permission guards destroy, restore, forceDestroy and bulk
 *     new Middleware('permission:fees.masters.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
 *
 *     // index(): honour the Active | Trash tab
 *     $groups = $this->scopeTrash(FeeGroup::query(), $request)->orderBy('name')->paginate(TableQuery::perPage($request))->withQueryString();
 *
 * and in the module's routes (inside the same group as the resource):
 *
 *     Route::trashRoutes('groups', FeeGroupController::class, 'groups');
 *
 * which registers  POST groups/{id}/restore  (groups.restore),
 *                  DELETE groups/{id}/force   (groups.force),
 *                  POST groups/bulk           (groups.bulk).
 */
trait ManagesTrash
{
    /** @return class-string<Model> A model using SoftDeletes. */
    abstract protected function trashModel(): string;

    /** How a record is named in flash messages. */
    protected function trashName(Model $model): string
    {
        foreach (['name', 'title', 'full_name', 'label', 'receipt_no', 'code'] as $attr) {
            if (filled($model->getAttribute($attr))) {
                return (string) $model->getAttribute($attr);
            }
        }

        return '#'.$model->getKey();
    }

    /** Query used to find a record for restore / force delete (include trashed). */
    protected function trashQuery(): Builder
    {
        /** @var Builder $q */
        $q = ($this->trashModel())::query();

        return $q->withTrashed();
    }

    /** Hook: remove files etc. just before a record disappears for good. */
    protected function beforeForceDelete(Model $model): void
    {
        //
    }

    /** Active | Trash tab: `?trashed=1` shows only the trashed rows. */
    protected function scopeTrash(Builder $query, Request $request): Builder
    {
        return $request->boolean('trashed') ? $query->onlyTrashed() : $query;
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $model = $this->trashQuery()->findOrFail($id);

        if ($model->trashed()) {
            $model->restore();
        }

        return back()->with('status', __('kit.restored', ['name' => $this->trashName($model)]));
    }

    public function forceDestroy(Request $request, $id): RedirectResponse
    {
        $model = $this->trashQuery()->findOrFail($id);
        $name = $this->trashName($model);

        if (! $model->trashed()) {
            return back()->with('error', __('kit.not_trashed'));
        }

        try {
            DB::transaction(function () use ($model) {
                $this->beforeForceDelete($model);
                $model->forceDelete();
            });
        } catch (QueryException $e) {
            report($e);

            return back()->with('error', __('kit.in_use', ['name' => $name]));
        }

        return back()->with('status', __('kit.forced', ['name' => $name]));
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:delete,restore,force'],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required'],
        ], ['ids.required' => __('kit.bulk_none')]);

        $done = 0;
        $skipped = 0;
        $reasons = [];

        foreach ($this->trashQuery()->whereKey($data['ids'])->get() as $model) {
            try {
                switch ($data['action']) {
                    case 'delete':
                        if ($model->trashed()) { $skipped++; break; }
                        $this->bulkDelete($model);
                        $done++;
                        break;
                    case 'restore':
                        if (! $model->trashed()) { $skipped++; break; }
                        $model->restore();
                        $done++;
                        break;
                    case 'force':
                        if (! $model->trashed()) { $skipped++; break; }
                        DB::transaction(function () use ($model) {
                            $this->beforeForceDelete($model);
                            $model->forceDelete();
                        });
                        $done++;
                        break;
                }
            } catch (ValidationException $e) {
                // A guard refused this one record ("class has students", "book is on loan" ...):
                // skip it, keep going with the rest, and tell the user why.
                $skipped++;
                $reason = collect($e->errors())->flatten()->first();
                if ($reason) {
                    $reasons[] = (string) $reason;
                }
            } catch (QueryException $e) {
                report($e);
                $skipped++;
            }
        }

        $key = ['delete' => 'bulk_trashed', 'restore' => 'bulk_restored', 'force' => 'bulk_forced'][$data['action']];
        $back = back()->with('status', __('kit.'.$key, ['n' => $done]));

        if ($skipped === 0) {
            return $back;
        }

        $why = collect($reasons)->unique()->take(3)->implode(' ');

        return $back->with('error', trim(__('kit.bulk_skipped', ['n' => $skipped]).' '.$why));
    }

    /**
     * Soft-delete one record from a bulk action. Controllers whose destroy() has
     * guards (e.g. "cannot delete a class that has students") override this to
     * apply the same guard — a bulk delete must never bypass a single delete's rules.
     */
    protected function bulkDelete(Model $model): void
    {
        $model->delete();
    }
}
