<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AcademicCore\Models\Student;
use Modules\HumanResource\Models\Staff;

/**
 * Backs the shared type-ahead picker (resources/js/picker-select.js) used
 * wherever a form needs to find one student/staff member out of a large
 * school roster instead of rendering every record into a <select>. Read-only
 * and permission-agnostic on purpose — any authenticated user already
 * looking at a form that needs a student/staff picker may search for one;
 * the destination form's own controller still enforces who may submit it.
 */
class PickerSearchController extends Controller
{
    public function students(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $results = Student::query()
            ->where('is_active', true)
            ->where(function ($q) use ($term) {
                $q->where('full_name', 'like', "%{$term}%")
                    ->orWhere('admission_no', 'like', "%{$term}%");
            })
            ->with(['records' => fn ($q) => $q->live()->with(['schoolClass', 'section'])])
            ->orderBy('full_name')
            ->limit(20)
            ->get()
            ->map(function (Student $s) {
                $record = $s->records->first();
                $context = $record
                    ? trim(($record->schoolClass->name ?? '').' '.($record->section->name ?? ''))
                    : null;

                return [
                    'id'    => $s->id,
                    'label' => $s->full_name,
                    'sub'   => trim(($s->admission_no ? '#'.$s->admission_no : '').($context ? ' · '.$context : '')),
                ];
            });

        return response()->json($results);
    }

    public function staff(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $results = Staff::query()
            ->where('is_active', true)
            ->where(function ($q) use ($term) {
                $q->where('full_name', 'like', "%{$term}%")
                    ->orWhere('staff_no', 'like', "%{$term}%");
            })
            ->with('designation')
            ->orderBy('full_name')
            ->limit(20)
            ->get()
            ->map(fn (Staff $s) => [
                'id'    => $s->id,
                'label' => $s->displayName(),
                'sub'   => trim(($s->staff_no ? '#'.$s->staff_no : '').(optional($s->designation)->name ? ' · '.$s->designation->name : '')),
            ]);

        return response()->json($results);
    }
}
