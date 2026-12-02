<?php

namespace Modules\Documents\Services;

use App\Core\Support\TableQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\HumanResource\Models\Staff;

/**
 * Who a clerk can pick on the ID card / certificate screens.
 *
 * Both screens list students (by class/section) or staff, searchable, newest
 * page first, and offer "only those not printed yet". The list is paginated, so
 * a class bigger than a page cannot be ticked row by row - "everyone matching
 * the filters" is resolved here too, from the SAME query, so what is printed is
 * exactly what the list showed.
 */
class HolderPicker
{
    /** Hard cap for "everyone matching" (and for ticked rows) so one click cannot render a whole school. */
    public const MAX_ALL = 500;

    /** The cap in force: always MAX_ALL (500) unless `documents.max_all` is set (tests, or an operator who wants it lower). */
    public static function cap(): int
    {
        return max(1, (int) config('documents.max_all', self::MAX_ALL));
    }

    public function __construct(private DocumentPrintHistory $printHistory) {}

    /** Student enrolments (one per student) the filters match, in roll order. */
    public function studentRecords(Request $request, string $documentType, ?int $templateId = null): Builder
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $query = StudentRecord::live()
            ->whereHas('student')
            ->with('student')
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no']))
            ->orderBy('roll_no')
            ->orderBy('id');

        if ($request->boolean('unprinted_only')) {
            $query->whereNotIn('student_id', $this->printHistory->printedIds($documentType, 'student', $templateId) ?: [0]);
        }

        return $query;
    }

    /** Staff the filters match. */
    public function staff(Request $request, string $documentType, bool $activeOnly, ?int $templateId = null): Builder
    {
        $query = Staff::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['full_name', 'staff_no']))
            ->orderByDesc('is_active')
            ->orderBy('full_name');

        if ($request->boolean('unprinted_only')) {
            $query->whereNotIn('id', $this->printHistory->printedIds($documentType, 'staff', $templateId) ?: [0]);
        }

        return $query;
    }

    /** The page of holders (Student or Staff models) for the picker table. */
    public function page(Request $request, string $documentType, string $holderType, bool $staffActiveOnly, ?int $templateId = null): LengthAwarePaginator
    {
        $size = TableQuery::perPage($request, 50);

        if ($holderType === 'staff') {
            return $this->staff($request, $documentType, $staffActiveOnly, $templateId)->paginate($size)->withQueryString();
        }

        return $this->studentRecords($request, $documentType, $templateId)
            ->paginate($size)
            ->withQueryString()
            ->through(fn (StudentRecord $r) => $r->student);
    }

    /**
     * Ids to print: the ticked ones, or - when "everyone matching the filters"
     * is chosen - every holder the list's own filters match (capped).
     *
     * @return list<int>
     */
    public function idsFor(Request $request, string $documentType, string $holderType, bool $staffActiveOnly, ?int $templateId = null): array
    {
        if (! $request->boolean('all_matching')) {
            return array_values(array_map('intval', (array) $request->input('holder_ids', [])));
        }

        if ($holderType === 'staff') {
            return $this->staff($request, $documentType, $staffActiveOnly, $templateId)->limit(self::cap())->pluck('id')->map(fn ($i) => (int) $i)->all();
        }

        return $this->studentRecords($request, $documentType, $templateId)->limit(self::cap())->pluck('student_id')->map(fn ($i) => (int) $i)->unique()->values()->all();
    }

    /**
     * Resolve ids to models, in the order given (so a printed batch comes out in the
     * roll order the list showed, not in whatever order MySQL returned the rows).
     * Students arrive with their guardian already loaded: a certificate names the
     * parents, and 500 lazy loads would be 500 extra queries.
     *
     * @return \Illuminate\Support\Collection<int,Student|Staff>
     */
    public function holders(string $holderType, array $ids)
    {
        $models = $holderType === 'staff'
            ? Staff::with(['designation', 'department'])->whereIn('id', $ids)->get()
            : Student::with('guardian')->whereIn('id', $ids)->get();

        $order = array_flip(array_values(array_map('intval', $ids)));

        return $models->sortBy(fn ($m) => $order[(int) $m->id] ?? PHP_INT_MAX)->values();
    }
}
