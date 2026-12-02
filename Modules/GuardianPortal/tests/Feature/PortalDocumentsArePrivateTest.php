<?php

namespace Modules\GuardianPortal\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentDocument;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Tests\TestCase;

/**
 * D-1 (security): the portal's "documents" page used to link /storage/students/documents/<name>,
 * which opened for anybody. The files now sit on the private disk and the portal streams them
 * only to the child's own guardian, or the student themself.
 */
class PortalDocumentsArePrivateTest extends TestCase
{
    use RefreshDatabase;

    private Student $mine;

    private Student $other;

    private User $guardian;

    private User $studentUser;

    private User $strangerGuardian;

    private User $otherStudentUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        Storage::fake('public');

        $placement = $this->classAndSection();
        $admit = app(StudentAdmissionService::class);
        $this->mine = $admit->admit(['first_name' => 'Mine', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $placement)->fresh();
        $this->other = $admit->admit(['first_name' => 'Other', 'guardian_name' => 'Aunt', 'guardian_mobile' => '01711000020'] + $placement)->fresh();

        $this->guardian = $this->mine->guardian->user;
        $this->studentUser = $this->mine->user;
        $this->strangerGuardian = $this->other->guardian->user;
        $this->otherStudentUser = $this->other->user;
    }

    private function document(Student $student): StudentDocument
    {
        $path = 'students/documents/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 transfer certificate');

        return StudentDocument::create(['student_id' => $student->id, 'title' => 'Transfer certificate', 'file_path' => $path]);
    }

    private function url(Student $student, StudentDocument $doc): string
    {
        return route('portal.children.documents.file', [$student->id, $doc->id]);
    }

    public function test_the_childs_guardian_and_the_student_themself_get_the_file(): void
    {
        $doc = $this->document($this->mine);

        foreach ([$this->guardian, $this->studentUser] as $who) {
            $response = $this->actingAs($who)->get($this->url($this->mine, $doc))->assertOk();
            $this->assertSame('%PDF-1.4 transfer certificate', $response->streamedContent());
        }
    }

    public function test_the_documents_page_links_the_authorised_route_not_a_storage_url(): void
    {
        $doc = $this->document($this->mine);

        $this->actingAs($this->guardian)->get(route('portal.children.documents', $this->mine->id))->assertOk()
            ->assertSee($this->url($this->mine, $doc), false)
            ->assertDontSee('/storage/students/', false);
    }

    public function test_another_familys_guardian_or_student_cannot_get_the_file(): void
    {
        $doc = $this->document($this->mine);

        foreach ([$this->strangerGuardian, $this->otherStudentUser] as $stranger) {
            $this->actingAs($stranger)->get($this->url($this->mine, $doc))->assertForbidden();
        }
    }

    public function test_a_document_of_another_child_cannot_be_reached_through_my_childs_url(): void
    {
        $theirs = $this->document($this->other);

        // I own $mine, but the document id belongs to $other.
        $this->actingAs($this->guardian)->get($this->url($this->mine, $theirs))->assertNotFound();
        // ... and the direct route to their child is closed to me.
        $this->actingAs($this->guardian)->get($this->url($this->other, $theirs))->assertForbidden();
    }

    public function test_staff_are_not_let_in_through_the_portal_and_guests_go_to_login(): void
    {
        $doc = $this->document($this->mine);

        $this->actingAsRole('admin');
        $this->get($this->url($this->mine, $doc))->assertForbidden();

        auth()->logout();
        $this->get($this->url($this->mine, $doc))->assertRedirect('/login');
    }

    public function test_a_document_in_the_trash_is_not_served(): void
    {
        $doc = $this->document($this->mine);
        $doc->delete();

        $this->actingAs($this->guardian)->get($this->url($this->mine, $doc))->assertNotFound();
    }
}
