<?php

namespace Modules\Homework\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Homework\Models\Homework;
use Modules\Homework\Models\HomeworkStudent;
use Tests\TestCase;

/** UI-kit conversion of the Homework module: soft delete + trash, pagination, bounded evaluation input. */
class HomeworkKitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $placement;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->admin = $this->actingAsRole('super-admin');
        $this->placement = $this->classAndSection();
        $this->subject = Subject::create(['name' => 'Maths', 'code' => 'M1', 'is_active' => true]);
    }

    private function homework(string $title): Homework
    {
        return Homework::create($this->placement + [
            'subject_id' => $this->subject->id, 'title' => $title,
            'homework_date' => date('Y-m-d'), 'submission_date' => date('Y-m-d', strtotime('+3 days')),
        ]);
    }

    private function ids($paginator): array
    {
        return array_map('intval', $paginator->getCollection()->pluck('id')->all());
    }

    public function test_homework_follows_the_trash_lifecycle(): void
    {
        $a = $this->homework('Alpha');
        $b = $this->homework('Beta');

        $this->delete(route('homework.homeworks.destroy', $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route('homework.homeworks.index'))->assertOk()
            ->assertViewHas('homeworks', fn ($p) => $this->ids($p) === [$b->id]);
        $this->get(route('homework.homeworks.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('homeworks', fn ($p) => $this->ids($p) === [$a->id]);

        $this->post(route('homework.homeworks.restore', $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        $this->delete(route('homework.homeworks.force', $a->id))->assertSessionHas('error');
        $this->delete(route('homework.homeworks.destroy', $a));
        $this->delete(route('homework.homeworks.force', $a->id))->assertSessionHas('status');
        $this->assertNull(Homework::withTrashed()->find($a->id));

        $this->post(route('homework.homeworks.bulk'), ['action' => 'delete', 'ids' => [$b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->post(route('homework.homeworks.bulk'), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route('homework.homeworks.bulk'), ['action' => 'delete', 'ids' => [$b->id]]);
        $this->post(route('homework.homeworks.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(Homework::withTrashed()->find($b->id));

        $c = $this->homework('Gamma');
        $this->actingAs(User::where('username', 'teacher-tester')->first() ?? $this->actingAsRole('teacher'));
        $this->delete(route('homework.homeworks.destroy', $c))->assertForbidden();
        $this->post(route('homework.homeworks.restore', $c->id))->assertForbidden();
        $this->delete(route('homework.homeworks.force', $c->id))->assertForbidden();
        $this->post(route('homework.homeworks.bulk'), ['action' => 'delete', 'ids' => [$c->id]])->assertForbidden();
    }

    public function test_the_list_is_paginated_numbered_and_searchable(): void
    {
        foreach (range(1, 25) as $i) {
            $this->homework(sprintf('Worksheet %02d', $i));
        }

        $this->get(route('homework.homeworks.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–20 of 25');
        $this->get(route('homework.homeworks.index', ['q' => 'Worksheet 07']))->assertOk()->assertSee('Worksheet 07')->assertDontSee('Worksheet 08');
        $this->get(route('homework.overview.index', ['per_page' => 10, 'page' => 3]))->assertOk()->assertSee('Showing 21–25 of 25');
    }

    public function test_every_index_create_show_and_edit_page_renders(): void
    {
        $h = $this->homework('Smoke');
        $this->post(route('homework.homeworks.store'), $this->placement + [
            'subject_id' => $this->subject->id, 'title' => 'Another', 'homework_date' => date('Y-m-d'), 'submission_date' => date('Y-m-d'),
        ])->assertSessionHasNoErrors();

        foreach ([
            route('homework.homeworks.index'), route('homework.homeworks.index', ['trashed' => 1]), route('homework.homeworks.create'),
            route('homework.homeworks.show', $h), route('homework.homeworks.edit', $h),
            route('homework.overview.index'), route('homework.evaluate.index'), route('homework.evaluate.index', ['homework_id' => $h->id]),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_dates_and_evaluation_marks_are_bounded(): void
    {
        $base = $this->placement + ['subject_id' => $this->subject->id, 'title' => 'Bounded'];

        $this->post(route('homework.homeworks.store'), $base + ['homework_date' => '1900-01-01', 'submission_date' => '1900-01-02'])
            ->assertSessionHasErrors('homework_date');
        $this->post(route('homework.homeworks.store'), $base + ['homework_date' => '2026-01-01', 'submission_date' => '9999-12-31'])
            ->assertSessionHasErrors('submission_date');

        $h = $this->homework('Evaluated');
        $h->update(['evaluation_marks' => 20]);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Pupil'] + $this->placement)->id;

        $this->post(route('homework.evaluate.store'), ['homework_id' => $h->id, 'marks' => [$student => 99999999999]])->assertSessionHasErrors("marks.$student");
        $this->post(route('homework.evaluate.store'), ['homework_id' => $h->id, 'marks' => [$student => 25]])->assertSessionHasErrors("marks.$student");
        $this->post(route('homework.evaluate.store'), ['homework_id' => $h->id, 'marks' => [$student => 15], 'comment' => [$student => 'Good'], 'complete' => [$student => 1]])
            ->assertSessionHasNoErrors();
        $this->assertEquals(15, HomeworkStudent::where('student_id', $student)->value('obtained_marks'));

        // Someone who is not on this class's roll cannot be evaluated by posting an id.
        $this->post(route('homework.evaluate.store'), ['homework_id' => $h->id, 'marks' => [999999 => 5]])->assertSessionHasNoErrors();
        $this->assertSame(1, HomeworkStudent::count());
    }
}
