<?php

namespace Modules\Fees\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The filters of the Receipts list (search, method, date range) — one definition shared by the
 * list itself and by "print everything that matches the current filters", so the print can never
 * pick a different set of receipts than the one the user is looking at.
 */
final class PaymentListFilter
{
    /** Query-string keys that make up the filter (the Active | Trash tab is NOT one: voided receipts are never printed). */
    public const KEYS = ['q', 'method', 'from', 'to'];

    public static function apply(Builder $query, Request $request): Builder
    {
        Search::apply($query, $request, ['receipt_no', 'reference', 'assignment.student.full_name', 'assignment.student.admission_no']);

        return $query
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->query('method')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('paid_on', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('paid_on', '<=', $request->query('to')));
    }
}
