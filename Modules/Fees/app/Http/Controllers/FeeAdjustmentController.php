<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeDiscount;
use Modules\Fees\Services\FeeService;

/**
 * A discount / waiver / scholarship on ONE student's fee ("reduce this student's fee"). Its own permission,
 * `fees.discounts.apply`, so a school can give it to a teacher without letting them collect money.
 * The optional free-text reference records who recommended the reduction.
 */
class FeeAdjustmentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.discounts.apply'),
        ];
    }

    public function attach(Request $request, FeeAssignment $assignment, FeeService $service)
    {
        $data = $request->validate([
            'fee_discount_id' => ['required', 'integer', 'exists:fee_discounts,id'],
            'reason' => ['required', 'string', 'max:500'],
            'reference_name' => ['nullable', 'string', 'max:150'],
        ]);
        $discount = FeeDiscount::findOrFail($data['fee_discount_id']);
        if (! $discount->is_active) {
            return back()->with('error', __('a4.discount_inactive', ['name' => $discount->name]));
        }
        $service->attachDiscount($assignment, $discount, $data['reason'], $request->user(), $data['reference_name'] ?? null);

        return redirect()->route('fees.collect.index', ['student_id' => $assignment->student_id])->with('status', __('a4.discount_applied'));
    }

    public function detach(FeeAssignment $assignment, FeeDiscount $discount, FeeService $service)
    {
        $service->detachDiscount($assignment, $discount);

        return redirect()->route('fees.collect.index', ['student_id' => $assignment->student_id])->with('status', __('a4.discount_removed'));
    }
}
