<?php

namespace Modules\DownloadCenter\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\DownloadCenter\Models\DownloadContent;
use Tests\TestCase;

/**
 * D-1 (security): uploads used to sit on the PUBLIC disk, so /storage/downloads/<name> opened
 * for anybody - no login, any audience, before the publish date. They now live on the private
 * disk and are streamed by an authorised route.
 *
 * D-2: students and parents could not see Download Center content at all.
 */
class DownloadFilesAreAuthorisedTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $studentUser;

    private User $guardianUser;

    private User $strangerGuardian;

    private int $classA;

    private int $classB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        Storage::fake('public');

        $placement = $this->classAndSection();
        $this->classA = $placement['class_id'];
        $this->classB = SchoolClass::create(['name' => 'Class B', 'is_active' => true])->id;

        $admit = app(StudentAdmissionService::class);
        $mine = $admit->admit(['first_name' => 'Mine', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $placement);
        $other = $admit->admit(['first_name' => 'Other', 'guardian_name' => 'Aunt', 'guardian_mobile' => '01711000020', 'class_id' => $this->classB, 'section_id' => $placement['section_id']]);

        $this->studentUser = $mine->fresh()->user;
        $this->guardianUser = $mine->fresh()->guardian->user;
        $this->strangerGuardian = $other->fresh()->guardian->user;

        $this->admin = $this->actingAsRole('super-admin');
    }

    /** A stored file with a row pointing at it. */
    private function content(array $attrs = []): DownloadContent
    {
        $path = 'downloads/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 secret syllabus');

        return DownloadContent::create($attrs + [
            'title' => 'Syllabus', 'file_path' => $path, 'is_published' => true, 'audiences' => ['all'], 'uploaded_by' => $this->admin->id,
        ]);
    }

    public function test_an_upload_is_stored_on_the_private_disk_never_the_public_one(): void
    {
        $this->post('/downloadcenter/contents', [
            'title' => 'Paper', 'file' => UploadedFile::fake()->create('paper.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $content = DownloadContent::firstOrFail();

        Storage::disk('local')->assertExists($content->file_path);
        Storage::disk('public')->assertMissing($content->file_path);
        $this->assertStringContainsString('/downloadcenter/files/', $content->link());
        $this->assertStringNotContainsString('/storage/', $content->link());
    }

    public function test_a_guest_cannot_fetch_a_file(): void
    {
        $content = $this->content();
        auth()->logout();

        $this->get(route('downloadcenter.files.show', $content))->assertRedirect();
    }

    public function test_an_allowed_user_is_streamed_the_file(): void
    {
        $content = $this->content(['title' => 'Maths syllabus']);

        $this->actingAs($this->studentUser)
            ->get(route('downloadcenter.files.show', $content))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_audience_is_enforced_on_the_file_not_just_on_the_link(): void
    {
        $teachersOnly = $this->content(['audiences' => ['teacher']]);

        $this->actingAs($this->studentUser)->get(route('downloadcenter.files.show', $teachersOnly))->assertNotFound();
        $this->actingAs($this->guardianUser)->get(route('downloadcenter.files.show', $teachersOnly))->assertNotFound();

        $this->actingAsRole('teacher');
        $this->get(route('downloadcenter.files.show', $teachersOnly))->assertOk();
    }

    public function test_a_future_publish_date_or_a_draft_is_hidden_from_readers_but_not_from_managers(): void
    {
        $future = $this->content(['publish_date' => now()->addWeek()->toDateString()]);
        $draft = $this->content(['is_published' => false]);

        foreach ([$future, $draft] as $content) {
            $this->actingAs($this->studentUser)->get(route('downloadcenter.files.show', $content))->assertNotFound();
            $this->actingAs($this->admin)->get(route('downloadcenter.files.show', $content))->assertOk();
        }
    }

    public function test_a_file_aimed_at_one_class_is_not_open_to_another_class(): void
    {
        $forClassA = $this->content(['class_id' => $this->classA]);
        $forClassB = $this->content(['class_id' => $this->classB]);

        $this->actingAs($this->studentUser);
        $this->get(route('downloadcenter.files.show', $forClassA))->assertOk();
        $this->get(route('downloadcenter.files.show', $forClassB))->assertNotFound();

        $this->actingAs($this->strangerGuardian);
        $this->get(route('downloadcenter.files.show', $forClassA))->assertNotFound();
        $this->get(route('downloadcenter.files.show', $forClassB))->assertOk();
    }

    public function test_an_upload_the_migration_has_not_moved_yet_is_still_reachable(): void
    {
        $path = 'downloads/legacy.pdf';
        Storage::disk('public')->put($path, '%PDF legacy');
        $content = DownloadContent::create(['title' => 'Old paper', 'file_path' => $path, 'is_published' => true, 'audiences' => ['all']]);

        $this->actingAs($this->studentUser)->get(route('downloadcenter.files.show', $content))->assertOk();
    }

    public function test_the_data_migration_moves_public_files_to_the_private_disk(): void
    {
        $path = 'downloads/moveme.pdf';
        Storage::disk('public')->put($path, 'bytes');
        DownloadContent::create(['title' => 'Move me', 'file_path' => $path, 'is_published' => true]);

        $migration = require base_path('Modules/DownloadCenter/database/migrations/2026_12_01_900001_move_download_files_to_private_disk.php');
        $migration->up();

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('bytes', Storage::disk('local')->get($path));

        $migration->up(); // running it again changes nothing
        Storage::disk('local')->assertExists($path);
    }

    /** D-2 */
    public function test_students_and_parents_can_open_the_download_center_and_see_only_their_content(): void
    {
        $this->content(['title' => 'For everyone']);
        $this->content(['title' => 'Class A paper', 'class_id' => $this->classA, 'audiences' => ['student', 'parent']]);
        $this->content(['title' => 'Class B paper', 'class_id' => $this->classB, 'audiences' => ['student', 'parent']]);
        $this->content(['title' => 'Staff memo', 'audiences' => ['teacher', 'admin']]);
        $this->content(['title' => 'Next month', 'publish_date' => now()->addMonth()->toDateString()]);

        foreach ([$this->studentUser, $this->guardianUser] as $reader) {
            $this->actingAs($reader)->get(route('downloadcenter.center.index'))
                ->assertOk()
                ->assertSee('For everyone')
                ->assertSee('Class A paper')
                ->assertDontSee('Class B paper')
                ->assertDontSee('Staff memo')
                ->assertDontSee('Next month');
        }

        $this->actingAs($this->strangerGuardian)->get(route('downloadcenter.center.index'))
            ->assertOk()->assertSee('Class B paper')->assertDontSee('Class A paper');
    }

    public function test_someone_with_no_part_in_the_school_cannot_open_the_center(): void
    {
        $this->actingAsRole('driver'); // no download_center.view, and not a student or parent

        $this->get(route('downloadcenter.center.index'))->assertForbidden();
    }

    public function test_a_student_cannot_reach_the_manage_screens(): void
    {
        $this->actingAs($this->studentUser);

        $this->get(route('downloadcenter.contents.index'))->assertForbidden();
        $this->get(route('downloadcenter.types.index'))->assertForbidden();
    }

    public function test_forever_deleting_an_entry_removes_its_file(): void
    {
        $content = $this->content();
        $path = $content->file_path;

        $content->delete();
        $this->delete(route('downloadcenter.contents.force', $content->id))->assertSessionHas('status');

        Storage::disk('local')->assertMissing($path);
        $this->assertNull(DownloadContent::withTrashed()->find($content->id));
    }
}
