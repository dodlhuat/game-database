<?php

namespace Tests\Feature;

use App\Models\MembershipPayment;
use App\Models\TokenPurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FakesMollie;
use Tests\TestCase;

/** PAYMENTS_DISABLED: online gehen, bevor Mollie bereit ist. */
class PaymentsDisabledTest extends TestCase
{
    use FakesMollie, RefreshDatabase;

    private const ADDRESS = ['street' => 'Hauptstraße 1', 'postal_code' => '1010', 'city' => 'Wien'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.payments_disabled' => true]);
    }

    public function test_nobody_can_become_a_member(): void
    {
        $this->fakeMollie();
        $user = User::factory()->create(['role' => 'USER']);

        foreach (['MEMBER', 'SUPPORTER'] as $type) {
            $this->actingAs($user)
                ->postJson('/api/membership/checkout', ['type' => $type] + self::ADDRESS)
                ->assertStatus(503)
                ->assertJsonPath('reason', 'payments_disabled');
        }

        $this->assertSame(0, MembershipPayment::count());
        Http::assertNothingSent();
    }

    public function test_members_cannot_renew(): void
    {
        $this->fakeMollie();
        $member = User::factory()->create(['role' => 'MEMBER', 'membership_expires_at' => now()->addMonth()]);

        $this->actingAs($member)
            ->postJson('/api/membership/checkout', ['type' => 'RENEWAL'])
            ->assertStatus(503);

        Http::assertNothingSent();
    }

    public function test_supporters_cannot_upgrade_to_full_membership(): void
    {
        $supporter = User::factory()->create(['role' => 'SUPPORTER', 'membership_expires_at' => now()->addYear()]);

        $this->actingAs($supporter)->postJson('/api/membership/activate-full')->assertStatus(503);

        $this->assertSame('SUPPORTER', $supporter->fresh()->role);
    }

    public function test_nobody_can_buy_tokens(): void
    {
        $this->fakeMollie();
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/api/tokens/checkout', ['amount' => 20])->assertStatus(503);

        $this->assertSame(0, TokenPurchase::count());
        Http::assertNothingSent();
    }

    public function test_payments_started_before_still_get_booked(): void
    {
        $this->fakeMollie('tr_1', 'paid');
        $purchase = TokenPurchase::factory()->create([
            'user_id' => User::factory()->member()->create(['tokens' => 5])->id,
            'provider_payment_id' => 'tr_1',
            'token_amount' => 20,
            'price_cents' => 1000,
        ]);

        $this->mollieWebhook('tr_1')->assertOk();

        $this->assertSame('COMPLETED', $purchase->fresh()->status);
        $this->assertSame(25, $purchase->user->fresh()->tokens);
    }

    public function test_no_renewal_reminders_are_sent(): void
    {
        Notification::fake();
        User::factory()->create(['role' => 'MEMBER', 'membership_expires_at' => now()->addMonth()]);

        $this->artisan('members:send-renewal-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_checkout_works_again_once_payments_are_enabled(): void
    {
        config(['app.payments_disabled' => false]);
        $this->fakeMollie();
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/api/tokens/checkout', ['amount' => 20])->assertOk();
    }
}
