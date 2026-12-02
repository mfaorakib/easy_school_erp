<?php

namespace Modules\OnlineExam\Tests\Feature;

use Illuminate\Support\Carbon;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Tests\OnlineExamTestCase;

/**
 * The student's side, against the clock: QA O-1 (date / start / end / duration enforced on
 * the server, a countdown on the page), O-2 (opening the page does not create an attempt;
 * the list says Resume, not "Awaiting marking") and O-4 (radio for single answers).
 */
class ExamSittingTest extends OnlineExamTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A published, untimed-window exam with a 30 minute duration (no date, so it is always open). */
    private function timedExam(int $minutes = 30): OnlineExam
    {
        return $this->liveExam(['exam_date' => null, 'duration_minutes' => $minutes]);
    }

    private function attemptOf(OnlineExam $exam): ?OnlineExamAttempt
    {
        return OnlineExamAttempt::withTrashed()->where('online_exam_id', $exam->id)->first();
    }

    // ------------------------------------------------------------------ O-2

    public function test_opening_the_exam_page_creates_no_attempt_until_the_student_starts(): void
    {
        $exam = $this->timedExam();
        $this->actingAsStudent();

        $this->get(route('onlineexam.student.take', $exam))
            ->assertOk()
            ->assertSee('Start exam')
            ->assertDontSee('id="oe-timer"', false);
        $this->assertNull($this->attemptOf($exam));

        $this->post(route('onlineexam.student.start', $exam))->assertRedirect(route('onlineexam.student.take', $exam));
        $attempt = $this->attemptOf($exam);
        $this->assertSame('pending', $attempt->status);
        $this->assertNotNull($attempt->started_at);

        // Starting twice does not make a second attempt.
        $this->post(route('onlineexam.student.start', $exam));
        $this->assertSame(1, OnlineExamAttempt::count());
    }

    public function test_the_list_offers_start_then_resume_and_never_awaiting_marking_for_a_started_exam(): void
    {
        $exam = $this->timedExam();
        $this->actingAsStudent();

        $this->get(route('onlineexam.student.index'))->assertOk()->assertSee('Take Exam')->assertDontSee('Resume');

        $this->post(route('onlineexam.student.start', $exam));

        $this->get(route('onlineexam.student.index'))->assertOk()
            ->assertSee('Resume')->assertSee('In progress')->assertDontSee('Awaiting Marking');
    }

    // ------------------------------------------------------------------ O-1 timer + server-side duration

    public function test_the_paper_shows_a_countdown_from_the_servers_clock_and_a_submit_form(): void
    {
        $exam = $this->timedExam(30);
        $this->actingAsStudent();
        $this->post(route('onlineexam.student.start', $exam));

        $html = $this->get(route('onlineexam.student.take', $exam))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="oe-timer"[^>]*data-seconds="(1[78]\d\d)"/', $html);
        $this->assertStringContainsString('form.submit()', $html);
        $this->assertStringContainsString(route('onlineexam.student.submit', $exam), $html);
    }

    public function test_a_paper_with_no_duration_and_no_end_has_no_countdown(): void
    {
        $exam = $this->liveExam(['exam_date' => null]);
        $this->actingAsStudent();
        $this->post(route('onlineexam.student.start', $exam));

        $this->get(route('onlineexam.student.take', $exam))->assertOk()->assertDontSee('id="oe-timer"', false);
    }

    public function test_answers_that_arrive_after_the_time_is_up_are_not_accepted(): void
    {
        $exam = $this->timedExam(30);
        $qid = $exam->questions()->first()->id;
        $student = $this->actingAsStudent();

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->post(route('onlineexam.student.start', $exam));

        // 31 minutes later is past the 30 minutes plus the 60 second grace: the answer is dropped.
        Carbon::setTestNow('2026-12-02 10:32:00');
        $this->post(route('onlineexam.student.submit', $exam), ['answers' => [$qid => ['bool' => '1']]])
            ->assertRedirect()->assertSessionHas('error');

        $attempt = $this->attemptOf($exam)->load('answers');
        $this->assertTrue($attempt->isSubmitted());
        $this->assertNull($attempt->answers->first()->bool_answer);
        $this->assertEquals(0, $attempt->total_marks);
    }

    public function test_answers_inside_the_time_or_the_grace_are_marked(): void
    {
        $exam = $this->timedExam(30);
        $qid = $exam->questions()->first()->id;
        $this->actingAsStudent();

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->post(route('onlineexam.student.start', $exam));

        // The page's own auto-submit fires at 30:00 and lands a few seconds later.
        Carbon::setTestNow('2026-12-02 10:30:20');
        $this->post(route('onlineexam.student.submit', $exam), ['answers' => [$qid => ['bool' => '1']]])
            ->assertSessionHas('status');

        $attempt = $this->attemptOf($exam);
        $this->assertSame('marked', $attempt->status);
        $this->assertEquals(2, $attempt->total_marks);

        // Submitting a second time changes nothing.
        $this->post(route('onlineexam.student.submit', $exam), ['answers' => [$qid => ['bool' => '0']]]);
        $this->assertEquals(2, $attempt->fresh()->total_marks);
        $this->assertSame(1, $attempt->answers()->count());
    }

    public function test_coming_back_after_the_deadline_hands_the_attempt_in_blank(): void
    {
        $exam = $this->timedExam(30);
        $this->actingAsStudent();

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->post(route('onlineexam.student.start', $exam));

        Carbon::setTestNow('2026-12-02 11:00:00');
        $attempt = $this->attemptOf($exam);
        $this->get(route('onlineexam.student.take', $exam))->assertRedirect(route('onlineexam.student.result', $attempt));

        $this->assertTrue($attempt->fresh()->isSubmitted());

        // And the list no longer offers Resume.
        $this->get(route('onlineexam.student.index'))->assertOk()->assertDontSee('Resume');
    }

    // ------------------------------------------------------------------ O-1 date window

    public function test_the_exam_cannot_be_started_before_its_start_time_or_after_its_end_time(): void
    {
        $exam = $this->liveExam(['exam_date' => '2026-12-02', 'start_time' => '10:00', 'end_time' => '12:00']);
        $this->actingAsStudent();

        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->post(route('onlineexam.student.start', $exam))->assertRedirect(route('onlineexam.student.index'))->assertSessionHas('error');
        $this->get(route('onlineexam.student.take', $exam))->assertRedirect(route('onlineexam.student.index'));
        $this->assertNull($this->attemptOf($exam));

        Carbon::setTestNow('2026-12-02 12:30:00');
        $this->post(route('onlineexam.student.start', $exam))->assertSessionHas('error');
        $this->assertNull($this->attemptOf($exam));

        Carbon::setTestNow('2026-12-03 10:30:00');
        $this->post(route('onlineexam.student.start', $exam))->assertSessionHas('error');
        $this->assertNull($this->attemptOf($exam));

        Carbon::setTestNow('2026-12-02 10:30:00');
        $this->post(route('onlineexam.student.start', $exam))->assertSessionHasNoErrors();
        $this->assertNotNull($this->attemptOf($exam));
    }

    public function test_an_attempt_cannot_run_past_the_exams_end_time_even_with_minutes_left(): void
    {
        $exam = $this->liveExam(['exam_date' => '2026-12-02', 'start_time' => '10:00', 'end_time' => '11:00', 'duration_minutes' => 120]);
        $this->actingAsStudent();

        Carbon::setTestNow('2026-12-02 10:45:00');
        $this->post(route('onlineexam.student.start', $exam));

        $deadline = $exam->deadlineFor($this->attemptOf($exam));
        $this->assertSame('2026-12-02 11:00:00', $deadline->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-02 11:30:00');
        $this->get(route('onlineexam.student.take', $exam))->assertRedirect();
        $this->assertTrue($this->attemptOf($exam)->isSubmitted());
    }

    // ------------------------------------------------------------------ O-3 / enrolment

    public function test_an_exam_without_questions_is_neither_listed_nor_takeable(): void
    {
        $empty = $this->exam('Hollow paper', ['is_published' => true]);
        $this->actingAsStudent();

        $this->get(route('onlineexam.student.index'))->assertOk()->assertDontSee('Hollow paper');
        $this->get(route('onlineexam.student.take', $empty))->assertRedirect(route('onlineexam.student.index'))->assertSessionHas('error');
        $this->post(route('onlineexam.student.start', $empty))->assertSessionHas('error');
        $this->assertNull($this->attemptOf($empty));
    }

    public function test_an_unpublished_exam_cannot_be_sat(): void
    {
        $draft = $this->liveExam(['is_published' => false, 'title' => 'Draft one']);
        $this->actingAsStudent();

        $this->post(route('onlineexam.student.start', $draft))->assertSessionHas('error');
        $this->assertNull($this->attemptOf($draft));
    }

    // ------------------------------------------------------------------ O-4

    public function test_a_single_answer_mcq_uses_radios_and_a_multi_answer_one_uses_checkboxes(): void
    {
        $exam = $this->exam('Mixed', ['is_published' => true, 'exam_date' => null]);
        $single = $this->mcq(['One', 'Two', 'Three'], [1], 'Single question');
        $multi = $this->mcq(['Red', 'Green', 'Blue'], [0, 2], 'Multi question');
        $exam->questions()->attach([$single->id => ['position' => 1], $multi->id => ['position' => 2]]);
        $this->actingAsStudent();
        $this->post(route('onlineexam.student.start', $exam));

        $html = $this->get(route('onlineexam.student.take', $exam))->assertOk()->getContent();

        $this->assertStringContainsString('Choose one answer.', $html);
        $this->assertStringContainsString('Choose all the answers that apply.', $html);
        $this->assertMatchesRegularExpression('/<input type="radio" name="answers\['.$single->id.'\]\[options\]\[\]" value="'.$single->options[0]->id.'"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*type="checkbox"[^>]*name="answers\['.$multi->id.'\]\[options\]\[\]"/', $html);
        $this->assertDoesNotMatchRegularExpression('/type="checkbox"[^>]*name="answers\['.$single->id.'\]/', $html);
    }

    public function test_a_multi_answer_mcq_is_marked_on_the_exact_set_through_the_page(): void
    {
        $exam = $this->exam('Mixed', ['is_published' => true, 'exam_date' => null]);
        $multi = $this->mcq(['Red', 'Green', 'Blue'], [0, 2], 'Multi question');
        $exam->questions()->attach($multi->id, ['position' => 1]);
        $this->actingAsStudent();
        $this->post(route('onlineexam.student.start', $exam));

        $this->post(route('onlineexam.student.submit', $exam), ['answers' => [$multi->id => ['options' => [$multi->options[0]->id, $multi->options[2]->id]]]]);

        $this->assertEquals(3, $this->attemptOf($exam)->total_marks);
    }

    // ------------------------------------------------------------------ removed attempts

    public function test_an_attempt_a_teacher_removed_blocks_a_second_sitting_until_it_is_deleted_for_good(): void
    {
        $exam = $this->timedExam();
        $student = $this->actingAsStudent();
        $this->post(route('onlineexam.student.start', $exam));
        $attempt = $this->attemptOf($exam);
        $attempt->delete();

        $this->post(route('onlineexam.student.start', $exam))->assertSessionHas('error');
        $this->get(route('onlineexam.student.index'))->assertOk()->assertSee('Removed by teacher');
        $this->assertSame(1, OnlineExamAttempt::withTrashed()->count());

        $attempt->forceDelete();
        $this->post(route('onlineexam.student.start', $exam))->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineExamAttempt::count());
        $this->assertSame($student->id, OnlineExamAttempt::first()->student_id);
    }
}
