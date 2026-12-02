<?php

namespace Modules\FrontOffice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\FrontOffice\Models\Complaint;
use Modules\FrontOffice\Models\PostalRecord;
use Tests\TestCase;

/**
 * D-1 (security): complaint and postal attachments (scanned letters, evidence) used to sit on the
 * PUBLIC disk, so /storage/frontoffice/<name> opened for anybody - no login, no `front_office.view`.
 * They now live on the private disk and are streamed by authorised routes.
 */
class FrontOfficeAttachmentsArePrivateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function complaint(string $disk = 'local'): Complaint
    {
        $path = 'frontoffice/'.uniqid().'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 complaint evidence');

        return Complaint::create([
            'complainant_name' => 'Rina Akter', 'complaint_date' => now()->toDateString(), 'status' => 'open', 'attachment_path' => $path,
        ]);
    }

    private function postal(string $disk = 'local'): PostalRecord
    {
        $path = 'frontoffice/'.uniqid().'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 board letter');

        return PostalRecord::create([
            'type' => 'receive', 'title' => 'Board letter', 'postal_date' => now()->toDateString(), 'attachment_path' => $path,
        ]);
    }

    public function test_attachments_are_stored_on_the_private_disk_never_the_public_one(): void
    {
        $this->actingAsRole('super-admin');

        $this->post(route('frontoffice.complaints.store'), [
            'complainant_name' => 'Rina Akter', 'complaint_date' => now()->toDateString(), 'status' => 'open',
            'attachment' => UploadedFile::fake()->createWithContent('evidence.pdf', '%PDF-1.4 complaint evidence'),
        ])->assertSessionHasNoErrors();
        $this->post(route('frontoffice.postal.store'), [
            'type' => 'receive', 'title' => 'Board letter', 'postal_date' => now()->toDateString(),
            'attachment' => UploadedFile::fake()->createWithContent('letter.pdf', '%PDF-1.4 board letter'),
        ])->assertSessionHasNoErrors();

        $complaint = Complaint::firstOrFail();
        $postal = PostalRecord::firstOrFail();

        foreach ([$complaint, $postal] as $record) {
            Storage::disk('local')->assertExists($record->attachment_path);
            Storage::disk('public')->assertMissing($record->attachment_path);
        }

        // Every screen that links the file links the authorised route, not a /storage URL.
        $this->get(route('frontoffice.complaints.show', $complaint))->assertOk()->assertSee($complaint->attachmentUrl(), false)->assertDontSee('/storage/frontoffice', false);
        $this->get(route('frontoffice.complaints.edit', $complaint))->assertOk()->assertSee($complaint->attachmentUrl(), false)->assertDontSee('/storage/frontoffice', false);
        $this->get(route('frontoffice.postal.show', $postal))->assertOk()->assertSee($postal->attachmentUrl(), false)->assertDontSee('/storage/frontoffice', false);
        $this->get(route('frontoffice.postal.edit', $postal))->assertOk()->assertSee($postal->attachmentUrl(), false)->assertDontSee('/storage/frontoffice', false);
        $this->get(route('frontoffice.postal.index'))->assertOk()->assertSee($postal->attachmentUrl(), false)->assertDontSee('/storage/frontoffice', false);
    }

    public function test_someone_with_front_office_view_gets_the_bytes(): void
    {
        $complaint = $this->complaint();
        $postal = $this->postal();
        $this->actingAsRole('receptionist');

        $c = $this->get(route('frontoffice.complaints.attachment', $complaint))->assertOk();
        $this->assertSame('%PDF-1.4 complaint evidence', $c->streamedContent());
        $c->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('Rina Akter.pdf', $c->headers->get('Content-Disposition'));

        $p = $this->get(route('frontoffice.postal.attachment', $postal))->assertOk();
        $this->assertSame('%PDF-1.4 board letter', $p->streamedContent());
    }

    public function test_a_logged_in_user_without_front_office_view_is_forbidden_and_a_guest_goes_to_login(): void
    {
        $complaint = $this->complaint();
        $postal = $this->postal();

        $this->actingAsRole('teacher');
        $this->get(route('frontoffice.complaints.attachment', $complaint))->assertForbidden();
        $this->get(route('frontoffice.postal.attachment', $postal))->assertForbidden();

        auth()->logout();
        $this->get(route('frontoffice.complaints.attachment', $complaint))->assertRedirect('/login');
        $this->get(route('frontoffice.postal.attachment', $postal))->assertRedirect('/login');
    }

    public function test_a_file_not_yet_moved_off_the_public_disk_is_still_served_and_a_missing_one_is_a_404(): void
    {
        $legacy = $this->complaint('public');
        $gone = $this->postal();
        Storage::disk('local')->delete($gone->attachment_path);
        $this->actingAsRole('receptionist');

        $this->get(route('frontoffice.complaints.attachment', $legacy))->assertOk();
        $this->get(route('frontoffice.postal.attachment', $gone))->assertNotFound();
    }

    public function test_a_trashed_record_still_opens_its_file_for_someone_who_may_view(): void
    {
        $postal = $this->postal();
        $postal->delete();
        $this->actingAsRole('super-admin');

        $this->get(route('frontoffice.postal.attachment', $postal->id))->assertOk();
    }

    public function test_deleting_a_complaint_for_good_removes_the_file_from_both_disks(): void
    {
        $private = $this->complaint();
        $legacy = $this->complaint('public');
        $this->actingAsRole('super-admin');
        $private->delete();
        $legacy->delete();

        $this->delete(route('frontoffice.complaints.force', $private->id))->assertSessionHas('status');
        $this->delete(route('frontoffice.complaints.force', $legacy->id))->assertSessionHas('status');

        Storage::disk('local')->assertMissing($private->attachment_path);
        Storage::disk('public')->assertMissing($legacy->attachment_path);
    }

    public function test_the_data_migration_moves_public_attachments_to_the_private_disk(): void
    {
        $complaint = $this->complaint('public');
        $postal = $this->postal('public');

        $migration = require base_path('Modules/FrontOffice/database/migrations/2026_12_01_910004_move_front_office_attachments_to_private_disk.php');
        $migration->up();

        foreach ([$complaint, $postal] as $record) {
            Storage::disk('local')->assertExists($record->attachment_path);
            Storage::disk('public')->assertMissing($record->attachment_path);
        }

        $migration->up(); // safe to run again
        Storage::disk('local')->assertExists($complaint->attachment_path);

        $migration->down();
        Storage::disk('public')->assertExists($complaint->attachment_path);
        Storage::disk('local')->assertMissing($complaint->attachment_path);
    }
}
