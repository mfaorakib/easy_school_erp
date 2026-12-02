<?php

namespace Modules\Fees\Support;

use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Drop-in for ManagesTrash::restore(): a model whose "restoring" event refuses (a voided
 * payment that would now overpay the fee, a fee whose duplicate was re-created, ...)
 * throws PaymentChannel::inUse(); this shows that reason instead of a 500.
 *
 *     use GuardedTrash, ManagesTrash { GuardedTrash::restore insteadof ManagesTrash; }
 */
trait GuardedTrash
{
    public function restore(Request $request, $id): RedirectResponse
    {
        $model = $this->trashQuery()->findOrFail($id);

        try {
            if ($model->trashed()) {
                $model->restore();
            }
        } catch (QueryException $e) {
            return back()->with('error', $e->getPrevious()?->getMessage() ?: __('a4.cannot_restore'));
        }

        return back()->with('status', __('kit.restored', ['name' => $this->trashName($model)]));
    }
}
