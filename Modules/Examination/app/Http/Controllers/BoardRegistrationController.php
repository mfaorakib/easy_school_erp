<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.results.view', only: ['index', 'export', 'transcript']),
            // Whoever may register candidates may also correct, remove and bring one back...
            new Middleware('permission:examination.marks.enter', only: ['registerClass', 'edit', 'update', 'destroy', 'restore']),
            // ...but deleting a candidate for good, and acting on many at once, is an admin matter.
            new Middleware('permission:examination.delete', only: ['forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return BoardRegistration::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->student?->full_name ?: '#'.$model->getKey();
    }

    public function __construct(private readonly BoardService $board) {}

    public function index(Request $request)
    {
        $examType = $this->examType($request);
        $examYear = $request->integer('exam_year') ?: (int) date('Y');
        $classId = $request->integer('class_id') ?: null;
        $trashed = $request->boolean('trashed');

        $all = $this->board->candidates($examType, $examYear, $classId, $trashed, $request->query('q'));

        // The list is assembled in memory (class/section/roll come from the enrolment, not the
        // registration), so it is paged here rather than by the database.
        $perPage = TableQuery::perPage($request);
        $page = max(1, $request->integer('page', 1));
        $candidates = (new LengthAwarePaginator(
            $all->forPage($page, $perPage)->values(),
            $all->count(),
            $perPage,
            $page,
            ['path' => $request->url()],
        ))->withQueryString();

        return view('examination::board.index', [
            'candidates' => $candidates,
            'sittings' => $this->board->sittings(),
            'school' => $this->board->schoolBoardInfo(),
            'examTypes' => BoardRegistration::EXAM_TYPES,
            'statuses' => BoardRegistration::STATUSES,
            'boards' => BoardSettingController::BOARDS,
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'examType' => $examType,
            'examYear' => $examYear,
            'classId' => $classId,
        ]);
    }

    /** Register a whole class/section for a sitting. */
    public function registerClass(Request $request)
    {
        $data = $request->validate([
            'exam_type' => ['required', Rule::in(BoardRegistration::EXAM_TYPES)],
            // A board sitting is never decades away; bound it so a typo'd year
            // cannot create an unreachable batch.
            'exam_year' => ['required', 'integer', 'min:2000', 'max:'.((int) date('Y') + 2)],
            // A class is required: leaving it open registered every student in the
            // school, juniors included, as candidates for a board sitting.
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')->whereNull('deleted_at')],
            'group_name' => ['nullable', 'string', 'max:40'],
            'session' => ['nullable', 'string', 'max:20'],
        ]);

        // A class can only sit the board examination its level leads to: Class 6 cannot be put
        // in for HSC. (A class named without a number is left to the school's judgement.)
        $class = SchoolClass::find($data['class_id']);
        $fit = $this->board->sittingFitsClass($data['exam_type'], (string) $class?->name);
        if (! $fit['ok']) {
            throw ValidationException::withMessages([
                'class_id' => __('a5.board_class_mismatch', [
                    'class' => $class->name,
                    'type' => $data['exam_type'],
                    'levels' => implode(' / ', $fit['expected']),
                ]),
            ]);
        }

        $count = $this->board->registerClass(
            $data['exam_type'],
            (int) $data['exam_year'],
            (int) $data['class_id'],
            isset($data['section_id']) ? (int) $data['section_id'] : null,
            ['group_name' => $data['group_name'] ?? null, 'session' => $data['session'] ?? null],
        );

        return back()->with('status', "Registered {$count} new candidate(s).");
    }

    public function edit(BoardRegistration $registration)
    {
        $registration->load('student');

        return view('examination::board.form', [
            'registration' => $registration,
            'statuses' => BoardRegistration::STATUSES,
            'boards' => BoardSettingController::BOARDS,
        ]);
    }

    /** Fill in the registration/roll numbers the board issues back. */
    public function update(Request $request, BoardRegistration $registration)
    {
        // Unique within this sitting only - another year may reuse the number.
        $inSitting = fn ($q) => $q->where('exam_type', $registration->exam_type)
            ->where('exam_year', $registration->exam_year)
            ->whereNull('deleted_at');

        $data = $request->validate([
            'registration_no' => [
                'nullable', 'string', 'max:40',
                Rule::unique('board_registrations', 'registration_no')->where($inSitting)->ignore($registration->id),
            ],
            'board_roll' => [
                'nullable', 'string', 'max:40',
                Rule::unique('board_registrations', 'board_roll')->where($inSitting)->ignore($registration->id),
            ],
            'group_name' => ['nullable', 'string', 'max:40'],
            'session' => ['nullable', 'string', 'max:20'],
            'board' => ['nullable', 'string', Rule::in(BoardSettingController::BOARDS)],
            'centre_name' => ['nullable', 'string', 'max:150'],
            'centre_code' => ['nullable', 'string', 'max:20'],
            'status' => ['required', Rule::in(BoardRegistration::STATUSES)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'registration_no.unique' => __('a5.board_number_taken'),
            'board_roll.unique' => __('a5.board_number_taken'),
        ]);

        // The database's roll index also covers removed candidates. If a removed one
        // still holds this roll, free it - the uniqueness rule above already ignores
        // removed rows, so without this the save would fail with a 500.
        if (! empty($data['board_roll'])) {
            BoardRegistration::onlyTrashed()
                ->where('exam_type', $registration->exam_type)
                ->where('exam_year', $registration->exam_year)
                ->where('board_roll', $data['board_roll'])
                ->update(['board_roll' => null]);
        }

        $registration->update($data);

        return redirect()->route('exam.board.index', [
            'exam_type' => $registration->exam_type, 'exam_year' => $registration->exam_year,
        ])->with('status', 'Registration updated.');
    }

    public function destroy(BoardRegistration $registration)
    {
        $this->remove($registration);

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($registration)]));
    }

    protected function bulkDelete(Model $model): void
    {
        $this->remove($model);
    }

    /**
     * Hand back the numbers the board issued so they can be reused; the removed
     * row stays only as a record that the candidate was once registered.
     */
    private function remove(Model $registration): void
    {
        $registration->update(['board_roll' => null, 'registration_no' => null]);
        $registration->delete();
    }

    /** The board data sheet, in the fixed column order a board submission needs. */
    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $examType = $this->examType($request);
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
            $this->examType($request, null),
            $request->integer('exam_year') ?: null,
        );

        $view = view('examination::board.transcript', $data);

        if ($request->get('format') === 'pdf') {
            return BanglaPdf::stream($view->render(), 'transcript-'.$student->id.'.pdf');
        }

        return $view;
    }

    /** The sitting asked for, limited to the known exam types so a stray value cannot reach a query. */
    private function examType(Request $request, ?string $default = 'SSC'): ?string
    {
        $type = $request->query('exam_type');

        return is_string($type) && in_array($type, BoardRegistration::EXAM_TYPES, true) ? $type : $default;
    }
}
