<?php

namespace Modules\OnlineExam\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Services\OnlineExamService;

/**
 * The student's side: the list of exams, starting one, taking it against the
 * clock, and reading the result.
 *
 * Starting is its own step (POST start) so that merely opening the page never
 * creates an attempt, and the server - not the browser - owns the clock: the
 * deadline is derived from started_at, the duration and the exam's end time,
 * and a late submit is not accepted (QA O-1 / O-2).
 */
class StudentExamController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:online_exam.take'),
        ];
    }

    public function index(Request $request, OnlineExamService $service)
    {
        $student = $this->currentStudent();
        $rec = $student?->liveRecord()->first();

        // No live enrolment => no class to match, so no exams. when($rec, ...)
        // dropped the filter instead and listed EVERY published exam in the
        // school to such a student (after promotion that is nearly all of
        // them) — ExamRoutineService, on the same condition, returns nothing.
        if (! $student || ! $rec) {
            return view('onlineexam::student.index', [
                'student' => $student,
                'exams' => null,
                'attempts' => collect(),
            ]);
        }

        $exams = OnlineExam::takeable()
            ->where('class_id', $rec->class_id)
            ->where('section_id', $rec->section_id)
            ->with('subject')
            ->withCount('questions')
            ->withSum('questions as total_marks_sum', 'question_banks.marks')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'subject.name']))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $attempts = OnlineExamAttempt::withTrashed()
            ->where('student_id', $student->id)
            ->whereIn('online_exam_id', $exams->pluck('id'))
            ->get()
            ->keyBy('online_exam_id');

        // An attempt whose time ran out while the student was away is handed in now,
        // so the list never offers "Resume" on a paper that can no longer be sat.
        foreach ($exams as $exam) {
            $attempt = $attempts->get($exam->id);
            if ($attempt && ! $attempt->trashed() && ! $attempt->isSubmitted() && $service->isExpired($exam, $attempt)) {
                $attempts[$exam->id] = $service->closeExpired($exam, $attempt);
            }
        }

        return view('onlineexam::student.index', compact('student', 'exams', 'attempts'));
    }

    /** The paper itself (resume) - or, before the student has started, the "ready?" page. */
    public function take(OnlineExam $exam, OnlineExamService $service)
    {
        $student = $this->currentStudent();

        if ($redirect = $this->refuseUnlessEnrolled($student, $exam)) {
            return $redirect;
        }

        $attempt = $service->findAttempt($exam, $student);

        if ($blocker = $service->startBlocker($exam, $attempt)) {
            return redirect()->route('onlineexam.student.index')->with('error', $blocker);
        }

        if (! $attempt) {
            $exam->loadCount('questions');
            $exam->load('subject');

            return view('onlineexam::student.start', compact('exam'));
        }

        if ($attempt->isSubmitted()) {
            return redirect()->route('onlineexam.student.result', $attempt);
        }

        if ($service->isExpired($exam, $attempt)) {
            $service->closeExpired($exam, $attempt);

            return redirect()->route('onlineexam.student.result', $attempt)->with('error', __('a6.time_is_up'));
        }

        $exam->load('questions.options');

        return view('onlineexam::student.take', [
            'exam' => $exam,
            'attempt' => $attempt,
            'deadline' => $exam->deadlineFor($attempt),
        ]);
    }

    /** Start (or carry on with) the exam: this is the moment the clock starts. */
    public function start(OnlineExam $exam, OnlineExamService $service)
    {
        $student = $this->currentStudent();

        if ($redirect = $this->refuseUnlessEnrolled($student, $exam)) {
            return $redirect;
        }

        $existing = $service->findAttempt($exam, $student);

        if ($blocker = $service->startBlocker($exam, $existing)) {
            return redirect()->route('onlineexam.student.index')->with('error', $blocker);
        }

        $service->startAttempt($exam, $student);

        return redirect()->route('onlineexam.student.take', $exam);
    }

    public function submit(Request $request, OnlineExam $exam, OnlineExamService $service)
    {
        $student = $this->currentStudent();

        if ($redirect = $this->refuseUnlessEnrolled($student, $exam)) {
            return $redirect;
        }

        $attempt = $service->findAttempt($exam, $student);

        if (! $attempt) {
            return redirect()->route('onlineexam.student.take', $exam)->with('error', __('a6.start_first'));
        }

        if ($blocker = $service->startBlocker($exam, $attempt)) {
            return redirect()->route('onlineexam.student.index')->with('error', $blocker);
        }

        if ($attempt->isSubmitted()) {
            return redirect()->route('onlineexam.student.result', $attempt);
        }

        // Past the deadline (plus a short grace for the page's own auto-submit to arrive)
        // the answers are not accepted: the attempt is handed in blank.
        $late = $service->isExpired($exam, $attempt, OnlineExamService::GRACE_SECONDS);

        $raw = $late ? [] : $request->input('answers', []);

        $responses = [];
        foreach ($exam->questions as $q) {
            $responses[$q->id] = [
                'options' => (array) data_get($raw, $q->id.'.options', []),
                'bool' => data_get($raw, $q->id.'.bool'),
                'text' => data_get($raw, $q->id.'.text'),
            ];
        }

        $attempt->setRelation('exam', $exam);
        $service->submitAttempt($attempt, $responses);

        $redirect = redirect()->route('onlineexam.student.result', $attempt);

        return $late
            ? $redirect->with('error', __('a6.submitted_too_late'))
            : $redirect->with('status', __('a6.exam_submitted'));
    }

    public function result(OnlineExamAttempt $attempt)
    {
        // Ownership check: without it any student could walk attempt IDs and
        // read a classmate's marks and answer sheet (the GuardianPortal does
        // the same check for other people's children).
        $studentId = $this->currentStudent()?->id;
        abort_unless($studentId !== null && (int) $attempt->student_id === (int) $studentId, 403);

        $attempt->load(['exam', 'answers.question.options']);

        return view('onlineexam::student.result', compact('attempt'));
    }

    private function currentStudent(): ?Student
    {
        return Student::where('user_id', auth()->id())->first();
    }

    /** Redirect away unless this signed-in user is a student enrolled in the exam's class and section. */
    private function refuseUnlessEnrolled(?Student $student, OnlineExam $exam)
    {
        if (! $student) {
            return redirect()->route('onlineexam.student.index')->with('status', __('a6.no_student_account'));
        }

        if (! $this->isEnrolledFor($student, $exam)) {
            return redirect()->route('onlineexam.student.index')->with('status', __('a6.exam_not_your_class'));
        }

        return null;
    }

    /**
     * Is this exam actually this student's to sit?
     *
     * take()/submit() are reachable by URL without ever going through the
     * list, so the filter there is not a guard on its own: a student could
     * open any exam id and be handed the question paper, and the attempt they
     * submitted then showed up in that class's results.
     */
    private function isEnrolledFor(Student $student, OnlineExam $exam): bool
    {
        $rec = $student->liveRecord()->first();

        return $rec
            && (int) $rec->class_id === (int) $exam->class_id
            && (int) $rec->section_id === (int) $exam->section_id;
    }
}
