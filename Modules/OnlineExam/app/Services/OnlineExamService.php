<?php

namespace Modules\OnlineExam\Services;

use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\OnlineExamAnswer;
use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Models\QuestionBank;

/**
 * Online-exam grading engine.
 *
 * Auto-grading rules (applied on submit when the exam has auto_mark on):
 *   - mcq:       full marks only when the chosen option set EXACTLY equals the
 *                correct option set (all correct chosen, no incorrect chosen).
 *   - truefalse: full marks when the chosen boolean equals the question's answer.
 *   - fill:      never auto-graded — left null (awaits manual marking) regardless
 *                of the auto_mark flag.
 *
 * An attempt is 'marked' only once every answer has a non-null obtain_marks;
 * otherwise it stays 'submitted' until a teacher marks the remaining answers.
 *
 * (Note: the reference system awarded MCQ marks on ANY overlap with the correct
 * options — a laxer rule. This rebuild tightens it to an exact-set match.)
 */
class OnlineExamService
{
    /** Attach question-bank items to an exam, numbering them in the given order. */
    public function assignQuestions(OnlineExam $exam, array $questionBankIds): void
    {
        $sync = [];
        $position = 1;
        foreach ($questionBankIds as $id) {
            $sync[(int) $id] = ['position' => $position++];
        }

        $exam->questions()->sync($sync);
    }

    /**
     * Update the exam's questions from ONE page of the (paginated) assign screen:
     * the questions shown on that page become exactly the ticked ones, every
     * question on other pages is left as it was.
     *
     * @param  list<int>  $pageIds  every question id shown on the page
     * @param  list<int>  $checked  the ids ticked
     */
    public function assignQuestionsOnPage(OnlineExam $exam, array $pageIds, array $checked): void
    {
        $current = $exam->questions()->pluck('question_banks.id')->map(fn ($id) => (int) $id)->all();
        $kept = array_values(array_filter($current, fn ($id) => ! in_array($id, $pageIds, true) || in_array($id, $checked, true)));
        $added = array_values(array_diff($checked, $kept));

        $this->assignQuestions($exam, array_merge($kept, $added));
    }

    /** Seconds after the deadline during which a submit is still accepted (network + page latency). */
    public const GRACE_SECONDS = 60;

