<?php

namespace Modules\Payroll\Support;

use App\Core\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The filters of the Payslips list (month, status, search) — one definition shared by the list and by
 * "print everything that matches the current filters", so the print can never pick a different set of
 * payslips than the one the user is looking at. (The Active | Trash tab is not a filter: deleted
 * payslips are never printed.)
 */
final class PayslipListFilter
{
    /** Query-string keys that make up the filter. */
    public const KEYS = ['period', 'status', 'q'];

    public static function apply(Builder $query, Request $request): Builder
    {
        $period = $request->input('period');
        $status = $request->input('status');

        return $query
            ->when($period, fn ($q) => $q->where('period', $period))
            ->when(in_array($status, ['generated', 'paid'], true), fn ($q) => $q->where('status', $status))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'staff.staff_no', 'period']));
    }
}
