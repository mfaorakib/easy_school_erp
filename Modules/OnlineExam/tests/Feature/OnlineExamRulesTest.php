<?php

namespace Modules\OnlineExam\Tests\Feature;

use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\OnlineExamAnswer;
use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Models\QuestionBank;
use Modules\OnlineExam\Models\QuestionGroup;
use Modules\OnlineExam\Tests\OnlineExamTestCase;

/**
 * Rules found in the QA round: MCQG-1 (duplicate group titles), VAL-1 / O-3 (duration,
 * dates, publishing an empty exam), plus the guards that keep a delete from corrupting
 * exams and results.
 */
class OnlineExamRulesTest extends OnlineExamTestCase
{
    /** @param array<string,mixed> $over */
    private function examBody(array $over = []): array
    {
        return $over + $this->cs + ['title' => 'Mid-term quiz'];
    }

    // ------------------------------------------------------------------ MCQG-1

    public function test_two_groups_cannot_share_a_title_and_the_message_points_at_the_trash(): void
    {
        $this->group('Algebra');

        $this->post(route('onlineexam.groups.store'), ['title' => 'Algebra', 'is_active' => 1])->assertSessionHasErrors('title');
        $this->post(route('onlineexam.groups.store'), ['title' => 'ALGEBRA'])->assertSessionHasErrors('title');
        $this->assertSame(1, QuestionGroup::count());

        // A trashed group still holds its title - the error says where to look.
        QuestionGroup::first()->delete();
        $this->from(route('onlineexam.groups.create'))
            ->post(route('onlineexam.groups.store'), ['title' => 'Algebra'])
            ->assertSessionHasErrors(['title' => __('a6.group_title_taken')]);
    }

