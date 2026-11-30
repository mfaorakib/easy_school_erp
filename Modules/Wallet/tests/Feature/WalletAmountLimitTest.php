<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Wallet\Models\Wallet;
use Tests\TestCase;

/**
 * Found in the browser: a deposit of 99,999,999,999 was posted and the
 * wallet's balance became 100,000,000,599.
 */
class WalletAmountLimitTest extends TestCase
{
    use RefreshDatabase;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->wallet = Wallet::create(['user_id' => $owner->id, 'balance' => 0, 'is_active' => true]);
    }

    private function deposit(float|int $amount)
    {
        return $this->post('/wallet/transactions', [
            'wallet_id' => $this->wallet->id, 'type' => 'credit', 'amount' => $amount, 'transacted_on' => date('Y-m-d'),
        ]);
    }

    public function test_an_absurd_deposit_is_refused(): void
    {
        $this->deposit(99999999999)->assertSessionHasErrors('amount');

        $this->assertSame(0.0, (float) $this->wallet->fresh()->balance);
    }

    public function test_a_normal_deposit_is_posted(): void
    {
        $this->deposit(1000)->assertSessionHasNoErrors();

        $this->assertSame(1000.0, (float) $this->wallet->fresh()->balance);
    }
}
