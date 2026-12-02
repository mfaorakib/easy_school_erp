<?php

namespace Modules\Behaviour\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;
use Modules\Behaviour\Tests\Concerns\AssertsTrashContract;
use Tests\TestCase;

/** Soft delete + trash for Behaviour types and records, plus QA M-11 (create page) and BH-1 (report filters + export). */
class BehaviourTrashTest extends TestCase
{
    use AssertsTrashContract, RefreshDatabase;

    private BehaviourType $good;

    private BehaviourType $bad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->good = BehaviourType::create(['title' => 'Helpful', 'point' => 5, 'is_active' => true]);
        $this->bad = BehaviourType::create(['title' => 'Late', 'point' => -2, 'is_active' => true]);
    }

    private function student(string $name, ?array $placement = null): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + ($placement ?? $this->classAndSection()));
    }

    private function record(string $label, ?BehaviourType $type = null, ?Student $student = null, string $date = 'today'): BehaviourRecord
    {
        $type ??= $this->good;

        return BehaviourRecord::create([
            'student_id' => ($student ?? $this->student($label))->id,
            'behaviour_type_id' => $type->id,
            'incident_date' => date('Y-m-d', strtotime($date)),
            'points' => $type->point,
        ]);
    }

    public function test_behaviour_types_follow_the_trash_contract(): void
    {
        BehaviourType::query()->forceDelete();   // the contract counts every type, so start from none
        $this->assertTrashLifecycle(fn ($n) => BehaviourType::create(['title' => $n, 'point' => 1, 'is_active' => true]), 'behaviour.types', 'types');
    }

    public function test_behaviour_records_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->record($n), 'behaviour.records', 'records');
    }

    public function test_the_lists_are_paginated_and_numbered(): void
    {
        BehaviourType::query()->forceDelete();
        $this->assertNumberedPagination(fn ($n) => BehaviourType::create(['title' => $n, 'point' => 1, 'is_active' => true]), 'behaviour.types', 'types');
    }

    public function test_the_record_list_is_paginated_and_numbered(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->record($n), 'behaviour.records', 'records');
    }

    public function test_deleting_without_permission_is_forbidden(): void
    {
        $this->assertDeleteNeedsPermission(fn ($n) => BehaviourType::create(['title' => $n, 'point' => 1, 'is_active' => true]), 'behaviour.types');
    }

    public function test_a_type_with_records_cannot_be_deleted_forever(): void
    {
        $this->record('Anyone');
        $this->good->delete();

        $this->delete(route('behaviour.types.force', $this->good->id))->assertSessionHas('error');
        $this->assertNotNull(BehaviourType::withTrashed()->find($this->good->id));
        $this->assertSame(1, BehaviourRecord::count());
    }

    public function test_a_trashed_title_still_blocks_a_duplicate(): void
    {
        $this->bad->delete();

        $this->post('/behaviour/types', ['title' => 'Late', 'point' => -1])->assertSessionHasErrors('title');
        $this->assertStringContainsString('Trash', session('errors')->first('title'));
    }

    // ---- QA M-11

    public function test_the_record_create_page_exists_and_saves(): void
    {
        $student = $this->student('Rafi');

        $this->get('/behaviour/records/create')->assertOk();

        $this->post('/behaviour/records', [
            'student_id' => $student->id, 'behaviour_type_id' => $this->good->id, 'incident_date' => date('Y-m-d'), 'comment' => 'Carried books',
        ])->assertRedirect(route('behaviour.records.index'));

        $row = BehaviourRecord::firstOrFail();
        $this->assertEquals(5, $row->points);
        $this->get(route('behaviour.records.show', $row))->assertOk()->assertSee('Rafi');
    }

    public function test_a_future_date_is_still_refused(): void
    {
        $student = $this->student('Rafi');

        $this->post('/behaviour/records', [
            'student_id' => $student->id, 'behaviour_type_id' => $this->good->id, 'incident_date' => date('Y-m-d', strtotime('+3 days')),
        ])->assertSessionHasErrors('incident_date');
    }

    public function test_editing_a_record_resnapshots_points_only_when_the_type_changes(): void
    {
        $row = $this->record('Rafi');
        $this->get(route('behaviour.records.edit', $row))->assertOk();

        $this->put(route('behaviour.records.update', $row), [
            'student_id' => $row->student_id, 'behaviour_type_id' => $this->good->id, 'incident_date' => date('Y-m-d'), 'comment' => 'edited',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(5, $row->fresh()->points);

        // The type's own points change later: an unchanged record keeps what was snapshotted.
        $this->good->update(['point' => 9]);
        $this->put(route('behaviour.records.update', $row), [
            'student_id' => $row->student_id, 'behaviour_type_id' => $this->good->id, 'incident_date' => date('Y-m-d'),
        ]);
        $this->assertEquals(5, $row->fresh()->points);

        $this->put(route('behaviour.records.update', $row), [
            'student_id' => $row->student_id, 'behaviour_type_id' => $this->bad->id, 'incident_date' => date('Y-m-d'),
        ]);
        $this->assertEquals(-2, $row->fresh()->points);
    }

    // ---- QA BH-1: the report has filters and an export

    public function test_the_report_can_be_filtered_by_student_class_type_and_date(): void
    {
        $other = SchoolClass::create(['name' => 'Class Two', 'is_active' => true]);
        $section = Section::firstOrCreate(['name' => 'A'], ['is_active' => true]);
        $first = $this->student('Alamgir');
        $second = $this->student('Babul', ['class_id' => $other->id, 'section_id' => $section->id]);
        $this->record('x', $this->good, $first, 'today');
        $this->record('x', $this->bad, $first, '-40 days');
        $this->record('x', $this->bad, $second, 'today');

        $report = fn (array $q = []) => $this->get(route('behaviour.report.index', $q))->assertOk();

        $report()->assertSee('Alamgir')->assertSee('Babul');
        $report(['q' => 'Alam'])->assertSee('Alamgir')->assertDontSee('Babul');
        $report(['class_id' => $other->id])->assertSee('Babul')->assertDontSee('Alamgir');
        $report(['behaviour_type_id' => $this->bad->id, 'from' => date('Y-m-d', strtotime('-5 days'))])
            ->assertSee('Babul')->assertDontSee('Alamgir');

        $this->get(route('behaviour.report.index'))->assertViewHas('totals', function ($p) {
            $a = $p->first(fn ($r) => $r->student->first_name === 'Alamgir');

            return $p->total() === 2 && (float) $a->total === 3.0 && (float) $a->gained === 5.0 && (float) $a->lost === -2.0 && (int) $a->cnt === 2;
        });
    }

    public function test_the_report_exports_what_the_filters_show(): void
    {
        $first = $this->student('Alamgir');
        $second = $this->student('Babul');
        $this->record('x', $this->good, $first);
        $this->record('x', $this->bad, $second);

        $csv = $this->get(route('behaviour.report.export', ['format' => 'csv', 'q' => 'Alam']))->assertOk();
        $body = $csv->streamedContent();

        $this->assertStringContainsString('Alamgir', $body);
        $this->assertStringNotContainsString('Babul', $body);
        $this->assertStringContainsString('Total Points', $body);

        $this->get(route('behaviour.report.export', ['format' => 'excel']))->assertOk();
        $this->get(route('behaviour.report.export', ['format' => 'exe']))->assertNotFound();
    }

    public function test_a_hand_edited_report_query_string_does_not_break_the_page(): void
    {
        $this->get('/behaviour/report?class_id[]=1&from=garbage&to[]=x&behaviour_type_id=abc')->assertOk();
    }
}
