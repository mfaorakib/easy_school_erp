<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentMeeting;
use Modules\AcademicCore\Services\StudentCareService;
use Modules\AcademicCore\Tests\Support\CareFixtures;
use Tests\TestCase;

/**
 * A confidential counselling note is invisible - not masked - to anyone without studentcare.confidential:
 * list, trash, detail, edit, export, counts, the student summary and the profile partial.
 */
class CareConfidentialTest extends TestCase
{
    use CareFixtures, RefreshDatabase;

    private const SECRET = 'ZZ-SECRET-COUNSELLING-TEXT';

    private Student $student;

    private StudentMeeting $secret;

    private StudentMeeting $open;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->student = $this->admitStudent('Counselled Child');

        $this->secret = $this->createCare('meetings', $this->student, ['summary' => self::SECRET, 'is_confidential' => 1, 'kind' => 'counselling', 'follow_up_on' => now()->subDay()->toDateString(), 'meeting_on' => now()->subDays(3)->toDateString()]);
        $this->open = $this->createCare('meetings', $this->student, ['summary' => 'Ordinary parent meeting', 'is_confidential' => 0]);

        $this->assertTrue($this->secret->is_confidential, 'a holder of studentcare.confidential can flag a note');
    }

    /** Someone who may use student care but not read confidential notes. */
    private function ordinaryStaff(array $extra = []): void
    {
        $this->actingAsWith(array_merge(['studentcare.view', 'studentcare.create', 'studentcare.edit', 'studentcare.delete'], $extra), 'ordinary-'.uniqid());
    }

    public function test_the_list_leaves_a_confidential_note_out_for_everyone_without_the_permission(): void
    {
        $this->ordinaryStaff();

        $this->get(route('academic.care.meetings.index'))
            ->assertOk()
            ->assertViewHas('items', fn ($p) => $p->total() === 1 && $p->first()->is($this->open))
            ->assertDontSee(self::SECRET);

        // Searching for its text finds nothing either.
        $this->get(route('academic.care.meetings.index', ['q' => 'SECRET']))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
        $this->get(route('academic.care.meetings.index', ['confidential' => 1]))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1);
    }

    public function test_a_holder_of_the_confidential_permission_sees_it(): void
    {
        $this->ordinaryStaff(['studentcare.confidential']);

        $this->get(route('academic.care.meetings.index'))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 2)->assertSee(\Illuminate\Support\Str::limit(self::SECRET, 110));
        $this->get(route('academic.care.meetings.index', ['confidential' => 1]))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1 && $p->first()->is($this->secret));
        $this->get(route('academic.students.care.meetings.show', [$this->student, $this->secret]))->assertOk()->assertSee(self::SECRET);
    }

    public function test_the_detail_edit_update_delete_and_follow_up_pages_are_404_without_the_permission(): void
    {
        $this->ordinaryStaff();

        $this->get(route('academic.students.care.meetings.show', [$this->student, $this->secret]))->assertNotFound();
        $this->get(route('academic.students.care.meetings.edit', [$this->student, $this->secret]))->assertNotFound();
        $this->put(route('academic.students.care.meetings.update', [$this->student, $this->secret]), $this->carePayload('meetings', ['summary' => 'overwritten']))->assertNotFound();
        $this->delete(route('academic.students.care.meetings.destroy', [$this->student, $this->secret]))->assertNotFound();
        $this->post(route('academic.students.care.meetings.follow-up', [$this->student, $this->secret]))->assertNotFound();

        $this->assertSame(self::SECRET, $this->secret->fresh()->summary);
        $this->assertNull($this->secret->fresh()->deleted_at);

        // The ordinary one is still reachable.
        $this->get(route('academic.students.care.meetings.show', [$this->student, $this->open]))->assertOk();
    }

    public function test_the_export_leaves_it_out_without_the_permission_and_includes_it_with(): void
    {
        $this->ordinaryStaff();
        foreach (['csv', 'excel'] as $format) {
            $text = $this->exported($format);

            $this->assertStringContainsString('Ordinary parent meeting', $text);
            $this->assertStringNotContainsString(self::SECRET, $text, "$format export leaked the confidential note");
        }

        $this->ordinaryStaff(['studentcare.confidential']);
        $this->assertStringContainsString(self::SECRET, $this->exported('csv'));
    }

    private function exported(string $format): string
    {
        $response = $this->get(route('academic.care.meetings.export', $format))->assertOk();

        return $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
    }

    public function test_a_confidential_note_cannot_be_restored_or_force_deleted_or_bulk_handled_without_the_permission(): void
    {
        $this->secret->delete();
        $this->ordinaryStaff();

        $this->get(route('academic.care.meetings.index', ['trashed' => 1]))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 0);
        $this->post(route('academic.care.meetings.restore', $this->secret->id))->assertNotFound();
        $this->delete(route('academic.care.meetings.force', $this->secret->id))->assertNotFound();
        $this->post(route('academic.care.meetings.bulk'), ['action' => 'force', 'ids' => [$this->secret->id]]);

        $this->assertNotNull(StudentMeeting::withTrashed()->find($this->secret->id), 'still there');
        $this->assertSoftDeleted($this->secret);
    }

    public function test_a_user_without_the_permission_cannot_flag_a_note_confidential_and_cannot_unflag_one(): void
    {
        $this->ordinaryStaff();

        $this->post($this->storeUrl('meetings', $this->student), $this->carePayload('meetings', ['summary' => 'tries to hide', 'is_confidential' => 1]))->assertSessionHasNoErrors();
        $this->assertFalse(StudentMeeting::where('summary', 'tries to hide')->firstOrFail()->is_confidential);

        // The confidential flag is not even offered on the form.
        $this->get(route('academic.students.care.meetings.create', $this->student))->assertOk()->assertDontSee('name="is_confidential"', false);
    }

    public function test_follow_up_counts_the_summary_and_the_profile_partial_never_include_it(): void
    {
        $this->ordinaryStaff();

        $this->get(route('academic.care.meetings.index'))->assertViewHas('dueCount', 0);

        $summary = app(StudentCareService::class)->summaryFor($this->student);
        $this->assertSame(0, $summary['followups_due_count']);
        $this->assertCount(0, $summary['upcoming_followups']);

        $panel = app(StudentCareService::class)->meetingsPanel($this->student);
        $this->assertSame(1, $panel['meetingsTotal']);
        $this->assertSame(0, $panel['followUps']);

        $html = view('academic::students.profile.partials.meetings', ['student' => $this->student])->render();
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertStringContainsString('Ordinary parent meeting', $html);

        $this->get(route('academic.students.care.index', $this->student))->assertOk()->assertDontSee(self::SECRET);

        // With the permission everything is counted.
        $this->ordinaryStaff(['studentcare.confidential']);
        $this->assertSame(1, app(StudentCareService::class)->meetingsPanel($this->student)['followUps']);
        $this->get(route('academic.care.meetings.index'))->assertViewHas('dueCount', 1);
    }
}