    public function test_a_group_can_be_saved_again_under_its_own_title_and_renamed(): void
    {
        $g = $this->group('Algebra');
        $other = $this->group('Geometry');

        $this->put(route('onlineexam.groups.update', $g), ['title' => 'Algebra', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->put(route('onlineexam.groups.update', $g), ['title' => 'Geometry'])->assertSessionHasErrors('title');
        $this->put(route('onlineexam.groups.update', $g), ['title' => 'Calculus'])->assertSessionHasNoErrors();

        $this->assertSame('Calculus', $g->fresh()->title);
        $this->assertSame('Geometry', $other->fresh()->title);
    }

    // ------------------------------------------------------------------ VAL-1 / O-3

    public function test_the_duration_is_bounded(): void
    {
        foreach ([0, -5, 601, 99999999] as $bad) {
            $this->post(route('onlineexam.exams.store'), $this->examBody(['duration_minutes' => $bad]))
                ->assertSessionHasErrors('duration_minutes');
        }

        $this->assertSame(0, OnlineExam::count());

        $this->post(route('onlineexam.exams.store'), $this->examBody(['duration_minutes' => 600]))->assertSessionHasNoErrors();
        $this->post(route('onlineexam.exams.store'), $this->examBody(['title' => 'No limit']))->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineExam::count());
    }

    public function test_the_exam_date_must_be_a_sane_date_and_times_need_a_date(): void
    {
        foreach (['1999-05-01', '2999-01-01', '99999-01-01', 'soon'] as $bad) {
            $this->post(route('onlineexam.exams.store'), $this->examBody(['exam_date' => $bad]))->assertSessionHasErrors('exam_date');
        }

        $this->post(route('onlineexam.exams.store'), $this->examBody(['start_time' => '09:00']))->assertSessionHasErrors('exam_date');
        $this->post(route('onlineexam.exams.store'), $this->examBody(['exam_date' => '2026-12-10', 'start_time' => '10:00', 'end_time' => '09:00']))
            ->assertSessionHasErrors('end_time');

        $this->post(route('onlineexam.exams.store'), $this->examBody(['exam_date' => '2026-12-10', 'start_time' => '09:00', 'end_time' => '10:30', 'duration_minutes' => 60]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineExam::count());
    }

    public function test_an_exam_without_questions_cannot_be_published(): void
    {
        // Creating with the Published box ticked is refused: a new exam has no questions yet.
        $this->post(route('onlineexam.exams.store'), $this->examBody(['is_published' => 1]))->assertSessionHasErrors('is_published');
        $this->assertSame(0, OnlineExam::count());

        $exam = $this->exam();
        $this->put(route('onlineexam.exams.update', $exam), $this->examBody(['is_published' => 1]))->assertSessionHasErrors('is_published');
        $this->assertFalse($exam->fresh()->is_published);

        // A question worth 0 marks does not count either.
        $zero = $this->question('Zero', ['marks' => 0]);
        $exam->questions()->attach($zero->id, ['position' => 1]);
        $this->put(route('onlineexam.exams.update', $exam), $this->examBody(['is_published' => 1]))->assertSessionHasErrors('is_published');

        $exam->questions()->attach($this->question('Real')->id, ['position' => 2]);
        $this->put(route('onlineexam.exams.update', $exam), $this->examBody(['is_published' => 1]))->assertSessionHasNoErrors();
        $this->assertTrue($exam->fresh()->is_published);
    }

    public function test_emptying_a_published_exam_unpublishes_it(): void
    {
        $exam = $this->liveExam();

        $this->put(route('onlineexam.exams.questions.sync', $exam), ['scoped' => 1, 'page_ids' => [$exam->questions()->first()->id], 'question_ids' => []])
            ->assertSessionHas('status');

        $this->assertSame(0, $exam->questionCount());
        $this->assertFalse($exam->fresh()->is_published);
    }

    // ------------------------------------------------------------------ assigning questions page by page

    public function test_a_page_of_the_assign_screen_leaves_questions_on_other_pages_alone(): void
    {
        $exam = $this->exam();
        $a = $this->question('Q-A');
        $b = $this->question('Q-B');
        $c = $this->question('Q-C');
        $exam->questions()->attach([$a->id => ['position' => 1], $b->id => ['position' => 2]]);

        // Page showing B and C: untick B, tick C. A (on another page) must survive.
        $this->put(route('onlineexam.exams.questions.sync', $exam), [
            'scoped' => 1, 'page_ids' => [$b->id, $c->id], 'question_ids' => [$c->id],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$a->id, $c->id], $exam->questions()->pluck('question_banks.id')->all());

        // An empty search page (nothing listed) must not clear the exam.
        $this->put(route('onlineexam.exams.questions.sync', $exam), ['scoped' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $exam->questionCount());
    }

    public function test_a_question_of_another_class_or_an_inactive_one_cannot_be_attached(): void
    {
        $exam = $this->exam();
        $otherClass = \Modules\AcademicCore\Models\SchoolClass::create(['name' => 'Elsewhere', 'is_active' => true]);
        $foreign = $this->question('Foreign', ['class_id' => $otherClass->id]);
        $inactive = $this->question('Inactive', ['is_active' => false]);

        $this->put(route('onlineexam.exams.questions.sync', $exam), ['scoped' => 1, 'page_ids' => [$foreign->id], 'question_ids' => [$foreign->id]])
            ->assertSessionHasErrors('question_ids');
        $this->put(route('onlineexam.exams.questions.sync', $exam), ['scoped' => 1, 'page_ids' => [$inactive->id], 'question_ids' => [$inactive->id]])
            ->assertSessionHasErrors('question_ids');

        $this->assertSame(0, $exam->questionCount());
    }

    // ------------------------------------------------------------------ the MCQ form

    public function test_the_mcq_form_saves_which_options_are_correct_and_needs_two_options(): void
    {
        $body = ['type' => 'mcq', 'difficulty' => 'easy', 'question' => 'Primes?', 'marks' => 2,
            'options' => [0 => 'Two', 1 => 'Four', 2 => 'Five'], 'is_correct' => [0 => '1', 1 => '0', 2 => '1']];

        $this->post(route('onlineexam.questions.store'), $body)->assertSessionHasNoErrors();
        $q = QuestionBank::with('options')->firstOrFail();
        $this->assertEqualsCanonicalizing(['Two', 'Five'], $q->options->where('is_correct', true)->pluck('title')->all());

        $this->post(route('onlineexam.questions.store'), ['options' => [0 => 'Only'], 'is_correct' => [0 => '1']] + $body)->assertSessionHasErrors('options');
        $this->post(route('onlineexam.questions.store'), ['is_correct' => [0 => '0', 1 => '0']] + $body)->assertSessionHasErrors('options');
        // Ticking a blank row does not count as a correct answer.
        $this->post(route('onlineexam.questions.store'), ['options' => [0 => 'Two', 1 => 'Four', 2 => ''], 'is_correct' => [2 => '1']] + $body)->assertSessionHasErrors('options');

        // True/false must say which it is; an oversized question is a form error, not a 500.
        $tf = ['type' => 'truefalse', 'difficulty' => 'easy', 'question' => 'Sky is blue', 'marks' => 1];
        $this->post(route('onlineexam.questions.store'), $tf)->assertSessionHasErrors('correct_bool');
        $this->post(route('onlineexam.questions.store'), $tf + ['correct_bool' => '1'])->assertSessionHasNoErrors();
        $this->post(route('onlineexam.questions.store'), ['question' => str_repeat('x', 5001)] + $tf + ['correct_bool' => '1'])->assertSessionHasErrors('question');
    }

    // ------------------------------------------------------------------ guards

    public function test_a_question_that_an_exam_uses_cannot_be_deleted_and_never_force_deleted(): void
    {
        $exam = $this->liveExam();
        $q = $exam->questions()->first();

        $this->delete(route('onlineexam.questions.destroy', $q))->assertSessionHas('error');
        $this->assertNull($q->fresh()->deleted_at);

        $this->post(route('onlineexam.questions.bulk'), ['action' => 'delete', 'ids' => [$q->id]])->assertSessionHas('error');
        $this->assertNull($q->fresh()->deleted_at);

        // Trashed through the back door (the exam is trashed first), force delete still refuses: the pivot row remains.
        $exam->delete();
        $q->delete();
        $this->delete(route('onlineexam.questions.force', $q->id))->assertSessionHas('error');
        $this->assertNotNull(QuestionBank::withTrashed()->find($q->id));
    }

    public function test_an_exam_with_student_attempts_cannot_be_force_deleted(): void
    {
        $exam = $this->liveExam();
        $student = $this->actingAsStudent();
        OnlineExamAttempt::create(['online_exam_id' => $exam->id, 'student_id' => $student->id, 'status' => 'submitted']);
        $this->actingAs($this->admin);

        $exam->delete();
        $this->delete(route('onlineexam.exams.force', $exam->id))->assertSessionHas('error');
        $this->assertNotNull(OnlineExam::withTrashed()->find($exam->id));

        // The result stays readable although its exam is in the trash.
        $attempt = OnlineExamAttempt::firstOrFail();
        $this->get(route('onlineexam.results.show', $attempt))->assertOk()->assertSee('Live Quiz');
    }

    public function test_marking_an_answer_is_bounded_by_the_question_marks(): void
    {
        $exam = $this->liveExam();
        $student = $this->actingAsStudent();
        $attempt = OnlineExamAttempt::create(['online_exam_id' => $exam->id, 'student_id' => $student->id, 'status' => 'submitted']);
        $answer = OnlineExamAnswer::create(['attempt_id' => $attempt->id, 'question_bank_id' => $exam->questions()->first()->id, 'bool_answer' => true]);
        $this->actingAs($this->admin);

        $this->put(route('onlineexam.results.mark', $attempt), ['marks' => [$answer->id => 1000000]])->assertSessionHasErrors('marks.'.$answer->id);
        $this->put(route('onlineexam.results.mark', $attempt), ['marks' => [$answer->id => 2]])->assertSessionHasNoErrors();

        $this->assertEquals(2, $answer->fresh()->obtain_marks);
        $this->assertSame('marked', $attempt->fresh()->status);
    }
}