    /** The student's attempt for an exam, including one a teacher moved to the trash. Null = never started. */
    public function findAttempt(OnlineExam $exam, Student $student): ?OnlineExamAttempt
    {
        return OnlineExamAttempt::withTrashed()
            ->where('online_exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->first();
    }

    /**
     * Why this student cannot START the exam right now, or null when they can.
     * (QA O-1 / O-3: the exam date, start/end time, publication and having
     * questions are all enforced here, on the server, not just hidden in a list.)
     */
    public function startBlocker(OnlineExam $exam, ?OnlineExamAttempt $existing = null): ?string
    {
        if ($existing) {
            return $existing->trashed() ? __('a6.attempt_removed') : null;
        }

        if (! $exam->is_published || ! $exam->questions()->exists()) {
            return __('a6.exam_not_available');
        }

        return match ($exam->windowState()) {
            'upcoming' => __('a6.exam_not_started', ['when' => $exam->opensAt()->format('d M Y, h:i A')]),
            'closed' => __('a6.exam_closed'),
            default => null,
        };
    }

    /**
     * Start the clock. Creates the attempt only here — merely opening the exam
     * page no longer leaves a "Pending" attempt behind (QA O-2).
     */
    public function startAttempt(OnlineExam $exam, Student $student): OnlineExamAttempt
    {
        return OnlineExamAttempt::firstOrCreate(
            ['online_exam_id' => $exam->id, 'student_id' => $student->id],
            ['status' => OnlineExamAttempt::STATUS_PENDING, 'started_at' => now()],
        );
    }

    /** Has the attempt's time run out (allowing the submit grace)? */
    public function isExpired(OnlineExam $exam, OnlineExamAttempt $attempt, int $graceSeconds = 0): bool
    {
        $deadline = $exam->deadlineFor($attempt);

        return $deadline !== null && now()->gt($deadline->copy()->addSeconds($graceSeconds));
    }

    /**
     * Hand in an attempt whose time has run out, with whatever answers the
     * student never got to send (blank). Idempotent.
     */
    public function closeExpired(OnlineExam $exam, OnlineExamAttempt $attempt): OnlineExamAttempt
    {
        if ($attempt->isSubmitted()) {
            return $attempt;
        }

        $attempt->setRelation('exam', $exam);

        return $this->submitAttempt($attempt, []);
    }

    /**
     * Store a student's responses and auto-grade the objective ones.
     *
     * @param  array<int, array{options?: array, bool?: mixed, text?: ?string}>  $responses
     *                                                                                       keyed by question_bank_id
     */
    public function submitAttempt(OnlineExamAttempt $attempt, array $responses): OnlineExamAttempt
    {
        // Handing in twice (double-click, back button) must not write the answers a second time.
        if ($attempt->isSubmitted()) {
            return $attempt;
        }

        $exam = $attempt->exam;
        $autoMark = (bool) $exam->auto_mark;
        $questions = $exam->questions()->with('options')->get()->keyBy('id');

        DB::transaction(function () use ($attempt, $responses, $questions, $autoMark) {
            foreach ($questions as $qid => $question) {
                $response = $responses[$qid] ?? [];

                $answer = new OnlineExamAnswer([
                    'attempt_id' => $attempt->id,
                    'question_bank_id' => $qid,
                    'selected_options' => $question->isMcq() ? array_map('intval', (array) ($response['options'] ?? [])) : null,
                    'bool_answer' => $question->isTrueFalse() ? $this->toBool($response['bool'] ?? null) : null,
                    'text_answer' => $question->isFill() ? ($response['text'] ?? null) : null,
                ]);

                if ($autoMark && $question->isAutoGradable()) {
                    $this->applyAutoGrade($answer, $question);
                }
                // Objective question with auto_mark off, or a fill question: leave null → awaits marking.

                $attempt->answers()->save($answer);
            }

            $attempt->update([
                'status' => OnlineExamAttempt::STATUS_SUBMITTED,
                'submitted_at' => now(),
            ]);

            $this->recomputeTotal($attempt->fresh('answers'));
        });

        return $attempt->fresh();
    }

    /** Manually score a single (typically fill-in) answer, then re-total the attempt. */
    public function markAnswer(OnlineExamAnswer $answer, float $marks, ?int $markedBy = null): OnlineExamAnswer
    {
        $max = (float) $answer->question->marks;
        $marks = max(0.0, min($marks, $max));

        $answer->update([
            'obtain_marks' => $marks,
            'is_correct' => $marks >= $max && $max > 0,
            'marked_by' => $markedBy,
        ]);

        $this->recomputeTotal($answer->attempt->fresh('answers'));

        return $answer->fresh();
    }

    /** Grade an objective answer in place (does not persist). */
    protected function applyAutoGrade(OnlineExamAnswer $answer, QuestionBank $question): void
    {
        $correct = false;

        if ($question->isMcq()) {
            $chosen = array_map('intval', (array) $answer->selected_options);
            sort($chosen);
            $expected = $question->correctOptionIds();
            sort($expected);
            $correct = $chosen === $expected && $expected !== [];
        } elseif ($question->isTrueFalse()) {
            $correct = $answer->bool_answer !== null
                && (bool) $answer->bool_answer === (bool) $question->correct_bool;
        }

        $answer->is_correct = $correct;
        $answer->obtain_marks = $correct ? (float) $question->marks : 0.0;
    }

    /**
     * Sum the graded answers into the attempt total. If every answer is graded the
     * attempt becomes 'marked'; otherwise it stays 'submitted'.
     */
    public function recomputeTotal(OnlineExamAttempt $attempt): void
    {
        $graded = $attempt->answers->whereNotNull('obtain_marks');
        $total = (float) $graded->sum('obtain_marks');
        $allGraded = $attempt->answers->whereNull('obtain_marks')->isEmpty();

        $attempt->update([
            'total_marks' => $total,
            'status' => $allGraded ? OnlineExamAttempt::STATUS_MARKED : OnlineExamAttempt::STATUS_SUBMITTED,
        ]);
    }

    private function toBool(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        return in_array($value, [true, 1, '1', 'T', 't', 'true', 'on'], true);
    }
}
