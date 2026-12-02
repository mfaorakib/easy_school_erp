<?php

namespace Modules\OnlineExam\Tests\Feature;

use Modules\OnlineExam\Models\OnlineExamAttempt;
use Modules\OnlineExam\Tests\OnlineExamTestCase;

/**
 * Blade errors are invisible to everything but a render: GET every index / create / show /
 * edit page of the module as super-admin (and the student pages as a student) and expect 200.
 */
class OnlineExamSmokeTest extends OnlineExamTestCase
{
    public function test_every_admin_page_renders(): void
    {
        $group = $this->group('Algebra');
        $mcq = $this->mcq(['One', 'Two', 'Three'], [0, 2], 'Which are odd?');
        $tf = $this->question('Earth is round', ['question_group_id' => $group->id, 'class_id' => $this->cs['class_id']]);
        $exam = $this->liveExam(['duration_minutes' => 45, 'start_time' => '09:00', 'end_time' => '17:00'], $tf);
        $exam->questions()->attach($mcq->id, ['position' => 2]);

        $student = $this->actingAsStudent('Karim');
        $attempt = OnlineExamAttempt::create(['online_exam_id' => $exam->id, 'student_id' => $student->id, 'status' => 'submitted', 'submitted_at' => now()]);
        $this->actingAs($this->admin);

        $urls = [
            route('onlineexam.groups.index'), route('onlineexam.groups.index', ['trashed' => 1]),
            route('onlineexam.groups.create'), route('onlineexam.groups.show', $group), route('onlineexam.groups.edit', $group),

            route('onlineexam.questions.index'), route('onlineexam.questions.index', ['trashed' => 1, 'type' => 'mcq', 'q' => 'odd']),
            route('onlineexam.questions.create'),
            route('onlineexam.questions.show', $mcq), route('onlineexam.questions.edit', $mcq),
            route('onlineexam.questions.show', $tf), route('onlineexam.questions.edit', $tf),

            route('onlineexam.exams.index'), route('onlineexam.exams.index', ['trashed' => 1, 'published' => '1']),
            route('onlineexam.exams.create'), route('onlineexam.exams.show', $exam), route('onlineexam.exams.edit', $exam),
            route('onlineexam.exams.questions', $exam), route('onlineexam.exams.questions', [$exam, 'q' => 'odd', 'type' => 'mcq']),

            route('onlineexam.results.index'), route('onlineexam.results.index', ['trashed' => 1, 'exam_id' => $exam->id, 'status' => 'awaiting']),
            route('onlineexam.results.show', $attempt),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('onlineexam.exams.index'))->assertSee('Live Quiz')->assertSee('Assign Questions');
        $this->get(route('onlineexam.questions.edit', $mcq))->assertSee('Which are odd?')->assertSee('is_correct[0]', false);
    }

    public function test_every_student_page_renders(): void
    {
        $exam = $this->liveExam(['exam_date' => null, 'duration_minutes' => 20]);
        $mcq = $this->mcq(['Red', 'Green', 'Blue'], [1], 'Colour?');
        $multi = $this->mcq(['a', 'b', 'c'], [0, 1], 'Letters?');
        $fill = $this->question('Fill the gap', ['type' => 'fill', 'correct_bool' => null, 'answer_text' => 'x']);
        $exam->questions()->attach([$mcq->id => ['position' => 2], $multi->id => ['position' => 3], $fill->id => ['position' => 4]]);

        $student = $this->actingAsStudent('Salma');

        $this->get(route('onlineexam.student.index'))->assertOk()->assertSee('Live Quiz');
        $this->get(route('onlineexam.student.take', $exam))->assertOk();            // the "ready?" page
        $this->post(route('onlineexam.student.start', $exam));
        $this->get(route('onlineexam.student.take', $exam))->assertOk()->assertSee('Colour?')->assertSee('Fill the gap');
        $this->post(route('onlineexam.student.submit', $exam), ['answers' => [$mcq->id => ['options' => [$mcq->options[1]->id]], $fill->id => ['text' => 'y']]]);

        $attempt = OnlineExamAttempt::firstOrFail();
        $this->get(route('onlineexam.student.result', $attempt))->assertOk()->assertSee('Awaiting Marking');
        $this->get(route('onlineexam.student.index'))->assertOk();
        $this->assertSame($student->id, $attempt->student_id);

        // The teacher marks the fill answer from the result page.
        $this->actingAs($this->admin);
        $this->get(route('onlineexam.results.show', $attempt))->assertOk()->assertSee('name="marks[', false);
    }
}
