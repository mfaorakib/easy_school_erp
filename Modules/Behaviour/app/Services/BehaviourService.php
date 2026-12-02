<?php

namespace Modules\Behaviour\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Modules\AcademicCore\Models\Student;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;

/**
 * Behaviour recording. A record snapshots the type's point at the time it is
 * logged (positive = reward, negative = penalty). Per-student totals are the
 * sum of their record points for the active academic year.
 */
class BehaviourService
{
    public function record(int $studentId, int $typeId, string $date, ?string $comment = null): BehaviourRecord
    {
        $type = BehaviourType::findOrFail($typeId);

        return BehaviourRecord::create([
            'student_id' => $studentId,
            'behaviour_type_id' => $type->id,
            'incident_date' => $date,
            'comment' => $comment,
            'points' => $type->point,
            'created_by' => Auth::id(),
        ]);
    }

    /**
     * Edit a record. Its points are a snapshot of the type at logging time, so they
     * only change when the record is moved to another type.
     */
    public function update(BehaviourRecord $record, int $studentId, int $typeId, string $date, ?string $comment = null): BehaviourRecord
    {
        $points = $record->behaviour_type_id === $typeId
            ? $record->points
            : BehaviourType::findOrFail($typeId)->point;

        $record->update([
            'student_id' => $studentId,
            'behaviour_type_id' => $typeId,
            'incident_date' => $date,
            'comment' => $comment,
            'points' => $points,
        ]);

        return $record;
    }

    /**
     * The grouped query behind the report: one row per student with the number of
     * records, points gained (positive), points lost (negative) and the total.
     *
     * @param  array{q?:?string, class_id?:?int, section_id?:?int, behaviour_type_id?:?int, from?:?string, to?:?string}  $filters
     */
    public function reportQuery(array $filters = []): Builder
    {
        $term = trim((string) ($filters['q'] ?? ''));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return BehaviourRecord::query()
            ->selectRaw('student_id, SUM(points) as total, COUNT(*) as cnt, SUM(CASE WHEN points > 0 THEN points ELSE 0 END) as gained, SUM(CASE WHEN points < 0 THEN points ELSE 0 END) as lost')
            ->whereHas('student', function (Builder $s) use ($term, $like, $filters) {
                if ($term !== '') {
                    $s->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhere('admission_no', 'like', $like));
                }
                if (! empty($filters['class_id']) || ! empty($filters['section_id'])) {
                    $s->whereHas('liveRecord', function ($r) use ($filters) {
                        $r->when(! empty($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
                            ->when(! empty($filters['section_id']), fn ($q) => $q->where('section_id', $filters['section_id']));
                    });
                }
            })
            ->when(! empty($filters['behaviour_type_id']), fn ($q) => $q->where('behaviour_type_id', $filters['behaviour_type_id']))
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('incident_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('incident_date', '<=', $filters['to']))
            ->groupBy('student_id')
            ->orderByDesc('total')
            ->orderBy('student_id');
    }

    /**
     * Per-student point totals for the active year (only students with records), paginated.
     *
     * @param  array<string, mixed>  $filters  see reportQuery()
     */
    public function studentTotals(int $perPage = 20, array $filters = []): LengthAwarePaginator
    {
        $page = $this->reportQuery($filters)->paginate($perPage)->withQueryString();

        $this->attachStudents($page->getCollection());

        return $page;
    }

    /**
     * Every row of the report (for the export), students attached.
     *
     * @param  array<string, mixed>  $filters  see reportQuery()
     */
    public function allTotals(array $filters = [])
    {
        return $this->attachStudents($this->reportQuery($filters)->limit(5000)->get());
    }

    private function attachStudents($rows)
    {
        $students = Student::with(['liveRecord.schoolClass', 'liveRecord.section'])
            ->whereIn('id', $rows->pluck('student_id'))->get()->keyBy('id');

        foreach ($rows as $row) {
            $row->setRelation('student', $students->get($row->student_id));
        }

        return $rows;
    }
}
