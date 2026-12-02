<?php

namespace Modules\Settings\Tests\Feature;

use Modules\Settings\Models\PaymentMethod;

/** Settings > Payment methods: the trash contract plus ST-3 (duplicates, keyless gateways, secrets). */
class PaymentMethodTest extends SettingsTestCase
{
    private function method(string $name = 'Cash', array $over = []): PaymentMethod
    {
        return PaymentMethod::create($over + ['name' => $name, 'driver' => 'manual', 'is_active' => true, 'position' => 1]);
    }

    private function stripe(array $over = []): array
    {
        return $over + ['name' => 'Card', 'driver' => 'stripe', 'is_active' => 1, 'position' => 2,
            'secret_key' => 'sk_test_TOPSECRET', 'publishable_key' => 'pk_test_PUBLIC', 'webhook_secret' => 'whsec_HIDDEN', 'currency' => 'USD'];
    }

    // ------------------------------------------------------------ Trash contract

    public function test_delete_restore_and_force_delete(): void
    {
        $m = $this->method();

        $this->delete(route('settings.paymentMethods.destroy', $m))->assertRedirect();
        $this->assertSoftDeleted($m);
        $this->get(route('settings.paymentMethods.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('methods', fn ($p) => $p->total() === 1 && $p->first()->is($m));

        $this->delete(route('settings.paymentMethods.force', $this->method('Live')->id))->assertSessionHas('error');

        $this->post(route('settings.paymentMethods.restore', $m->id))->assertRedirect();
        $this->assertNotSoftDeleted($m);

        $m->delete();
        $this->delete(route('settings.paymentMethods.force', $m->id))->assertSessionHas('status');
        $this->assertNull(PaymentMethod::withTrashed()->find($m->id));
    }

    public function test_bulk_actions(): void
    {
        $a = $this->method('A');
        $b = $this->method('B');

        $this->post(route('settings.paymentMethods.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertSoftDeleted($a);
        $this->post(route('settings.paymentMethods.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertNotSoftDeleted($a);
        $this->post(route('settings.paymentMethods.bulk'), ['action' => 'force', 'ids' => [$b->id]]);
        $this->assertNull(PaymentMethod::withTrashed()->find($b->id));
    }

    public function test_the_list_is_paginated_and_numbered(): void
    {
        foreach (range(1, 25) as $i) {
            $this->method(sprintf('Method %02d', $i), ['position' => $i]);
        }

        $this->get(route('settings.paymentMethods.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Method 11')->assertDontSee('Method 01')->assertSee('Showing 11–20 of 25');
        $this->get(route('settings.paymentMethods.index', ['q' => 'Method 07']))->assertOk()->assertSee('Method 07')->assertDontSee('Method 08');
    }

    public function test_a_user_without_manage_permission_cannot_change_methods(): void
    {
        $m = $this->method();
        $this->actingAsRole('teacher');

        $this->delete(route('settings.paymentMethods.destroy', $m))->assertForbidden();
        $this->post(route('settings.paymentMethods.restore', $m->id))->assertForbidden();
        $this->delete(route('settings.paymentMethods.force', $m->id))->assertForbidden();
        $this->post(route('settings.paymentMethods.store'), ['name' => 'X', 'driver' => 'manual'])->assertForbidden();
    }

    // ------------------------------------------------------------------- ST-3

    public function test_a_duplicate_name_is_refused_even_in_a_different_case_or_in_the_trash(): void
    {
        $this->method('Cash');
        $this->method('Bank')->delete();

        $this->post(route('settings.paymentMethods.store'), ['name' => 'Cash', 'driver' => 'manual'])->assertSessionHasErrors('name');
        $this->post(route('settings.paymentMethods.store'), ['name' => 'CASH', 'driver' => 'manual'])->assertSessionHasErrors('name');
        $this->post(route('settings.paymentMethods.store'), ['name' => 'Bank', 'driver' => 'manual'])->assertSessionHasErrors('name');
        $this->assertSame(2, PaymentMethod::withTrashed()->count());

        $this->post(route('settings.paymentMethods.store'), ['name' => 'bKash', 'driver' => 'manual'])->assertSessionHasNoErrors();
    }

    public function test_a_method_may_be_saved_under_its_own_name_and_cannot_take_anothers(): void
    {
        $cash = $this->method('Cash');
        $bank = $this->method('Bank');

        $this->put(route('settings.paymentMethods.update', $cash), ['name' => 'Cash', 'driver' => 'manual', 'position' => 5])->assertSessionHasNoErrors();
        $this->put(route('settings.paymentMethods.update', $bank), ['name' => 'Cash', 'driver' => 'manual'])->assertSessionHasErrors('name');
        $this->assertSame(5, $cash->fresh()->position);
    }

    public function test_an_active_gateway_without_its_keys_is_refused(): void
    {
        foreach ([
            ['driver' => 'stripe', 'fields' => ['secret_key', 'publishable_key']],
            ['driver' => 'bkash', 'fields' => ['app_key', 'app_secret', 'username', 'password']],
            ['driver' => 'nagad', 'fields' => ['merchant_id', 'merchant_private_key', 'pg_public_key']],
        ] as $g) {
            $this->post(route('settings.paymentMethods.store'), ['name' => ucfirst($g['driver']), 'driver' => $g['driver'], 'is_active' => 1])
                ->assertSessionHasErrors($g['fields']);
        }

        $this->assertSame(0, PaymentMethod::count());

        // Switched off, a half-set-up gateway can be saved and finished later.
        $this->post(route('settings.paymentMethods.store'), ['name' => 'Stripe', 'driver' => 'stripe', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(PaymentMethod::firstOrFail()->is_active);
    }

    public function test_a_gateway_with_keys_saves_encrypted_and_is_usable(): void
    {
        $this->post(route('settings.paymentMethods.store'), $this->stripe())->assertSessionHasNoErrors();

        $m = PaymentMethod::firstOrFail();
        $this->assertTrue($m->is_active);
        $this->assertSame('sk_test_TOPSECRET', $m->configValue('secret_key'));
        $this->assertSame('usd', $m->configValue('currency'));
        // At rest the config is encrypted: the raw column holds no key.
        $this->assertStringNotContainsString('TOPSECRET', (string) \DB::table('payment_methods')->value('config'));
    }

    public function test_secrets_are_password_fields_and_never_printed_back(): void
    {
        $this->post(route('settings.paymentMethods.store'), $this->stripe())->assertSessionHasNoErrors();
        $m = PaymentMethod::firstOrFail();

        $html = $this->get(route('settings.paymentMethods.edit', $m))->assertOk()->getContent();

        $this->assertStringNotContainsString('sk_test_TOPSECRET', $html);
        $this->assertStringNotContainsString('whsec_HIDDEN', $html);
        $this->assertStringContainsString('pk_test_PUBLIC', $html); // the publishable key is not a secret
        $this->assertMatchesRegularExpression('/<input[^>]*type="password"[^>]*name="secret_key"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*type="password"[^>]*name="webhook_secret"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*type="password"[^>]*name="password"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*type="password"[^>]*name="app_secret"/', $html);

        $this->get(route('settings.paymentMethods.show', $m))->assertOk()->assertDontSee('sk_test_TOPSECRET');
    }

    public function test_leaving_a_secret_blank_keeps_the_saved_one_and_a_new_one_replaces_it(): void
    {
        $this->post(route('settings.paymentMethods.store'), $this->stripe())->assertSessionHasNoErrors();
        $m = PaymentMethod::firstOrFail();

        $this->put(route('settings.paymentMethods.update', $m), $this->stripe(['secret_key' => '', 'webhook_secret' => '', 'position' => 9]))->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame('sk_test_TOPSECRET', $m->configValue('secret_key'));
        $this->assertSame('whsec_HIDDEN', $m->configValue('webhook_secret'));
        $this->assertSame(9, $m->position);

        $this->put(route('settings.paymentMethods.update', $m), $this->stripe(['secret_key' => 'sk_test_NEW']))->assertSessionHasNoErrors();
        $this->assertSame('sk_test_NEW', $m->fresh()->configValue('secret_key'));
    }

    public function test_changing_the_driver_does_not_carry_the_old_gateways_secrets_over(): void
    {
        $this->post(route('settings.paymentMethods.store'), $this->stripe())->assertSessionHasNoErrors();
        $m = PaymentMethod::firstOrFail();

        // Switching an active Stripe method to bKash without bKash keys is refused...
        $this->put(route('settings.paymentMethods.update', $m), ['name' => 'Card', 'driver' => 'bkash', 'is_active' => 1])->assertSessionHasErrors(['app_key', 'app_secret']);

        // ...and to manual leaves no credentials behind.
        $this->put(route('settings.paymentMethods.update', $m), ['name' => 'Card', 'driver' => 'manual', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertNull($m->fresh()->config);
    }

    public function test_driver_position_and_currency_are_bounded(): void
    {
        $this->post(route('settings.paymentMethods.store'), ['name' => 'X', 'driver' => 'paypal'])->assertSessionHasErrors('driver');
        $this->post(route('settings.paymentMethods.store'), ['name' => 'X', 'driver' => 'manual', 'position' => 99999999999])->assertSessionHasErrors('position');
        $this->post(route('settings.paymentMethods.store'), ['name' => 'X', 'driver' => 'manual', 'position' => -1])->assertSessionHasErrors('position');
        $this->post(route('settings.paymentMethods.store'), ['name' => str_repeat('n', 81), 'driver' => 'manual'])->assertSessionHasErrors('name');
        $this->post(route('settings.paymentMethods.store'), $this->stripe(['currency' => 'dollars']))->assertSessionHasErrors('currency');
    }
}
