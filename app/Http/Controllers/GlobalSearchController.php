<?php

namespace App\Http\Controllers;

use App\Support\SidebarNav;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AcademicCore\Models\Student;
use Modules\HumanResource\Models\Staff;

/**
 * Backs the top-bar search (Ctrl+K on a keyboard, the magnifier on a phone).
 *
 * The menu pages are matched in the browser from the sidebar's own link index,
 * so this only answers the question the menu cannot: "which student / staff
 * member is this?" - by name, admission number, roll, phone (the student's own
 * or a parent's), the way a front-office clerk actually looks someone up.
 *
 * Unlike PickerSearchController (a form field that must find any student),
 * this one hands out profile links and contact details, so it is permission
 * gated: students need `students.view`, staff need `hr.view`, exactly what the
 * pages they link to demand. A user with neither gets empty lists, not a 403,
 * because the box is on every page and the menu half still works for them.
 */
class GlobalSearchController extends Controller
{
    private const LIMIT = 8;

    public function __invoke(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $user = $request->user();

        if (mb_strlen($term) < 2) {
            return response()->json(['students' => [], 'staff' => []]);
        }

        return response()->json([
            'students' => $user->can('students.view') ? $this->students($term, $user->can('fees.view')) : [],
            'staff' => $user->can('hr.view') ? $this->staff($term) : [],
        ]);
    }

    /**
     * The menu half of the box: every page this user can open, in menu order.
     *
     * Served separately (and cached by the browser for a short while) rather
     * than embedded in every page: it is ~170 links, and the layout is sent on
     * every navigation. Built by the same SidebarNav the sidebar uses, so it
     * obeys the same licence / permission / Sidebar-Manager filtering and can
     * never offer a page the sidebar would hide.
     */
    public function pages(SidebarNav $nav): JsonResponse
    {
        // `active` is "the page being viewed" - meaningless in an index the browser keeps for minutes - and `key` is
        // internal to pinning, so neither goes out.
        $index = array_map(fn ($p) => \Illuminate\Support\Arr::except($p, ['active', 'key']), $nav->searchIndex());

        return response()
            ->json($index)
            ->header('Cache-Control', 'private, max-age=300');
    }

    /** @return array<int, array<string, mixed>> */
    private function students(string $term, bool $canCollect): array
    {
        $like = '%'.$this->escapeLike($term).'%';
        $starts = $this->escapeLike($term).'%';

        $query = Student::query()
            ->where(function ($q) use ($like, $term) {
                $q->where('full_name', 'like', $like)
                    ->orWhere('admission_no', 'like', $like)
                    ->orWhere('unique_id', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhereHas('guardian', function ($g) use ($like) {
                        $g->where('father_name', 'like', $like)
                            ->orWhere('father_mobile', 'like', $like)
                            ->orWhere('mother_name', 'like', $like)
                            ->orWhere('mother_mobile', 'like', $like)
                            ->orWhere('guardian_name', 'like', $like)
                            ->orWhere('guardian_mobile', 'like', $like);
                    });

                // "12" is almost always a roll number, not part of a name: match the
                // live enrolment's roll exactly (year-scoped, so only this session's).
                if (ctype_digit($term) && strlen($term) <= 5) {
                    $q->orWhereHas('records', fn ($r) => $r->live()->where('roll_no', (int) $term));
                }
            })
            // Best matches first: an exact admission number or a name that starts
            // with what was typed, then everything else; current students before
            // those who have left.
            ->orderByRaw('CASE WHEN admission_no = ? THEN 0 WHEN full_name LIKE ? THEN 1 ELSE 2 END', [$term, $starts])
            ->orderByDesc('is_active')
            ->orderBy('full_name')
            ->limit(self::LIMIT)
            ->with([
                'guardian:id,father_name,father_mobile,mother_name,mother_mobile,guardian_name,guardian_mobile',
                'records' => fn ($r) => $r->live()->with(['schoolClass:id,name', 'section:id,name']),
            ]);

        return $query->get()->map(function (Student $s) use ($term, $canCollect) {
            $record = $s->records->first();
            $classLine = $record
                ? trim(($record->schoolClass->name ?? '').' '.($record->section->name ?? ''))
                : '';

            $sub = collect([
                $s->admission_no ? '#'.$s->admission_no : null,
                $classLine !== '' ? $classLine : null,
                $record && $record->roll_no ? __('gs.roll').' '.$record->roll_no : null,
                $s->is_active ? null : __('gs.inactive'),
            ])->filter()->implode(' · ');

            $actions = [];
            if ($canCollect) {
                $actions[] = [
                    'label' => __('gs.collect_fee'),
                    'icon' => 'fa-solid fa-sack-dollar',
                    'url' => route('fees.collect.index', ['student_id' => $s->id]),
                ];
            }

            return [
                'id' => $s->id,
                'label' => $s->full_name,
                'sub' => $sub,
                // When the hit came through a parent rather than the student, say whose phone it was.
                'hint' => $this->guardianHint($s, $term),
                'url' => route('academic.students.show', $s),
                'actions' => $actions,
            ];
        })->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function staff(string $term): array
    {
        $like = '%'.$this->escapeLike($term).'%';

        return Staff::query()
            ->where(function ($q) use ($like) {
                $q->where('full_name', 'like', $like)
                    ->orWhere('staff_no', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhere('email', 'like', $like);
            })
            ->orderByDesc('is_active')
            ->orderBy('full_name')
            ->limit(self::LIMIT)
            ->with('designation:id,title')
            ->get()
            ->map(fn (Staff $s) => [
                'id' => $s->id,
                'label' => $s->displayName(),
                'sub' => collect([
                    $s->staff_no ? '#'.$s->staff_no : null,
                    $s->designation->title ?? null,
                    $s->is_active ? null : __('gs.inactive'),
                ])->filter()->implode(' · '),
                'hint' => $s->mobile && str_contains(mb_strtolower((string) $s->mobile), mb_strtolower($term)) ? $s->mobile : '',
                'url' => route('hr.staff.show', $s),
                'actions' => [],
            ])
            ->all();
    }

    /** "Father: Karim · 01711…" when the typed text matched a parent's name or number. */
    private function guardianHint(Student $s, string $term): string
    {
        $g = $s->guardian;
        if (! $g) {
            return '';
        }

        $needle = mb_strtolower($term);
        $pairs = [
            [__('gs.father'), $g->father_name, $g->father_mobile],
            [__('gs.mother'), $g->mother_name, $g->mother_mobile],
            [__('gs.guardian'), $g->guardian_name, $g->guardian_mobile],
        ];

        foreach ($pairs as [$role, $name, $mobile]) {
            $hit = str_contains(mb_strtolower((string) $name), $needle) || str_contains(mb_strtolower((string) $mobile), $needle);
            if ($hit) {
                return trim($role.': '.collect([$name, $mobile])->filter()->implode(' · '));
            }
        }

        return '';
    }

    /** `%` and `_` are wildcards in LIKE: someone typing "50%" means those characters. */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
