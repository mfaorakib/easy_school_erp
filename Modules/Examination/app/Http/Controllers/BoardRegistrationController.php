<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use App\Support\TableExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\Examination\Models\BoardRegistration;
use Modules\Examination\Services\BoardService;
use Modules\Settings\Http\Controllers\BoardSettingController;

/**
 * Board examination candidates: registering them, editing the numbers the board
 * issues back, exporting the data sheet, and printing a GPA-5 transcript.
 */
class BoardRegistrationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.results.view', only: ['index', 'export', 'transcript']),
            new Middleware('permission:examination.marks.enter', only: ['registerClass', 'update', 'destroy']),
        ];
    }

    public function __construct(private readonly BoardService $board) {}

    public function index(Request $request)
    {
        $examType = $request->get('exam_type') ?: 'SSC';
        $examYear = $request->integer('exam_year') ?: (int) date('Y');
        $classId  = $request->integer('class_id') ?: null;

        return view('examination::board.index', [
            'candidates' => $this->board->candidates($examType, $examYear, $classId),
            'sittings'   => $this->board->sittings(),
            'school'     => $this->board->schoolBoardInfo(),
            'examTypes'  => BoardRegistration::EXAM_TYPES,
            'statuses'   => BoardRegistration::STATUSES,
            'boards'     => BoardSettingController::BOARDS,
            'classes'    => SchoolClass::active()->orderBy('name')->get(),
            'sections'   => Section::active()->orderBy('name')->get(),
            'examType'   => $examType,
            'examYear'   => $examYear,
            'classId'    => $classId,
        ]);
    }

    /** Register a whole class/section for a sitting. */
    public function registerClass(Request $request)
    {
        $data = $request->validate([
            'exam_type'   => ['required', Rule::in(BoardRegistration::EXAM_TYPES)],
            // A board sitting is never decades away; bound it so a typo'd year
            // cannot create an unreachable batch.
            'exam_year'   => ['required', 'integer', 'min:2000', 'max:'.((int) date('Y') + 2)],
            'class_id'    => ['nullable', 'integer', 'exists:classes,id'],
            'section_id'  => ['nullable', 'integer', 'exists:sections,id'],
            'group_name'  => ['nullable', 'string', 'max:40'],
            'session'     => ['nullable', 'string', 'max:20'],
        ]);

        $count = $this->board->registerClass(
            $data['exam_type'],
            (int) $data['exam_year'],
            $data['class_id'] ?? null,
            $data['section_id'] ?? null,
            ['group_name' => $data['group_name'] ?? null, 'session' => $data['session'] ?? null],
        );

        return back()->with('status', "Registered {$count} new candidate(s).");
    }

    /** Fill in the registration/roll numbers the board issues back. */
    public function update(Request $request, BoardRegistration $registration)
    {
        $data = $request->validate([
            'registration_no' => ['nullable', 'string', 'max:40'],
            // Unique within this sitting only — another year may reuse the roll.
            'board_roll'      => [
                'nullable', 'string', 'max:40',
                Rule::unique('board_registrations', 'board_roll')
                    ->where(fn ($q) => $q->where('exam_type', $registration->exam_type)
                        ->where('exam_year', $registration->exam_year)
                        ->whereNull('deleted_at'))
                    ->ignore($registration->id),
            ],
            'group_name'      => ['nullable', 'string', 'max:40'],
            'session'         => ['nullable', 'string', 'max:20'],
            'board'           => ['nullable', 'string', 'max:40'],
            'centre_name'     => ['nullable', 'string', 'max:150'],
            'centre_code'     => ['nullable', 'string', 'max:20'],
            'status'          => ['required', Rule::in(BoardRegistration::STATUSES)],
            'note'            => ['nullable', 'string', 'max:500'],
        ]);

        $registration->update($data);

        return back()->with('status', 'Registration updated.');
    }

    public function destroy(BoardRegistration $registration)
    {
        $registration->delete();

        return back()->with('status', 'Registration removed.');
    }

    /** The board data sheet, in the fixed column order a board submission needs. */
    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $examType = $request->get('exam_type') ?: 'SSC';
        $examYear = $request->integer('exam_year') ?: (int) date('Y');

        $sheet = $this->board->exportSheet($examType, $examYear, $request->integer('class_id') ?: null);

        return $exporter->{$format}("Board {$examType} {$examYear}", $sheet['headers'], $sheet['rows']);
    }

    /**
     * A GPA-5 transcript. HTML by default (the browser shapes Bengali best and
     * its "Save as PDF" is free); ?format=pdf produces a real file to email.
     */
    public function transcript(Request $request, Student $student)
    {
        $data = $this->board->transcript(
            $student->id,
            $request->get('exam_type') ?: null,
            $request->integer('exam_year') ?: null,
        );

        $view = view('examination::board.transcript', $data);

        if ($request->get('format') === 'pdf') {
            return BanglaPdf::stream($view->render(), 'transcript-'.$student->id.'.pdf');
        }

        return $view;
    }
}
