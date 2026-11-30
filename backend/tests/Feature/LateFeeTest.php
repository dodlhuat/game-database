<?php

namespace Tests\Feature;

use App\Models\Copy;
use App\Models\Loan;
use App\Models\LoanSetting;
use App\Models\Package;
use App\Models\PackageLoan;
use App\Models\User;
use App\Services\TokenWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Terms § 9: 3 tokens per started week overdue, unpaid rest blocks borrowing. */
class LateFeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        LoanSetting::factory()->create(['late_fee_tokens' => 3, 'deposit_pct_very_good' => 0]);
    }

    private function overdueLoan(User $user, int $daysLate): Loan
    {
        return Loan::factory()->create([
            'user_id' => $user->id,
            'status' => 'OVERDUE',
            'due_date' => today()->subDays($daysLate)->toDateString(),
        ]);
    }

    public function test_charges_per_started_week_and_only_once(): void
    {
        $user = User::factory()->member()->create(['tokens' => 20]);
        $loan = $this->overdueLoan($user, 1);

        $this->artisan('loans:charge-late-fees')->assertSuccessful();
        $this->assertSame(17, $user->fresh()->tokens);

        // the same night again: nothing new
        $this->artisan('loans:charge-late-fees')->assertSuccessful();
        $this->assertSame(17, $user->fresh()->tokens);

        // day 8 starts week 2
        $loan->update(['due_date' => today()->subDays(8)->toDateString()]);
        $this->artisan('loans:charge-late-fees')->assertSuccessful();
        $this->assertSame(14, $user->fresh()->tokens);
        $this->assertSame(2, $loan->fresh()->late_fee_weeks);
        $this->assertDatabaseHas('token_transactions', ['user_id' => $user->id, 'type' => 'LATE_FEE', 'amount' => -3]);
    }

    public function test_loans_due_today_or_already_returned_are_not_charged(): void
    {
        $user = User::factory()->member()->create(['tokens' => 20]);
        Loan::factory()->create(['user_id' => $user->id, 'due_date' => today()->toDateString()]);
        Loan::factory()->returned()->create(['user_id' => $user->id, 'due_date' => today()->subDays(10)->toDateString()]);

        $this->artisan('loans:charge-late-fees')->assertSuccessful();

        $this->assertSame(20, $user->fresh()->tokens);
    }

    public function test_overdue_packages_are_charged_too(): void
    {
        $user = User::factory()->member()->create(['tokens' => 20]);
        PackageLoan::create([
            'package_id' => Package::factory()->create()->id,
            'user_id' => $user->id,
            'start_date' => today()->subWeeks(3)->toDateString(),
            'due_date' => today()->subDays(3)->toDateString(),
            'status' => 'ACTIVE',
            'handed_out_at' => now()->subWeeks(3),
        ]);

        $this->artisan('loans:charge-late-fees')->assertSuccessful();

        $this->assertSame(17, $user->fresh()->tokens);
    }

    public function test_what_the_balance_cannot_cover_becomes_debt_and_blocks_borrowing(): void
    {
        $user = User::factory()->member()->create(['tokens' => 1]);
        $this->overdueLoan($user, 2);

        $this->artisan('loans:charge-late-fees')->assertSuccessful();

        $user->refresh();
        $this->assertSame(0, $user->tokens);
        $this->assertSame(2, $user->token_debt);

        $copy = Copy::factory()->create(['condition' => 'NEW']);
        $this->actingAs($user)->postJson('/api/loans', ['copy_id' => $copy->id])
            ->assertStatus(402)
            ->assertJsonPath('reason', 'token_debt');
        $this->actingAs($user)->postJson('/api/reservations', ['game_id' => $copy->game_id])
            ->assertStatus(402)
            ->assertJsonPath('reason', 'token_debt');
    }

    public function test_blocked_deposit_tokens_are_not_used_for_the_fee(): void
    {
        $user = User::factory()->member()->create(['tokens' => 5, 'tokens_blocked' => 4]);
        $this->overdueLoan($user, 1);

        $this->artisan('loans:charge-late-fees')->assertSuccessful();

        $user->refresh();
        $this->assertSame(4, $user->tokens);
        $this->assertSame(2, $user->token_debt);
    }

    public function test_new_tokens_settle_the_debt_first(): void
    {
        $user = User::factory()->member()->create(['tokens' => 0, 'token_debt' => 5]);

        app(TokenWallet::class)->grantTokens($user, 20, 'PURCHASE', 50);

        $user->refresh();
        $this->assertSame(0, $user->token_debt);
        $this->assertSame(15, $user->tokens);
        $this->assertDatabaseHas('token_transactions', ['user_id' => $user->id, 'type' => 'LATE_FEE', 'amount' => -5]);
    }

    public function test_an_open_debt_blocks_the_cancellation(): void
    {
        $user = User::factory()->member()->create(['token_debt' => 3]);

        $this->actingAs($user)->getJson('/api/membership/cancel/preview')
            ->assertOk()
            ->assertJsonFragment(['token_debt']);
    }

    public function test_admins_pay_no_late_fee(): void
    {
        $admin = User::factory()->admin()->create(['tokens' => 10]);
        $this->overdueLoan($admin, 3);

        $this->artisan('loans:charge-late-fees')->assertSuccessful();

        $this->assertSame(10, $admin->fresh()->tokens);
    }
}
