<?php

namespace Modules\Admission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\DocumentType;
use Modules\AcademicCore\Models\StudentDocument;
use Modules\Admission\Models\AdmissionApplication;
use Modules\Admission\Models\AdmissionApplicationDocument;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/**
 * D-1 (security): documents uploaded with a public application (birth certificate, transfer
 * certificate ...) used to sit on the PUBLIC disk, so /storage/admission/documents/<name> opened
 * for anybody. They now live on the private disk and are streamed by an authorised route that
 * needs `admission.view`. The applicant's PHOTO deliberately stays public (it becomes the
 * student's photo, which the school shows around the app and on printed cards).
 *
 * On confirm the files are handed to the student as StudentDocument rows pointing at the SAME
 * path, so both screens must read the same (private) disk.
 */
class ApplicationDocumentsArePrivateTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{class_id:int,section_id:int} */
    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        Storage::fake('public');
        $this->placement = $this->classAndSection();
    }

    private function application(): AdmissionApplication
    {
        return AdmissionApplication::create([
            'reference_no' => 'APP-'.strtoupper(Str::random(8)), 'first_name' => 'Applicant', 'status' => 'pending',
            'desired_class_id' => $this->placement['class_id'], 'academic_year_id' => AcademicYear::current()->id,
        ]);
    }

    private function document(AdmissionApplication $application, string $disk = 'local'): AdmissionApplicationDocument
    {
        $type = DocumentType::firstOrCreate(['name' => 'Birth certificate'], ['is_required' => false, 'is_active' => true]);
        $path = 'admission/documents/'.uniqid().'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 applicant birth certificate');

        return AdmissionApplicationDocument::create([
            'admission_application_id' => $application->id, 'document_type_id' => $type->id, 'file_path' => $path,
        ]);
    }

    private function url(AdmissionApplicationDocument $doc): string
    {
        return route('admission.admin.applications.documents.file', [$doc->admission_application_id, $doc->id]);
    }

    public function test_a_public_applicants_documents_go_to_the_private_disk_but_the_photo_stays_public(): void
    {
        $type = DocumentType::create(['name' => 'Birth certificate', 'is_required' => true, 'is_active' => true]);

        $this->post('/admission/apply', [
            'first_name' => 'Rafi', 'desired_class_id' => $this->placement['class_id'],
            'photo' => UploadedFile::fake()->image('face.jpg'),
            'documents' => [$type->id => UploadedFile::fake()->createWithContent('cert.pdf', '%PDF-1.4 applicant birth certificate')],
        ])->assertSessionHasNoErrors();

        $application = AdmissionApplication::firstOrFail();
        $doc = $application->documents()->firstOrFail();

        Storage::disk('local')->assertExists($doc->file_path);
        Storage::disk('public')->assertMissing($doc->file_path);
        $this->assertStringContainsString('/documents/'.$doc->id.'/file', $doc->url());

        Storage::disk('public')->assertExists($application->photo_path); // a photo, not a document

        $this->actingAsRole('super-admin');
        $this->get(route('admission.admin.applications.show', $application))->assertOk()
            ->assertSee($doc->url(), false)->assertDontSee('/storage/admission/documents', false);
    }

    public function test_a_reviewer_with_admission_view_gets_the_bytes(): void
    {
        $doc = $this->document($this->application());
        $this->actingAsRole('admin');

        $response = $this->get($this->url($doc))->assertOk();

        $this->assertSame('%PDF-1.4 applicant birth certificate', $response->streamedContent());
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('Birth certificate.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_a_logged_in_user_without_admission_view_is_forbidden_and_a_guest_goes_to_login(): void
    {
        $doc = $this->document($this->application());

        $this->actingAsRole('teacher'); // holds students.view, but not admission.view
        $this->get($this->url($doc))->assertForbidden();

        auth()->logout();
        $this->get($this->url($doc))->assertRedirect('/login');
    }

    public function test_a_document_id_under_the_wrong_application_is_a_404(): void
    {
        $doc = $this->document($this->application());
        $other = $this->application();
        $this->actingAsRole('super-admin');

        $this->get(route('admission.admin.applications.documents.file', [$other->id, $doc->id]))->assertNotFound();
    }

    public function test_a_file_not_yet_moved_off_the_public_disk_is_still_served(): void
    {
        $doc = $this->document($this->application(), 'public');
        $this->actingAsRole('super-admin');

        $this->get($this->url($doc))->assertOk();
    }

    public function test_confirming_hands_the_same_private_file_to_the_student_and_deleting_one_copy_keeps_the_other(): void
    {
        $application = $this->application();
        $doc = $this->document($application);
        $this->actingAsRole('super-admin');

        $this->post(route('admission.admin.applications.confirm', $application), ['section_id' => $this->placement['section_id']])
            ->assertSessionHasNoErrors();

        $studentDoc = StudentDocument::firstOrFail();
        $this->assertSame($doc->file_path, $studentDoc->file_path);

        // The student's screen streams it from the same private disk.
        $this->get($studentDoc->url())->assertOk();

        // Forever-deleting the student's copy must not pull the file out from under the application.
        $studentDoc->delete();
        $this->delete(route('academic.student-documents.force', $studentDoc->id))->assertSessionHas('status');
        Storage::disk('local')->assertExists($doc->file_path);
        $this->get($this->url($doc))->assertOk();
    }

    public function test_forever_deleting_a_pending_application_removes_its_files_from_both_disks(): void
    {
        $application = $this->application();
        $private = $this->document($application);
        $legacy = $this->document($application, 'public');
        $this->actingAsRole('super-admin');
        $application->delete();

        $this->delete(route('admission.admin.applications.force', $application->id))->assertSessionHas('status');

        Storage::disk('local')->assertMissing($private->file_path);
        Storage::disk('public')->assertMissing($legacy->file_path);
    }

    public function test_the_data_migration_moves_public_documents_to_the_private_disk(): void
    {
        $doc = $this->document($this->application(), 'public');

        $migration = require base_path('Modules/Admission/database/migrations/2026_12_01_910003_move_admission_documents_to_private_disk.php');
        $migration->up();

        Storage::disk('local')->assertExists($doc->file_path);
        Storage::disk('public')->assertMissing($doc->file_path);

        $migration->up(); // safe to run again
        Storage::disk('local')->assertExists($doc->file_path);

        $migration->down();
        Storage::disk('public')->assertExists($doc->file_path);
        Storage::disk('local')->assertMissing($doc->file_path);
    }
}
