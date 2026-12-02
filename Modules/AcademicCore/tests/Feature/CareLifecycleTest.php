<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Tests\Support\CareFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Create -> view -> edit -> soft delete -> Trash tab -> restore -> force delete -> bulk -> pagination ->
 * permission denied, for every student-care record type, driven through the real forms (HTTP), never seeders.
 */
class CareLifecycleTest extends TestCase
{
    use CareFixtures, RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->student = $this->admitStudent('Lifecycle Student');
    }

    public static function kinds(): array
    {
        return array_map(fn ($k) => [$k], ['visits', 'meetings', 'activities', 'contacts', 'vaccinations', 'measurements', 'pickups']);
    }

    /** An edit that changes one visible thing, so the test can tell the update landed. */
    private function edit(string $kind): array
    {
        return match ($kind) {
            'visits' => ['complaint' => 'Stomach ache'],
            'meetings' => ['summary' => 'Agreed a reading plan'],
            'activities' => ['title' => 'Chess Club'],
            'contacts' => ['name' => 'Karim Mia'],
            'vaccinations' => ['vaccine' => 'Typhoid'],
            'measurements' => ['weight_kg' => 26.5],
            'pickups' => ['reason' => 'Dentist'],
        };
    }

    private function column(string $kind): string
    {
        return array_keys($this->edit($kind))[0];
    }

    #[DataProvider('kinds')]
    public function test_a_record_is_created_viewed_edited_and_deleted_through_the_forms(string $kind): void
    {
        $record = $this->createCare($kind, $this->student);

        $this->assertSame($this->student->id, (int) $record->student_id);
        $this->assertNotNull($record->recorded_by, 'who recorded it is kept');

        $this->get(route('academic.students.care.'.$kind.'.show', [$this->student, $record]))->assertOk();

        $this->put(route('academic.students.care.'.$kind.'.update', [$this->student, $record]), $this->carePayload($kind, $this->edit($kind)))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals($this->edit($kind)[$this->column($kind)], $record->fresh()->{$this->column($kind)});

        $this->delete(route('academic.students.care.'.$kind.'.destroy', [$this->student, $record]))->assertRedirect();
        $this->assertSoftDeleted($record);
    }

    #[DataProvider('kinds')]
    public function test_delete_moves_to_the_trash_then_restore_and_force_delete(string $kind): void
    {
        $record = $this->createCare($kind, $this->student);
        $model = $this->careModels()[$kind];
        $list = fn (array $q = []) => route('academic.care.'.$kind.'.index', $q);

        $this->delete(route('academic.students.care.'.$kind.'.destroy', [$this->student, $record]));
        $this->get($list())->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
        $this->get($list(['trashed' => 1]))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1 && $p->first()->is($record));

        $this->post(route('academic.care.'.$kind.'.restore', $record->id))->assertRedirect();
        $this->assertNotSoftDeleted($record);

        // A live record can not be force deleted; a trashed one can.
        $this->delete(route('academic.care.'.$kind.'.force', $record->id))->assertSessionHas('error');
        $this->assertNotNull($model::find($record->id));

        $record->delete();
        $this->delete(route('academic.care.'.$kind.'.force', $record->id))->assertSessionHas('status');
        $this->assertNull($model::withTrashed()->find($record->id));
    }

    #[DataProvider('kinds')]
    public function test_bulk_delete_restore_and_force(string $kind): void
    {
        $a = $this->createCare($kind, $this->student);
        $b = $this->createCare($kind, $this->student);
        $model = $this->careModels()[$kind];
        $bulk = route('academic.care.'.$kind.'.bulk');

        $this->post($bulk, ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);

        $this->post($bulk, ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);

        $this->post($bulk, ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull($model::withTrashed()->find($b->id));

        $this->post($bulk, ['action' => 'delete'])->assertSessionHasErrors('ids');
    }

    #[DataProvider('kinds')]
    public function test_without_the_delete_permission_nothing_can_be_trashed_restored_or_forced(string $kind): void
    {
        $record = $this->createCare($kind, $this->student);

        // The default teacher: view + create + edit, never delete.
        $this->actingAsRole('teacher');

        $this->delete(route('academic.students.care.'.$kind.'.destroy', [$this->student, $record]))->assertForbidden();
        $this->post(route('academic.care.'.$kind.'.restore', $record->id))->assertForbidden();
        $this->delete(route('academic.care.'.$kind.'.force', $record->id))->assertForbidden();
        $this->post(route('academic.care.'.$kind.'.bulk'), ['action' => 'delete', 'ids' => [$record->id]])->assertForbidden();
    }

    #[DataProvider('kinds')]
    public function test_a_record_of_another_student_is_not_reachable_through_this_students_url(string $kind): void
    {
        $record = $this->createCare($kind, $this->student);
        $other = $this->admitStudent('Somebody Else');

        $this->get(route('academic.students.care.'.$kind.'.show', [$other, $record]))->assertNotFound();
        $this->put(route('academic.students.care.'.$kind.'.update', [$other, $record]), $this->carePayload($kind))->assertNotFound();
        $this->delete(route('academic.students.care.'.$kind.'.destroy', [$other, $record]))->assertNotFound();
    }

    public function test_the_list_is_paginated_numbered_across_pages_and_searchable(): void
    {
        foreach (range(1, 25) as $i) {
            $this->createCare('visits', $this->student, ['complaint' => sprintf('Complaint %02d', $i)]);
        }

        $this->get(route('academic.care.visits.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertViewHas('items', fn ($p) => $p->total() === 25 && $p->currentPage() === 2 && $p->perPage() === 10)
            ->assertSee('Showing 11–20 of 25');

        $this->get(route('academic.care.visits.index', ['q' => 'Complaint 07']))
            ->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1);

        // Searchable by the student's name too.
        $this->get(route('academic.care.visits.index', ['q' => 'Lifecycle']))
            ->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 25);
    }

    public function test_the_student_filter_narrows_a_global_list_to_one_student(): void
    {
        $other = $this->admitStudent('Somebody Else');
        $this->createCare('activities', $this->student);
        $this->createCare('activities', $other, ['title' => 'Chess Club']);

        $this->get(route('academic.care.activities.index', ['student_id' => $other->id]))
            ->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1 && $p->first()->title === 'Chess Club');
    }

    public function test_every_list_renders_on_an_empty_database(): void
    {
        foreach (array_keys($this->careModels()) as $kind) {
            $this->get(route('academic.care.'.$kind.'.index'))->assertOk();
            $this->get(route('academic.care.'.$kind.'.index', ['trashed' => 1]))->assertOk();
        }
    }

    public function test_activity_log_never_carries_the_sensitive_text(): void
    {
        $meeting = $this->createCare('meetings', $this->student, ['summary' => 'SECRET-SUMMARY-TEXT', 'action_items' => 'SECRET-ACTION']);
        $this->put(route('academic.students.care.meetings.update', [$this->student, $meeting]), $this->carePayload('meetings', ['summary' => 'SECRET-CHANGED-TEXT']))->assertRedirect();

        $logs = \Modules\Access\Models\ActivityLog::query()->where('subject_type', $meeting->getMorphClass())->where('subject_id', $meeting->id)->get();

        $this->assertGreaterThanOrEqual(2, $logs->count(), 'created and updated are both logged');
        $this->assertStringNotContainsString('SECRET', json_encode($logs->map->only(['description', 'properties'])->all()));
    }
}
