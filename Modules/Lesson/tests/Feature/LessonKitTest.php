<?php

namespace Modules\Lesson\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\HumanResource\Models\Staff;
use Modules\Lesson\Models\Lesson;
use Modules\Lesson\Models\LessonTopic;
use Tests\TestCase;

/**
 * UI-kit conversion of the Lesson module (soft delete + trash + pagination) and QA item LS-1:
 * a lesson cannot be entered twice, its date has to be real, a topic cannot repeat inside a lesson,
 * topics can be edited, and a teacher can only be named on a subject they are assigned to.
 */
class LessonKitTest extends TestCase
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
        $this->subject = Subject::create(['name' => 'Bangla', 'code' => 'B1', 'is_active' => true]);
    }

    private function lesson(string $title = 'Poem'): Lesson
    {
        return Lesson::create($this->placement + ['subject_id' => $this->subject->id, 'title' => $title, 'lesson_date' => '2026-02-01']);
    }

    private function topic(Lesson $lesson, string $title): LessonTopic
    {
        return $lesson->topics()->create(['title' => $title, 'position' => 1]);
    }

    private function ids($paginator): array
    {
        return array_map('intval', $paginator->getCollection()->pluck('id')->all());
    }

    private function lifecycle(string $prefix, string $var, callable $make, array $query = []): void
    {
        $a = $make('One');
        $b = $make('Two');

        $this->delete(route("$prefix.destroy", $a))->assertRedirect();
        $this->assertSoftDeleted($a);
        $this->get(route("$prefix.index", $query))->assertOk()
            ->assertViewHas($var, fn ($p) => ! in_array($a->id, $this->ids($p)) && in_array($b->id, $this->ids($p)));
        $this->get(route("$prefix.index", $query + ['trashed' => 1]))->assertOk()
            ->assertViewHas($var, fn ($p) => in_array($a->id, $this->ids($p)) && ! in_array($b->id, $this->ids($p)));

        $this->post(route("$prefix.restore", $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        $this->delete(route("$prefix.force", $a->id))->assertSessionHas('error');
        $this->delete(route("$prefix.destroy", $a));
        $this->delete(route("$prefix.force", $a->id))->assertSessionHas('status');
        $this->assertNull($a::withTrashed()->find($a->id));

        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($b);
        $this->post(route("$prefix.bulk"), ['action' => 'restore', 'ids' => [$b->id]]);
        $this->assertNotSoftDeleted($b);
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$b->id]]);
        $this->post(route("$prefix.bulk"), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull($b::withTrashed()->find($b->id));

        $c = $make('Three');
        $this->actingAs(User::where('username', 'teacher-tester')->first() ?? $this->actingAsRole('teacher'));
        $this->delete(route("$prefix.destroy", $c))->assertForbidden();
        $this->post(route("$prefix.restore", $c->id))->assertForbidden();
        $this->delete(route("$prefix.force", $c->id))->assertForbidden();
        $this->post(route("$prefix.bulk"), ['action' => 'delete', 'ids' => [$c->id]])->assertForbidden();
        $this->actingAs($this->admin);
    }

    public function test_lessons_and_topics_follow_the_trash_lifecycle(): void
    {
        $this->lifecycle('lesson.lessons', 'lessons', fn ($t) => $this->lesson("Lesson $t"));

        $parent = $this->lesson('Parent');
        $this->lifecycle('lesson.topics', 'topics', fn ($t) => $this->topic($parent, "Topic $t"), ['lesson_id' => $parent->id]);
    }

    public function test_lists_are_paginated_numbered_and_searchable(): void
    {
        foreach (range(1, 25) as $i) {
            $this->lesson(sprintf('Chapter %02d', $i));
        }

        $this->get(route('lesson.lessons.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–20 of 25');
        $this->get(route('lesson.lessons.index', ['q' => 'Chapter 07']))->assertOk()->assertSee('Chapter 07')->assertDontSee('Chapter 08');
        $this->get(route('lesson.overview.index', ['per_page' => 10, 'page' => 3]))->assertOk()->assertSee('Showing 21–25 of 25');
    }

    public function test_every_index_create_show_and_edit_page_renders_and_the_topic_create_page_exists(): void
    {
        $lesson = $this->lesson();
        $topic = $this->topic($lesson, 'Rhyme');

        foreach ([
            route('lesson.lessons.index'), route('lesson.lessons.index', ['trashed' => 1]), route('lesson.lessons.create'),
            route('lesson.lessons.show', $lesson), route('lesson.lessons.edit', $lesson),
            route('lesson.topics.index'), route('lesson.topics.index', ['lesson_id' => $lesson->id]),
            route('lesson.topics.show', $topic), route('lesson.topics.edit', $topic),
            route('lesson.overview.index'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // M-11: /lesson/topics/create used to be a 404/405 (the form lived inline on the list).
        $this->get('/lesson/topics/create?lesson_id='.$lesson->id)->assertOk();
        $this->get('/lesson/topics/create')->assertNotFound();
    }

    // ---- LS-1 ---------------------------------------------------------------------

    public function test_an_exact_duplicate_lesson_and_an_absurd_date_are_refused(): void
    {
        $payload = $this->placement + ['subject_id' => $this->subject->id, 'title' => 'Poem', 'lesson_date' => '2026-02-01'];

        $this->post(route('lesson.lessons.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, Lesson::count());

        $this->post(route('lesson.lessons.store'), $payload)->assertSessionHasErrors('title');
        $this->assertSame(1, Lesson::count());

        // A different day is a different lesson.
        $this->post(route('lesson.lessons.store'), ['lesson_date' => '2026-02-02'] + $payload)->assertSessionHasNoErrors();

        $this->post(route('lesson.lessons.store'), ['title' => 'Old', 'lesson_date' => '1900-01-01'] + $payload)->assertSessionHasErrors('lesson_date');
        $this->post(route('lesson.lessons.store'), ['title' => 'Far', 'lesson_date' => '9999-12-31'] + $payload)->assertSessionHasErrors('lesson_date');

        // Editing a lesson without changing it does not collide with itself.
        $first = Lesson::where('title', 'Poem')->orderBy('id')->first();
        $this->put(route('lesson.lessons.update', $first), $payload)->assertSessionHasNoErrors();
    }

    public function test_a_topic_cannot_repeat_in_a_lesson_and_can_be_edited(): void
    {
        $lesson = $this->lesson();
        $other = $this->lesson('Other');

        $this->post(route('lesson.topics.store'), ['lesson_id' => $lesson->id, 'title' => 'Rhyme'])->assertSessionHasNoErrors();
        $this->post(route('lesson.topics.store'), ['lesson_id' => $lesson->id, 'title' => 'rhyme'])->assertSessionHasErrors('title');
        $this->assertSame(1, $lesson->topics()->count());

        // The same title in another lesson is fine.
        $this->post(route('lesson.topics.store'), ['lesson_id' => $other->id, 'title' => 'Rhyme'])->assertSessionHasNoErrors();

        $topic = $lesson->topics()->first();
        $this->put(route('lesson.topics.update', $topic), ['title' => 'Rhyme'])->assertSessionHasNoErrors();   // not its own twin
        $this->put(route('lesson.topics.update', $topic), ['title' => 'Verse'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Verse', $topic->fresh()->title);

        $second = $this->topic($lesson, 'Story');
        $this->put(route('lesson.topics.update', $second), ['title' => 'Verse'])->assertSessionHasErrors('title');
    }

    public function test_a_teacher_can_only_be_named_on_a_subject_they_are_assigned_to(): void
    {
        $user = User::create(['name' => 'Rokeya', 'username' => 'rokeya', 'password' => bcrypt('password'), 'is_active' => true]);
        $staff = Staff::create(['user_id' => $user->id, 'full_name' => 'Rokeya Begum', 'is_active' => true]);
        $payload = $this->placement + ['subject_id' => $this->subject->id, 'title' => 'Poem', 'lesson_date' => '2026-02-01', 'teacher_id' => $staff->id];

        $this->post(route('lesson.lessons.store'), $payload)->assertSessionHasErrors('teacher_id');
        $this->assertSame(0, Lesson::count());

        SubjectAssignment::create($this->placement + ['subject_id' => $this->subject->id, 'teacher_id' => $staff->id, 'is_active' => true]);

        $this->post(route('lesson.lessons.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame($staff->id, Lesson::firstOrFail()->teacher_id);
    }
}
