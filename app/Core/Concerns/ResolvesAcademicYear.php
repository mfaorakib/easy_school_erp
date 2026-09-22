<?php

namespace App\Core\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Foundation\Models\AcademicYear;

/**
 * One reading of ?academic_year_id= for every page that offers a session
 * picker, so the control means the same thing wherever it appears.
 *
 * Lives in app/Core rather than inside a module: it started in Accounting,
 * which put every other module in the position of either depending on
 * Accounting or hand-rolling the same eight input cases again.
 *
 * Deliberately never touches Context::academicYearId(): picking a session here
 * changes only what THIS page shows, so an accountant reviewing last session
 * cannot alter what anyone else sees at the same moment. The filtering is done
 * on academic_year_id, which is stamped when a row is created, rather than on
 * transaction_date — a session is not a calendar slice, so last session's fees
 * collected in January still belong to last session.
 */
trait ResolvesAcademicYear
{
    /**
     * @return array{years:Collection, year:?AcademicYear, yearId:?int}
     */
    protected function academicYearFilter(Request $request, bool $defaultToActive = true): array
    {
        $years = AcademicYear::orderByDesc('start_date')->get();

        $input = $request->input('academic_year_id', $defaultToActive ? 'current' : 'all');

        $yearId = match (true) {
            $input === 'all' || $input === '' || $input === null => null,
            $input === 'current' => optional(AcademicYear::current())->id,
            // An unknown or non-numeric id resolves to null, i.e. "all
            // sessions" — every page states in words which it is showing, so a
            // bad query string can never leave a figure captioned as one
            // session while it is really summing all of them.
            default => (int) $input ?: null,
        };

        $year = $years->firstWhere('id', $yearId);

        return ['years' => $years, 'year' => $year, 'yearId' => $year?->id];
    }
}
