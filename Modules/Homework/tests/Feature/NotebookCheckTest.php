<?php

namespace Modules\Homework\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Foundation\Models\AcademicYear;
use Modules\Homework\Models\NotebookCheck;
use Modules\Homework\Models\NotebookCheckStudent;
use Modules\Homework\Services\NotebookCheckService;
use Modules\HumanResource\Models\Staff;
use Tests\TestCase;

/**
 * Notebook (copy / khata) checks: who may record and see what, the count rules, duplicates,
 * the per-student mode, the trash lifecycle, the coverage report and the teacher-profile API.
 */
class NotebookCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $placement;

    private Subject $maths;

    private Subject $english;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        // A wide active year, so "N days ago" fixtures never fall outside it whatever day the suite runs.
        AcademicYear::query()->where('is_active', true)->update([
            'start_date' => now()->subYears(2)->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
        ]);

        $this->admin = $this->actingAsRole('super-admin');
        $this->placement = $this->classAndSection();
        $this->maths = Subject::create(['name' => 'Maths', 'code' => 'M1', 'is_active' => true]);
        $this->english = Subject::create(['name' => 'English', 'code' => 'E1', 'is_active' => true]);
    }

    // ---------------------------------------------------------------- fixtures

    /** @return array{0:User,1:Staff} */
    private function teacher(string $name): array
    {
        $user = User::create(['name' => $name, 'username' => strtolower($name).'-teacher', 'password' => bcrypt('secret'), 'is_active' => true]);
        $user->assignRole('teacher');
        $staff = Staff::create(['user_id' => $user->id, 'first_name' => $name, 'full_name' => $name, 'is_active' => true]);

        return [$user, $staff];
    }

    private function assign(Staff $staff, Subject $subject): void
    {
        SubjectAssignment::create($this->placement + ['subject_id' => $subject->id, 'teacher_id' => $staff->id, 'is_active' => true]);
    }

    /** @return list<int> student ids on the roll of the test class + section */
    private function admit(int $n): array
    {
        $ids = [];
        for ($i = 1; $i <= $n; $i++) {
            $ids[] = app(StudentAdmissionService::class)->admit(['first_name' => 'Pupil'.$i] + $this->placement)->id;
        }

        return $ids;
    }

    private function check(Staff $teacher, Subject $subject, string $date, string $kind = 'classwork', int $checked = 3, int $total = 4): NotebookCheck
    {
        return NotebookCheck::create($this->placement + [
            'teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'check_date' => $date,
            'kind' => $kind, 'total_students' => $total, 'checked_count' => $checked,
        ]);
    }

    private function quick(Staff $teacher, Subject $subject, array $over = []): array
    {
        return array_replace($this->placement + [
            'teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'check_date' => date('Y-m-d'),
            'kind' => 'classwork', 'mode' => 'quick', 'checked_count' => 2,
        ], $over);
    }

    private function ids($paginator): array
    {
        return array_map('intval', $paginator->getCollection()->pluck('id')->all());
    }

    private function days(int $n): string
    {
        return now()->subDays($n)->toDateString();
    }

    // -------------------------------------------------------- who sees what

    public function test_a_teacher_sees_only_their_own_checks_and_an_admin_sees_all(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        [, $b] = $this->teacher('Bella');
        $mine = $this->check($a, $this->maths, $this->days(1));
        $theirs = $this->check($b, $this->english, $this->days(2));

        $this->actingAs($alice);
        $this->get(route('homework.notebook.index'))->assertOk()
            ->assertViewHas('checks', fn ($p) => $this->ids($p) === [$mine->id]);
        // The teacher filter is an admin tool: a teacher cannot widen the list with it.
        $this->get(route('homework.notebook.index', ['teacher_id' => $b->id]))->assertOk()
            ->assertViewHas('checks', fn ($p) => $this->ids($p) === [$mine->id]);

        $this->get(route('homework.notebook.show', $mine))->assertOk();
        $this->get(route('homework.notebook.show', $theirs))->assertForbidden();
        $this->get(route('homework.notebook.edit', $theirs))->assertForbidden();
        $this->put(route('homework.notebook.update', $theirs), $this->quick($b, $this->english, ['checked_count' => 1]))->assertForbidden();
        $this->assertSame(3, $theirs->fresh()->checked_count);

        $this->actingAs($this->admin);
        $this->get(route('homework.notebook.index'))->assertOk()
            ->assertViewHas('checks', fn ($p) => $this->ids($p) === [$mine->id, $theirs->id]);
        $this->get(route('homework.notebook.index', ['teacher_id' => $b->id]))->assertOk()
            ->assertViewHas('checks', fn ($p) => $this->ids($p) === [$theirs->id]);
        $this->get(route('homework.notebook.show', $theirs))->assertOk();
    }

    public function test_a_teacher_cannot_delete_or_restore_somebody_elses_check_even_with_delete_permission(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        [, $b] = $this->teacher('Bella');
        $alice->givePermissionTo('homework.delete');
        $mine = $this->check($a, $this->maths, $this->days(1));
        $theirs = $this->check($b, $this->english, $this->days(2));

        $this->actingAs($alice);
        $this->delete(route('homework.notebook.destroy', $theirs))->assertForbidden();
        $this->post(route('homework.notebook.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $theirs->id]]);
        $this->assertSoftDeleted($mine);
        $this->assertNotSoftDeleted($theirs);

        $theirs->delete();
        $this->post(route('homework.notebook.restore', $theirs->id))->assertNotFound();
        $this->delete(route('homework.notebook.force', $theirs->id))->assertNotFound();
        $this->assertSoftDeleted($theirs);
    }

    public function test_a_teacher_without_a_staff_record_sees_nothing_and_cannot_record(): void
    {
        [, $b] = $this->teacher('Bella');
        $this->check($b, $this->english, $this->days(2));
        $this->admit(2);

        $ghost = User::create(['name' => 'Ghost', 'username' => 'ghost', 'password' => bcrypt('x'), 'is_active' => true]);
        $ghost->assignRole('teacher');
        $this->actingAs($ghost);

        $this->get(route('homework.notebook.index'))->assertOk()
            ->assertViewHas('checks', fn ($p) => $p->total() === 0);
        $this->get(route('homework.notebook.create'))->assertOk()->assertSee(__('p7.err_no_staff'));
        $this->post(route('homework.notebook.store'), $this->quick($b, $this->english))->assertSessionHasErrors('teacher_id');
        $this->assertSame(1, NotebookCheck::count());

        // ... and the report does not fall back to everybody's figures.
        $this->get(route('homework.notebook.report'))->assertOk()
            ->assertViewHas('coverage', fn ($c) => $c['teachers'] === [] && $c['gaps'] === []);
    }

    // ------------------------------------------------------------ permissions

    public function test_the_screens_are_forbidden_without_the_homework_permissions(): void
    {
        [, $a] = $this->teacher('Alice');
        $check = $this->check($a, $this->maths, $this->days(1));

        $this->actingAsRole('accountant');
        foreach ([
            route('homework.notebook.index'), route('homework.notebook.create'), route('homework.notebook.show', $check),
            route('homework.notebook.edit', $check), route('homework.notebook.report'), route('homework.notebook.report.print'),
            route('homework.notebook.export', 'csv'), route('homework.notebook.report.export', 'csv'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths))->assertForbidden();
        $this->delete(route('homework.notebook.destroy', $check))->assertForbidden();

        // View alone is not enough to record, change or delete.
        $viewer = User::create(['name' => 'Viewer', 'username' => 'viewer', 'password' => bcrypt('x'), 'is_active' => true]);
        $viewer->givePermissionTo('homework.view');
        $this->actingAs($viewer);
        $this->get(route('homework.notebook.index'))->assertOk();
        $this->get(route('homework.notebook.create'))->assertForbidden();
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths))->assertForbidden();
        $this->get(route('homework.notebook.edit', $check))->assertForbidden();
        $this->delete(route('homework.notebook.destroy', $check))->assertForbidden();
    }

    // -------------------------------------------- teaching assignment rule

    public function test_a_teacher_cannot_record_a_class_and_subject_they_do_not_teach_unless_admin(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        $this->assign($a, $this->maths);
        $this->admit(4);

        $this->actingAs($alice);
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->english))->assertSessionHasErrors('subject_id');
        $this->assertSame(0, NotebookCheck::count());

        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths))->assertSessionHasNoErrors();
        $this->assertSame(1, NotebookCheck::count());

        // An assignment that was switched off no longer counts.
        SubjectAssignment::where('teacher_id', $a->id)->update(['is_active' => false]);
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'homework']))->assertSessionHasErrors('subject_id');

        // The admin can record for any teacher and any subject.
        $this->actingAs($this->admin);
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->english))->assertSessionHasNoErrors();
        $this->assertSame(2, NotebookCheck::count());
    }

    public function test_a_teacher_is_always_recorded_as_themselves_whatever_is_posted(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        [, $b] = $this->teacher('Bella');
        $this->assign($a, $this->maths);
        $this->admit(4);

        $this->actingAs($alice);
        $this->post(route('homework.notebook.store'), $this->quick($b, $this->maths))->assertSessionHasNoErrors();

        $check = NotebookCheck::firstOrFail();
        $this->assertSame($a->id, $check->teacher_id);
        $this->assertSame($alice->id, $check->recorded_by);
        $this->assertSame(4, $check->total_students);
    }

    public function test_the_subject_list_defaults_to_what_the_teacher_teaches(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        $this->assign($a, $this->maths);
        $this->admit(2);
        $service = app(NotebookCheckService::class);

        // A subject teacher is offered only their own subjects ...
        $own = $service->subjectOptions($this->placement['class_id'], $this->placement['section_id'], $a->id, true);
        $this->assertSame([$this->maths->id => 'Maths'], $own);

        // ... an admin sees them first, in their own group, with the rest below.
        $admin = $service->subjectOptions($this->placement['class_id'], $this->placement['section_id'], $a->id, false);
        $this->assertSame([$this->maths->id => 'Maths'], $admin[__('p7.subjects_taught')]);
        $this->assertSame([$this->english->id => 'English'], $admin[__('p7.subjects_other')]);

        // Nothing assigned: the full list.
        $this->assertCount(2, $service->subjectOptions($this->placement['class_id'], null, null, false));

        // The record screen does not load the roster for a subject the teacher does not teach.
        $this->actingAs($alice);
        $this->get(route('homework.notebook.create', $this->placement + ['subject_id' => $this->english->id]))
            ->assertOk()->assertViewHas('roster', fn ($r) => $r === null);
        $this->get(route('homework.notebook.create', $this->placement + ['subject_id' => $this->maths->id]))
            ->assertOk()->assertViewHas('roster', fn ($r) => $r->count() === 2);
    }

    // ------------------------------------------------------------ the rules

    public function test_a_duplicate_check_is_refused_but_a_different_kind_or_a_trashed_one_is_fine(): void
    {
        [, $a] = $this->teacher('Alice');
        $this->admit(4);

        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths))->assertSessionHasNoErrors();
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['checked_count' => 1]))->assertSessionHasErrors('check_date');
        $this->assertSame(1, NotebookCheck::count());

        // Same day, different kind / subject / date / teacher are different checks.
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'homework']))->assertSessionHasNoErrors();
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->english))->assertSessionHasNoErrors();
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['check_date' => $this->days(1)]))->assertSessionHasNoErrors();
        [, $b] = $this->teacher('Bella');
        $this->post(route('homework.notebook.store'), $this->quick($b, $this->maths))->assertSessionHasNoErrors();
        $this->assertSame(5, NotebookCheck::count());

        // Once the first is in the trash the same check can be recorded again, but then the first cannot come back.
        $first = NotebookCheck::where('teacher_id', $a->id)->where('subject_id', $this->maths->id)->where('kind', 'classwork')->whereDate('check_date', date('Y-m-d'))->firstOrFail();
        $this->delete(route('homework.notebook.destroy', $first))->assertRedirect();
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths))->assertSessionHasNoErrors();
        $this->post(route('homework.notebook.restore', $first->id))->assertSessionHas('error');
        $this->assertSoftDeleted($first);

        // Editing a check onto another one's key is refused too.
        $other = NotebookCheck::where('teacher_id', $a->id)->where('kind', 'homework')->firstOrFail();
        $this->put(route('homework.notebook.update', $other), ['kind' => 'classwork', 'check_date' => date('Y-m-d'), 'mode' => 'quick', 'checked_count' => 1])
            ->assertSessionHasErrors('check_date');
    }

    public function test_the_checked_count_cannot_exceed_the_section_and_the_date_must_be_sane(): void
    {
        [, $a] = $this->teacher('Alice');
        $this->admit(4);

        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['checked_count' => 5]))->assertSessionHasErrors('checked_count');
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['checked_count' => -1]))->assertSessionHasErrors('checked_count');
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['checked_count' => '']))->assertSessionHasErrors('checked_count');
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['checked_count' => 99999999999]))->assertSessionHasErrors('checked_count');
        $this->assertSame(0, NotebookCheck::count());

        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['checked_count' => 4]))->assertSessionHasNoErrors();
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['checked_count' => 0, 'kind' => 'lab']))->assertSessionHasNoErrors();
        $this->assertSame([4, 0], NotebookCheck::orderBy('id')->pluck('checked_count')->all());

        // Not in the future, not before the academic year began.
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'exercise', 'check_date' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('check_date');
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'exercise', 'check_date' => now()->subYears(3)->toDateString()]))
            ->assertSessionHasErrors('check_date');
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'exercise', 'check_date' => 'not-a-date']))
            ->assertSessionHasErrors('check_date');
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'nonsense']))->assertSessionHasErrors('kind');

        // A class with nobody on its roll cannot be "checked".
        $empty = \Modules\AcademicCore\Models\Section::create(['name' => 'Empty', 'is_active' => true]);
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'exercise', 'section_id' => $empty->id]))->assertSessionHasErrors('section_id');
    }

    // -------------------------------------------------- per-student detail

    public function test_the_per_student_mode_derives_the_count_from_the_rows(): void
    {
        [, $a] = $this->teacher('Alice');
        [$s1, $s2, $s3, $s4] = $this->admit(4);

        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, [
            'mode' => 'detail',
            'checked_count' => 99, // ignored: the rows decide
            'status' => [$s1 => 'checked', $s2 => 'incomplete', $s3 => 'not_submitted', $s4 => 'absent', 999999 => 'checked'],
            'remark' => [$s2 => 'Half done'],
            'marks' => [$s1 => '8.5'],
            'grade' => [$s1 => 'A'],
        ]))->assertSessionHasNoErrors();

        $check = NotebookCheck::firstOrFail();
        $this->assertSame(2, $check->checked_count);   // checked + incomplete
        $this->assertSame(4, $check->total_students);
        $this->assertTrue($check->hasDetail());
        $this->assertSame(4, NotebookCheckStudent::count());   // the stranger id was not stored
        $this->assertSame('Half done', NotebookCheckStudent::where('student_id', $s2)->value('remark'));
        $this->assertEquals(8.5, NotebookCheckStudent::where('student_id', $s1)->value('marks'));
        $this->assertSame('A', NotebookCheckStudent::where('student_id', $s1)->value('grade'));
        $this->assertSame('checked', NotebookCheckStudent::where('notebook_check_id', $check->id)->where('student_id', $s1)->firstOrFail()->status);

        // The student profile reads these through the relations.
        $row = NotebookCheckStudent::where('student_id', $s2)->firstOrFail();
        $this->assertSame($check->id, $row->check->id);
        $this->assertSame($s2, $row->student->id);

        // Editing the rows re-derives the count; the class, section and subject do not move.
        $this->put(route('homework.notebook.update', $check), [
            'check_date' => date('Y-m-d'), 'kind' => 'classwork', 'mode' => 'detail',
            'status' => [$s1 => 'checked', $s2 => 'not_submitted', $s3 => 'not_submitted', $s4 => 'absent'],
            'class_id' => 99999, 'subject_id' => $this->english->id,
        ])->assertSessionHasNoErrors();
        $check->refresh();
        $this->assertSame(1, $check->checked_count);
        $this->assertSame($this->maths->id, $check->subject_id);

        // Switching to a quick count drops the rows.
        $this->put(route('homework.notebook.update', $check), ['check_date' => date('Y-m-d'), 'kind' => 'classwork', 'mode' => 'quick', 'checked_count' => 3])
            ->assertSessionHasNoErrors();
        $check->refresh();
        $this->assertSame(3, $check->checked_count);
        $this->assertSame(4, $check->total_students);
        $this->assertSame(0, $check->students()->count());
        $this->put(route('homework.notebook.update', $check), ['check_date' => date('Y-m-d'), 'kind' => 'classwork', 'mode' => 'quick', 'checked_count' => 9])
            ->assertSessionHasErrors('checked_count');

        // A bad status, or detail mode with no rows at all, is refused.
        $this->put(route('homework.notebook.update', $check), ['check_date' => date('Y-m-d'), 'kind' => 'classwork', 'mode' => 'detail', 'status' => [$s1 => 'bogus']])
            ->assertSessionHasErrors('status.'.$s1);
        $this->put(route('homework.notebook.update', $check), ['check_date' => date('Y-m-d'), 'kind' => 'classwork', 'mode' => 'detail'])
            ->assertSessionHasErrors('status');
    }

    // ------------------------------------------------------------ the lists

    public function test_the_list_is_paginated_numbered_filtered_and_searchable(): void
    {
        [, $a] = $this->teacher('Alice');
        [, $b] = $this->teacher('Bella');
        foreach (range(1, 25) as $i) {
            $this->check($i % 2 ? $a : $b, $this->maths, $this->days($i), 'classwork');
        }
        $this->check($a, $this->english, $this->days(1), 'lab');

        $this->get(route('homework.notebook.index', ['per_page' => 10, 'page' => 2]))->assertOk()->assertSee('Showing 11–20 of 26');
        $this->get(route('homework.notebook.index', ['kind' => 'lab']))->assertOk()->assertViewHas('checks', fn ($p) => $p->total() === 1);
        $this->get(route('homework.notebook.index', ['subject_id' => $this->english->id]))->assertOk()->assertViewHas('checks', fn ($p) => $p->total() === 1);
        $this->get(route('homework.notebook.index', ['teacher_id' => $b->id]))->assertOk()->assertViewHas('checks', fn ($p) => $p->total() === 12);
        $this->get(route('homework.notebook.index', ['from' => $this->days(5), 'to' => $this->days(3)]))->assertOk()->assertViewHas('checks', fn ($p) => $p->total() === 3);
        $this->get(route('homework.notebook.index', ['q' => 'Bella']))->assertOk()->assertViewHas('checks', fn ($p) => $p->total() === 12);
        $this->get(route('homework.notebook.index', ['q' => 'Nobody']))->assertOk()->assertViewHas('checks', fn ($p) => $p->total() === 0);

        $csv = $this->get(route('homework.notebook.export', ['format' => 'csv', 'teacher_id' => $b->id]));
        $csv->assertOk();
        $this->assertStringContainsString('Bella', $csv->streamedContent());
        $this->assertStringNotContainsString('Alice', $csv->streamedContent());
        $this->get(route('homework.notebook.export', ['format' => 'excel']))->assertOk();
        $this->get(route('homework.notebook.export', ['format' => 'pdf']))->assertOk();
        $this->get(route('homework.notebook.export', ['format' => 'nope']))->assertNotFound();
    }

    // ------------------------------------------------------------- the trash

    public function test_a_check_follows_the_trash_lifecycle(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        $one = $this->check($a, $this->maths, $this->days(1));
        $two = $this->check($a, $this->maths, $this->days(2));

        $this->delete(route('homework.notebook.destroy', $one))->assertRedirect();
        $this->assertSoftDeleted($one);
        $this->get(route('homework.notebook.index'))->assertOk()->assertViewHas('checks', fn ($p) => $this->ids($p) === [$two->id]);
        $this->get(route('homework.notebook.index', ['trashed' => 1]))->assertOk()->assertViewHas('checks', fn ($p) => $this->ids($p) === [$one->id]);

        $this->post(route('homework.notebook.restore', $one->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($one);

        // Forever only from the trash.
        $this->delete(route('homework.notebook.force', $one->id))->assertSessionHas('error');
        $this->delete(route('homework.notebook.destroy', $one));
        $this->delete(route('homework.notebook.force', $one->id))->assertSessionHas('status');
        $this->assertNull(NotebookCheck::withTrashed()->find($one->id));

        // Bulk.
        $this->post(route('homework.notebook.bulk'), ['action' => 'delete', 'ids' => [$two->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($two);
        $this->post(route('homework.notebook.bulk'), ['action' => 'restore', 'ids' => [$two->id]]);
        $this->assertNotSoftDeleted($two);
        $this->post(route('homework.notebook.bulk'), ['action' => 'delete', 'ids' => [$two->id]]);
        $this->post(route('homework.notebook.bulk'), ['action' => 'force', 'ids' => [$two->id]]);
        $this->assertNull(NotebookCheck::withTrashed()->find($two->id));

        // A teacher (no homework.delete) can do none of it.
        $three = $this->check($a, $this->english, $this->days(3));
        $this->actingAs($alice);
        $this->delete(route('homework.notebook.destroy', $three))->assertForbidden();
        $this->post(route('homework.notebook.restore', $three->id))->assertForbidden();
        $this->delete(route('homework.notebook.force', $three->id))->assertForbidden();
        $this->post(route('homework.notebook.bulk'), ['action' => 'delete', 'ids' => [$three->id]])->assertForbidden();
    }

    public function test_force_deleting_a_check_takes_its_student_rows_with_it(): void
    {
        [, $a] = $this->teacher('Alice');
        [$s1, $s2] = $this->admit(2);
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['mode' => 'detail', 'status' => [$s1 => 'checked', $s2 => 'absent']]));
        $check = NotebookCheck::firstOrFail();
        $this->assertSame(2, NotebookCheckStudent::count());

        $this->delete(route('homework.notebook.destroy', $check));
        $this->assertSame(2, NotebookCheckStudent::count());   // the trash keeps the detail so a restore is whole
        $this->delete(route('homework.notebook.force', $check->id));
        $this->assertSame(0, NotebookCheckStudent::count());
    }

    // ------------------------------------------------------ coverage report

    public function test_the_coverage_report_flags_what_has_not_been_checked(): void
    {
        [, $a] = $this->teacher('Alice');
        $science = Subject::create(['name' => 'Science', 'code' => 'S1', 'is_active' => true]);
        foreach ([$this->maths, $this->english, $science] as $subject) {
            $this->assign($a, $subject);
        }
        $this->check($a, $this->maths, $this->days(1));
        $this->check($a, $this->maths, $this->days(5));
        $this->check($a, $this->english, $this->days(30));

        $service = app(NotebookCheckService::class);
        $report = $service->coverage([], 14);
        $bySubject = collect($report['gaps'])->keyBy('subject');
        $this->assertSame('ok', $bySubject['Maths']['status']);
        $this->assertSame(1, $bySubject['Maths']['days_since']);
        $this->assertSame(2, $bySubject['Maths']['checks']);
        $this->assertSame('stale', $bySubject['English']['status']);
        $this->assertSame(30, $bySubject['English']['days_since']);
        $this->assertSame('never', $bySubject['Science']['status']);
        $this->assertNull($bySubject['Science']['last_check_date']);
        $this->assertSame(['Alice'], $bySubject['Science']['teachers']);
        // The neglected come first: never, then the longest overdue, then the up-to-date.
        $this->assertSame(['Science', 'English', 'Maths'], array_column($report['gaps'], 'subject'));
        $this->assertSame(['never' => 1, 'stale' => 1, 'ok' => 1], ['never' => $report['summary']['never'], 'stale' => $report['summary']['stale'], 'ok' => $report['summary']['ok']]);

        // The threshold is configurable.
        $this->assertSame('ok', collect($service->coverage([], 40)['gaps'])->keyBy('subject')['English']['status']);
        $this->assertSame('ok', collect($service->coverage([], 1)['gaps'])->keyBy('subject')['Maths']['status']);   // 1 day ago is still "within 1 day"

        // A trashed check does not count as a check.
        NotebookCheck::where('subject_id', $this->maths->id)->get()->each->delete();
        $this->assertSame('never', collect($service->coverage([], 14)['gaps'])->keyBy('subject')['Maths']['status']);
        NotebookCheck::onlyTrashed()->restore();

        // On screen: highlighted rows, the summary, both tabs, the exports and the printable page.
        $page = $this->get(route('homework.notebook.report'));
        $page->assertOk()->assertSee('class="nb-gap-never"', false)->assertSee('class="nb-gap-stale"', false)->assertSee('Science')->assertSee('English')
            ->assertViewHas('coverage', fn ($c) => $c['summary']['never'] === 1 && $c['summary']['stale'] === 1);
        $this->get(route('homework.notebook.report', ['days' => 40]))->assertOk()->assertDontSee('class="nb-gap-stale"', false)->assertSee('class="nb-gap-never"', false);
        $this->get(route('homework.notebook.report', ['only_gaps' => 1]))->assertOk()->assertViewHas('rows', fn ($p) => $p->total() === 2);
        $this->get(route('homework.notebook.report', ['view' => 'teachers']))->assertOk()->assertSee('Alice')
            ->assertViewHas('rows', fn ($p) => $p->total() === 1 && $p[0]['checks'] === 3);
        $this->get(route('homework.notebook.report', ['view' => 'teachers', 'from' => $this->days(10), 'to' => $this->days(0)]))->assertOk()
            ->assertViewHas('rows', fn ($p) => $p[0]['checks'] === 2);

        $csv = $this->get(route('homework.notebook.report.export', ['format' => 'csv', 'days' => 14]));
        $csv->assertOk();
        $this->assertStringContainsString('Science', $csv->streamedContent());
        $this->get(route('homework.notebook.report.export', ['format' => 'csv', 'view' => 'teachers']))->assertOk();
        $this->get(route('homework.notebook.report.export', ['format' => 'excel']))->assertOk();
        $this->get(route('homework.notebook.report.export', ['format' => 'pdf']))->assertOk();
        $this->get(route('homework.notebook.report.export', ['format' => 'nope']))->assertNotFound();

        $this->get(route('homework.notebook.report.print'))->assertOk()->assertSee('Science')->assertSee('Maths');
        $pdf = $this->get(route('homework.notebook.report.print', ['pdf' => 1]));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
    }

    public function test_a_teacher_sees_only_their_own_figures_in_the_report(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        [, $b] = $this->teacher('Bella');
        $this->assign($a, $this->maths);
        $this->assign($b, $this->english);
        $this->check($a, $this->maths, $this->days(1));
        $this->check($b, $this->english, $this->days(2));

        $this->actingAs($alice);
        // Passing somebody else's staff id changes nothing.
        $this->get(route('homework.notebook.report', ['staff_id' => $b->id, 'view' => 'teachers']))->assertOk()
            ->assertViewHas('coverage', fn ($c) => count($c['teachers']) === 1 && $c['teachers'][0]['name'] === 'Alice' && count($c['gaps']) === 1 && $c['gaps'][0]['subject'] === 'Maths');
    }

    // ----------------------------------------------- the teacher-profile API

    public function test_the_teacher_summary_api(): void
    {
        [, $a] = $this->teacher('Alice');
        [, $b] = $this->teacher('Bella');
        $this->check($a, $this->maths, $this->days(1), 'classwork', 3, 4);
        $this->check($a, $this->maths, $this->days(2), 'homework', 2, 4);
        $this->check($a, $this->english, $this->days(20), 'classwork', 4, 4);
        $this->check($b, $this->english, $this->days(1));

        $this->assertSame([$this->days(1), $this->days(2), $this->days(20)], NotebookCheck::by($a->id)->orderByDesc('check_date')->get()->map(fn ($c) => $c->check_date->toDateString())->all());
        $this->assertSame(2, NotebookCheck::by($a->id)->between($this->days(5), null)->count());
        $this->assertSame(1, NotebookCheck::by($a->id)->between(null, $this->days(10))->count());
        $this->assertSame(1, NotebookCheck::by($a->id)->between($this->days(2), $this->days(2))->count());

        $s = app(NotebookCheckService::class)->summaryFor($a->id);
        $this->assertSame(3, $s['total']);
        $this->assertSame(1, $s['classes']);
        $this->assertSame(1, $s['class_sections']);
        $this->assertSame(9, $s['students_checked']);
        $this->assertSame($this->days(1), $s['last_check_date']);
        $this->assertCount(1, $s['per_class']);
        $this->assertSame(3, $s['per_class'][0]['checks']);
        $this->assertSame('Test Class', $s['per_class'][0]['class_name']);
        $this->assertSame(3, $s['per_class'][0]['sections'][0]['checks']);
        $this->assertCount(3, $s['recent']);
        $this->assertSame($this->days(1), $s['recent'][0]->check_date->toDateString());
        $this->assertTrue($s['recent'][0]->relationLoaded('schoolClass'));

        $limited = app(NotebookCheckService::class)->summaryFor($a->id, $this->days(5), null, 1);
        $this->assertSame(2, $limited['total']);
        $this->assertCount(1, $limited['recent']);

        $none = app(NotebookCheckService::class)->summaryFor(999999);
        $this->assertSame(0, $none['total']);
        $this->assertNull($none['last_check_date']);
        $this->assertCount(0, $none['recent']);
    }

    // ------------------------------------------------------------------ pages

    public function test_every_page_renders_for_an_admin_and_a_teacher(): void
    {
        [$alice, $a] = $this->teacher('Alice');
        $this->assign($a, $this->maths);
        [$s1, $s2] = $this->admit(2);
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['mode' => 'detail', 'status' => [$s1 => 'checked', $s2 => 'incomplete']]));
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['kind' => 'lab', 'checked_count' => 1]));
        $detail = NotebookCheck::where('kind', 'classwork')->firstOrFail();
        $quick = NotebookCheck::where('kind', 'lab')->firstOrFail();
        $selected = $this->placement + ['subject_id' => $this->maths->id, 'teacher_id' => $a->id];

        $urls = [
            route('homework.notebook.index'), route('homework.notebook.index', ['trashed' => 1]),
            route('homework.notebook.create'), route('homework.notebook.create', $selected),
            route('homework.notebook.show', $detail), route('homework.notebook.show', $quick),
            route('homework.notebook.edit', $detail), route('homework.notebook.edit', $quick),
            route('homework.notebook.report'), route('homework.notebook.report', ['view' => 'teachers']),
            route('homework.notebook.report.print'),
        ];

        foreach ([$this->admin, $alice] as $user) {
            $this->actingAs($user);
            foreach ($urls as $url) {
                $this->get($url)->assertOk();
            }
        }

        // The record screen shows the roster with a status select per student.
        $this->actingAs($this->admin);
        $this->get(route('homework.notebook.create', $selected))->assertOk()
            ->assertSee('Pupil1')->assertSee('Pupil2')->assertSee('name="status['.$s1.']"', false);
        $this->get(route('homework.notebook.edit', $detail))->assertOk()->assertSee('Pupil1');
    }

    public function test_a_sixty_student_check_page_does_not_query_per_student(): void
    {
        [, $a] = $this->teacher('Alice');
        $this->assign($a, $this->maths);
        $this->admit(3);
        $selected = $this->placement + ['subject_id' => $this->maths->id, 'teacher_id' => $a->id];

        $this->get(route('homework.notebook.create', $selected))->assertOk();   // warm the permission / settings caches
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('homework.notebook.create', $selected))->assertOk();
        $small = count(DB::getQueryLog());

        $this->admit(57);
        $this->get(route('homework.notebook.create', $selected))->assertOk();   // admitting students resets the permission cache
        DB::flushQueryLog();
        $this->get(route('homework.notebook.create', $selected))->assertOk()->assertViewHas('roster', fn ($r) => $r->count() === 60);
        $large = count(DB::getQueryLog());

        $this->assertSame($small, $large, "60 students ran {$large} queries against {$small} for 3: the page queries per student.");

        // Saving 60 rows is a handful of statements, not one per student.
        $ids = DB::table('students')->pluck('id')->all();
        DB::flushQueryLog();
        $this->post(route('homework.notebook.store'), $this->quick($a, $this->maths, ['mode' => 'detail', 'status' => array_fill_keys($ids, 'checked')]))->assertSessionHasNoErrors();
        $this->assertLessThan(40, count(DB::getQueryLog()));
        $this->assertSame(60, NotebookCheck::firstOrFail()->checked_count);
        $this->assertSame(60, NotebookCheckStudent::count());

        // The list does not query per row either.
        foreach (range(1, 15) as $i) {
            $this->check($a, $this->maths, $this->days($i + 1), 'lab');
        }
        $this->get(route('homework.notebook.index'))->assertOk();   // warm up
        DB::flushQueryLog();
        $this->get(route('homework.notebook.index'))->assertOk();
        $before = array_column(DB::getQueryLog(), 'query');
        foreach (range(16, 30) as $i) {
            $this->check($a, $this->english, $this->days($i + 1), 'lab');
        }
        $this->get(route('homework.notebook.index'))->assertOk();   // warm up again: creating rows touches caches
        DB::flushQueryLog();
        $this->get(route('homework.notebook.index'))->assertOk();
        $after = array_column(DB::getQueryLog(), 'query');
        $this->assertSame(count($before), count($after), 'The list queries per row: '.json_encode(array_values(array_diff($after, $before))));
    }
}
