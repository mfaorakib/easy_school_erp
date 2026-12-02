<?php

namespace Modules\Accounting\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Models\AccountTransaction;
use Tests\TestCase;

/**
 * D-1 (security): a voucher / receipt scan attached to a ledger entry used to sit on the PUBLIC
 * disk, so /storage/accounting/<name> opened for anybody - no login, no `accounting.view`. It now
 * lives on the private disk and is streamed by an authorised route.
 */
class TransactionAttachmentsArePrivateTest extends TestCase
{
    use RefreshDatabase;

    private AccountHead $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        Storage::fake('public');
        $this->head = AccountHead::create(['name' => 'Repairs', 'type' => 'expense', 'is_active' => true]);
    }

    private function transaction(string $disk = 'local'): AccountTransaction
    {
        $path = 'accounting/'.uniqid().'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 repair voucher');

        return AccountTransaction::create([
            'type' => 'expense', 'account_head_id' => $this->head->id, 'title' => 'Roof repair', 'amount' => 50,
            'transaction_date' => now()->toDateString(), 'payment_method' => 'cash', 'attachment_path' => $path,
        ]);
    }

    public function test_an_attachment_is_stored_on_the_private_disk_never_the_public_one(): void
    {
        $this->actingAsRole('super-admin');

        $this->post(route('accounting.transactions.store'), [
            'type' => 'expense', 'account_head_id' => $this->head->id, 'title' => 'Roof repair', 'amount' => '50.00',
            'transaction_date' => now()->toDateString(), 'payment_method' => 'cash',
            'attachment' => UploadedFile::fake()->createWithContent('voucher.pdf', '%PDF-1.4 repair voucher'),
        ])->assertSessionHasNoErrors();

        $transaction = AccountTransaction::firstOrFail();
        Storage::disk('local')->assertExists($transaction->attachment_path);
        Storage::disk('public')->assertMissing($transaction->attachment_path);

        $this->get(route('accounting.transactions.show', $transaction))->assertOk()
            ->assertSee($transaction->attachmentUrl(), false)->assertDontSee('/storage/accounting/', false);
        $this->get(route('accounting.transactions.edit', $transaction))->assertOk()
            ->assertSee($transaction->attachmentUrl(), false)->assertDontSee('/storage/accounting/', false);
    }

    public function test_someone_with_accounting_view_gets_the_bytes(): void
    {
        $transaction = $this->transaction();
        $this->actingAsRole('accountant');

        $response = $this->get(route('accounting.transactions.attachment', $transaction))->assertOk();

        $this->assertSame('%PDF-1.4 repair voucher', $response->streamedContent());
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('Roof repair.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_a_logged_in_user_without_accounting_view_is_forbidden_and_a_guest_goes_to_login(): void
    {
        $transaction = $this->transaction();

        $this->actingAsRole('teacher');
        $this->get(route('accounting.transactions.attachment', $transaction))->assertForbidden();

        auth()->logout();
        $this->get(route('accounting.transactions.attachment', $transaction))->assertRedirect('/login');
    }

    public function test_a_file_not_yet_moved_off_the_public_disk_is_still_served_and_a_missing_one_is_a_404(): void
    {
        $legacy = $this->transaction('public');
        $gone = $this->transaction();
        Storage::disk('local')->delete($gone->attachment_path);
        $this->actingAsRole('accountant');

        $this->get(route('accounting.transactions.attachment', $legacy))->assertOk();
        $this->get(route('accounting.transactions.attachment', $gone))->assertNotFound();
    }

    public function test_deleting_a_transaction_for_good_removes_the_file_from_both_disks(): void
    {
        $private = $this->transaction();
        $legacy = $this->transaction('public');
        $this->actingAsRole('super-admin');
        $private->delete();
        $legacy->delete();

        $this->delete(route('accounting.transactions.force', $private->id))->assertSessionHas('status');
        $this->delete(route('accounting.transactions.force', $legacy->id))->assertSessionHas('status');

        Storage::disk('local')->assertMissing($private->attachment_path);
        Storage::disk('public')->assertMissing($legacy->attachment_path);
    }

    public function test_the_data_migration_moves_public_attachments_to_the_private_disk(): void
    {
        $transaction = $this->transaction('public');

        $migration = require base_path('Modules/Accounting/database/migrations/2026_12_01_910005_move_accounting_attachments_to_private_disk.php');
        $migration->up();

        Storage::disk('local')->assertExists($transaction->attachment_path);
        Storage::disk('public')->assertMissing($transaction->attachment_path);

        $migration->up(); // safe to run again
        Storage::disk('local')->assertExists($transaction->attachment_path);

        $migration->down();
        Storage::disk('public')->assertExists($transaction->attachment_path);
        Storage::disk('local')->assertMissing($transaction->attachment_path);
    }
}
