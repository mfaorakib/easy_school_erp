<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Models\WalletTransaction;
use Modules\Wallet\Services\WalletService;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Editing and deleting wallets / wallet transactions have their own permissions,
 * `wallet.edit` and `wallet.delete`. They used to ride on `wallet.manage`, which is (and stays)
 * the permission for posting a deposit or withdrawal.
 */
class WalletEditDeletePermissionTest extends TestCase
{
    use RefreshDatabase;

    private Wallet $wallet;

    private WalletTransaction $deposit;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        $owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->wallet = Wallet::create(['user_id' => $owner->id, 'balance' => 0, 'is_active' => true]);
        $this->deposit = app(WalletService::class)->deposit($this->wallet, 50, 'old note');
    }

    private function actingWith(array $permissions): User
    {
        $user = User::create(['name' => 'Cashier '.(++$this->seq), 'username' => 'cashier'.$this->seq, 'password' => bcrypt('x'), 'is_active' => true]);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);

        return $user;
    }

    private function emptyWallet(): Wallet
    {
        return Wallet::create(['user_id' => User::create(['name' => 'Empty', 'username' => 'empty'.(++$this->seq), 'password' => bcrypt('x'), 'is_active' => true])->id, 'balance' => 0, 'is_active' => true]);
    }

    public function test_wallet_edit_lets_a_user_change_a_note_and_a_wallets_status_but_not_delete(): void
    {
        $this->actingWith(['wallet.view', 'wallet.edit']);

        $this->get(route('wallet.transactions.edit', $this->deposit))->assertOk();
        $this->put(route('wallet.transactions.update', $this->deposit), ['note' => 'new note', 'transacted_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('new note', $this->deposit->fresh()->note);

        $this->get(route('wallet.wallets.edit', $this->wallet))->assertOk();
        $this->put(route('wallet.wallets.update', $this->wallet), ['is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($this->wallet->fresh()->is_active);

        $empty = $this->emptyWallet();
        $this->delete(route('wallet.transactions.destroy', $this->deposit))->assertForbidden();
        $this->post(route('wallet.transactions.restore', $this->deposit->id))->assertForbidden();
        $this->delete(route('wallet.transactions.force', $this->deposit->id))->assertForbidden();
        $this->post(route('wallet.transactions.bulk'), ['action' => 'delete', 'ids' => [$this->deposit->id]])->assertForbidden();
        $this->delete(route('wallet.wallets.destroy', $empty))->assertForbidden();
        $this->post(route('wallet.wallets.restore', $empty->id))->assertForbidden();
        $this->delete(route('wallet.wallets.force', $empty->id))->assertForbidden();
        $this->post(route('wallet.wallets.bulk'), ['action' => 'delete', 'ids' => [$empty->id]])->assertForbidden();

        $this->assertNotSoftDeleted($this->deposit);
        $this->assertNotSoftDeleted($empty);
    }

    public function test_wallet_delete_lets_a_user_reverse_and_delete_but_not_edit(): void
    {
        $empty = $this->emptyWallet();
        $this->actingWith(['wallet.view', 'wallet.delete']);

        $this->delete(route('wallet.transactions.destroy', $this->deposit))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($this->deposit);
        $this->post(route('wallet.transactions.restore', $this->deposit->id))->assertSessionHasNoErrors();
        $this->assertNotSoftDeleted($this->deposit);

        $this->delete(route('wallet.wallets.destroy', $empty))->assertSessionHas('status');
        $this->assertSoftDeleted($empty);
        $this->delete(route('wallet.wallets.force', $empty->id))->assertSessionHas('status');
        $this->assertNull(Wallet::withTrashed()->find($empty->id));

        $this->get(route('wallet.transactions.edit', $this->deposit))->assertForbidden();
        $this->put(route('wallet.transactions.update', $this->deposit), ['note' => 'x', 'transacted_on' => now()->toDateString()])->assertForbidden();
        $this->get(route('wallet.wallets.edit', $this->wallet))->assertForbidden();
        $this->put(route('wallet.wallets.update', $this->wallet), ['is_active' => 0])->assertForbidden();
        $this->assertSame('old note', $this->deposit->fresh()->note);
    }

    public function test_wallet_manage_alone_still_posts_but_no_longer_edits_or_deletes(): void
    {
        $this->actingWith(['wallet.view', 'wallet.manage']);

        $this->post(route('wallet.transactions.store'), [
            'wallet_id' => $this->wallet->id, 'type' => 'credit', 'amount' => 5, 'transacted_on' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, WalletTransaction::count());

        $this->get(route('wallet.transactions.edit', $this->deposit))->assertForbidden();
        $this->delete(route('wallet.transactions.destroy', $this->deposit))->assertForbidden();
        $this->get(route('wallet.wallets.edit', $this->wallet))->assertForbidden();
        $this->delete(route('wallet.wallets.destroy', $this->emptyWallet()))->assertForbidden();
    }

    public function test_the_buttons_follow_the_permissions(): void
    {
        $edit = route('wallet.transactions.edit', $this->deposit);
        $delete = 'action="'.route('wallet.transactions.destroy', $this->deposit).'"';

        $this->actingWith(['wallet.view', 'wallet.edit']);
        $this->get(route('wallet.transactions.index'))->assertOk()->assertSee($edit, false)->assertDontSee($delete, false);
        $this->get(route('wallet.transactions.show', $this->deposit))->assertOk()->assertSee($edit, false);
        $this->get(route('wallet.wallets.index'))->assertOk()->assertSee(route('wallet.wallets.edit', $this->wallet), false);

        $this->actingWith(['wallet.view', 'wallet.delete']);
        $this->get(route('wallet.transactions.index'))->assertOk()->assertDontSee($edit, false)->assertSee($delete, false);
        $this->get(route('wallet.transactions.show', $this->deposit))->assertOk()->assertDontSee($edit, false);
        $this->get(route('wallet.history.index'))->assertOk()->assertSee($delete, false)->assertDontSee($edit, false);
    }

    public function test_an_accountant_with_wallet_view_only_and_a_teacher_are_refused(): void
    {
        $this->actingAsRole('accountant');   // wallet.view only
        $this->get(route('wallet.transactions.index'))->assertOk();
        $this->get(route('wallet.transactions.edit', $this->deposit))->assertForbidden();
        $this->delete(route('wallet.transactions.destroy', $this->deposit))->assertForbidden();
        $this->get(route('wallet.wallets.edit', $this->wallet))->assertForbidden();
        $this->delete(route('wallet.wallets.destroy', $this->wallet))->assertForbidden();

        $teacher = $this->actingAsRole('teacher');
        $this->delete(route('wallet.transactions.destroy', $this->deposit))->assertForbidden();
        $this->assertFalse($teacher->can('wallet.edit'));
        $this->assertFalse($teacher->can('wallet.delete'));
    }
}
