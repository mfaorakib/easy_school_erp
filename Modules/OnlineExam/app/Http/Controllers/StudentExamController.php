<?php

namespace Modules\OnlineExam\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Services\OnlineExamService;

class StudentExamController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:online_exam.take'),
        ];
    }

    public function index()
    {
        $student = $this->currentStudent();

        if (! $student) {
            return view('onlineexam::student.index', [
                'student'  => null,
                'exams'    => collect(),
                'attempts' => collect(),
            ]);
        }

        $rec = $student->liveRecord()->first();

        // No live enrolment => no class to match, so no exams. when($rec, ...)
        // dropped the filter instead and listed EVERY published exam in the
        // school to such a student (after promotion that is nearly all of
        // them) — ExamRoutineService, on the same condition, returns nothing.
        if (! $rec) {
            return view('onlineexam::student.index', [
                'student'  => $student,
                'exams'    => collect(),
                'attempts' => collect(),
            ]);
        }

        $exams = OnlineExam::published()
            ->where('class_id', $rec->class_id)
            ->where('section_id', $rec->section_id)
            ->with(['subject'])
            ->latest()
            ->get();

        $attempts = OnlineExamAttempt::where('student_id', $student->id)
            ->get()
            ->keyBy('online_exam_id');

        return view('onlineexam::student.index', compact('student', 'exams', 'attempts'));
    }

    public function take(OnlineExam $exam, OnlineExamService $service)
    {
        $student = $this->currentStudent();

        if (! $student) {
            return redirect()->route('onlineexam.student.index')->with('status', 'No student account.');
        }

        if (! $this->isEnrolledFor($student, $exam)) {
            return redirect()->route('onlineexam.student.index')
                ->with('status', 'This exam is not for your class.');
        }

        $attempt = $service->startAttempt($exam, $student);

        if ($attempt->isSubmitted()) {
            return redirect()->route('onlineexam.student.result', $attempt);
        }

        $exam->load('questions.options');

        return view('onlineexam::student.take', compact('exam', 'attempt'));
    }

    public function submit(Request $request, OnlineExam $exam, OnlineExamService $service)
    {
        $student = $this->currentStudent();

        if (! $student) {
            return redirect()->route('onlineexam.student.index')->with('status', 'No student account.');
        }

        if (! $this->isEnrolledFor($student, $exam)) {
            return redirect()->route('onlineexam.student.index')
                ->with('status', 'This exam is not for your class.');
        }

        $attempt = $service->startAttempt($exam, $student);

        if ($attempt->isSubmitted()) {
            return redirect()->route('onlineexam.student.result', $attempt);
        }

        $raw = $request->input('answers', []);

        $responses = [];
        foreach ($exam->questions as $q) {
            $responses[$q->id] = [
                'options' => (array) data_get($raw, $q->id.'.options', []),
                'bool'    => data_get($raw, $q->id.'.bool'),
                'text'    => data_get($raw, $q->id.'.text'),
            ];
        }

        $service->submitAttempt($attempt, $responses);

        return redirect()->route('onlineexam.student.result', $attempt)->with('status', 'Submitted.');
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
