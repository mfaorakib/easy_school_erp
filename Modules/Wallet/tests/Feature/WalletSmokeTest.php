<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;

/** Every index / create / show / edit page of the module renders for a super-admin (Blade errors are otherwise invisible). */
class WalletSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => bcrypt('x'), 'is_active' => true]);
        User::create(['name' => 'Spare', 'username' => 'spare', 'password' => bcrypt('x'), 'is_active' => true]);
        $wallet = Wallet::create(['user_id' => $owner->id, 'balance' => 0, 'is_active' => true]);
        $tx = app(WalletService::class)->deposit($wallet, 100, 'Seed');

        $pages = [
            route('wallet.wallets.index'), route('wallet.wallets.index', ['trashed' => 1]), route('wallet.wallets.create'),
            route('wallet.wallets.show', $wallet), route('wallet.wallets.edit', $wallet),
            route('wallet.transactions.index'), route('wallet.transactions.index', ['trashed' => 1, 'wallet' => $wallet->id, 'kind' => 'credit']),
            route('wallet.transactions.show', $tx), route('wallet.transactions.edit', $tx),
            route('wallet.history.index'), route('wallet.history.index', ['trashed' => 1]),
            route('wallet.history.index', ['wallet_id' => $wallet->id, 'type' => 'credit', 'from' => '2026-01-01', 'to' => '2026-12-31', 'q' => 'Seed']),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }
    }
}
