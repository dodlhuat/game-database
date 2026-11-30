<?php

namespace Tests\Feature;

use App\Models\TokenPurchase;
use App\Models\User;
use App\Services\TokenPurchaseCompleter;
use App\Services\TokenWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Withdrawal of a token purchase: full price back, only while the package is untouched. */
class TokenWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private bool $refundFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.mollie.key' => 'test_dummy']);
        Http::fake(['api.mollie.com/v2/payments/tr_1/refunds' => fn () => $this->refundFails
            ? Http::response(['detail' => 'nope'], 422)
            : Http::response(['id' => 're_1', 'status' => 'pending'], 201)]);
        $this->user = User::factory()->member()->create(['tokens' => 0]);
    }

    private function buy(int $amount = 20, int $price = 1000): TokenPurchase
    {
        $purchase = TokenPurchase::factory()->create([
            'user_id' => $this->user->id,
            'provider' => 'mollie',
            'provider_payment_id' => 'tr_1',
            'token_amount' => $amount,
            'price_cents' => $price,
            'status' => 'CREATED',
        ]);

        return app(TokenPurchaseCompleter::class)->complete($purchase, 'tr_1', []);
    }

    public function test_an_untouched_package_is_withdrawn_and_paid_back_in_full(): void
    {
        $purchase = $this->buy();

        $this->actingAs($this->user)->getJson('/api/tokens/purchases')
            ->assertJsonPath('data.0.block_reason', null);

        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")
            ->assertOk()
            ->assertJsonPath('user.tokens', 0);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/payments/tr_1/refunds')
            && $r['amount']['value'] === '10.00');
        $this->assertSame('REFUNDED', $purchase->fresh()->status);
        $this->assertNotNull($purchase->fresh()->withdrawn_at);
        $this->assertDatabaseHas('token_transactions', ['type' => 'WITHDRAWAL', 'amount' => -20]);
    }

    public function test_once_a_token_is_used_only_the_cancellation_is_left(): void
    {
        $purchase = $this->buy();
        app(TokenWallet::class)->spend($this->user, 1);

        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'used');

        Http::assertNothingSent();
        $this->assertSame(19, $this->user->fresh()->tokens);
    }

    public function test_the_period_ends_after_fourteen_days(): void
    {
        $purchase = $this->buy();
        $this->travel(15)->days();

        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'period_over');
    }

    public function test_tokens_needed_for_a_deposit_cannot_be_withdrawn(): void
    {
        $purchase = $this->buy();
        $this->user->update(['tokens_blocked' => 5]);

        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'deposit');
    }

    public function test_a_failed_refund_leaves_everything_as_it_was(): void
    {
        $this->refundFails = true;
        $purchase = $this->buy();

        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")->assertStatus(502);

        $this->assertSame(20, $this->user->fresh()->tokens);
        $this->assertSame('COMPLETED', $purchase->fresh()->status);
    }

    public function test_only_the_buyer_can_withdraw_and_only_once(): void
    {
        $purchase = $this->buy();

        $this->actingAs(User::factory()->member()->create())
            ->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")->assertNotFound();

        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")->assertOk();
        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'not_withdrawable');
    }

    public function test_withdrawal_works_while_payments_are_paused(): void
    {
        $purchase = $this->buy();
        config(['app.payments_disabled' => true]);

        $this->actingAs($this->user)->postJson("/api/tokens/purchases/{$purchase->id}/withdraw")->assertOk();
    }
}
