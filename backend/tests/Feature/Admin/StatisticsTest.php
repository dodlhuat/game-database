<?php

namespace Tests\Feature\Admin;

use App\Models\Copy;
use App\Models\DamageReport;
use App\Models\Extension;
use App\Models\Game;
use App\Models\Loan;
use App\Models\MembershipCancellation;
use App\Models\MembershipPayment;
use App\Models\Newsletter;
use App\Models\Package;
use App\Models\PackageLoan;
use App\Models\PickupLocation;
use App\Models\Reservation;
use App\Models\TokenLot;
use App\Models\TokenPurchase;
use App\Models\TokenTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StatisticsTest extends TestCase
{
    use RefreshDatabase;

    /** Signed up long before any tested period, so it never counts as new. */
    private User $borrower;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday; the 30-day range is 2026-05-19 … 2026-06-17,
        // its previous period 2026-04-19 … 2026-05-18.
        $this->travelTo('2026-06-17 12:00:00');

        $this->borrower = User::factory()->member()->create(['created_at' => '2024-01-01 10:00:00']);
    }

    /** @return TestResponse<JsonResponse> */
    private function fetch(string $range = '30d'): TestResponse
    {
        $admin = User::factory()->admin()->create(['created_at' => '2024-01-01 10:00:00']);

        return $this->actingAs($admin)->getJson("/api/admin/statistics?range={$range}")->assertOk();
    }

    /** @param  array<string, mixed>  $attributes */
    private function loan(array $attributes = [], ?Game $game = null): Loan
    {
        $game ??= Game::factory()->create();

        return Loan::factory()->create(array_merge([
            'user_id' => $this->borrower->id,
            'copy_id' => Copy::factory()->create(['game_id' => $game->id])->id,
        ], $attributes));
    }

    // ── Access ─────────────────────────────────────────────────────────

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/admin/statistics')->assertUnauthorized();
    }

    public function test_non_admins_are_forbidden(): void
    {
        foreach (['USER', 'SUPPORTER', 'MEMBER'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->getJson('/api/admin/statistics')
                ->assertForbidden();
        }
    }

    public function test_admin_gets_the_full_structure_with_default_range(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/admin/statistics')
            ->assertOk()
            ->assertJsonPath('range', '90d')
            ->assertJsonPath('bucket', 'week')
            ->assertJsonStructure([
                'range', 'from', 'to', 'previous_from', 'previous_to', 'bucket', 'generated_at',
                'kpis' => ['registrations', 'loans', 'active_members', 'utilization'],
                'members' => ['registrations_series', 'by_role', 'status', 'activity'],
                'loans' => [
                    'series' => ['single', 'package'],
                    'avg_duration_days', 'extension_rate', 'overdue_rate',
                    'top_games', 'shelf_warmers', 'most_reserved', 'by_location',
                ],
            ]);
    }

    public function test_unknown_range_is_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/admin/statistics?range=7y')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('range');
    }

    // ── Periods & members ──────────────────────────────────────────────

    public function test_periods_cover_whole_days_up_to_today(): void
    {
        $this->fetch('30d')
            ->assertJsonPath('from', '2026-05-19')
            ->assertJsonPath('to', '2026-06-17')
            ->assertJsonPath('previous_from', '2026-04-19')
            ->assertJsonPath('previous_to', '2026-05-18');
    }

    public function test_registrations_are_counted_per_period(): void
    {
        User::factory()->create(['created_at' => '2026-06-10 09:00:00']);
        User::factory()->create(['created_at' => '2026-05-19 00:00:00']); // first second of the period
        User::factory()->create(['created_at' => '2026-06-01 09:00:00'])->delete(); // deleted later, still signed up
        User::factory()->admin()->create(['created_at' => '2026-06-10 09:00:00']); // admins never count
        User::factory()->create(['created_at' => '2026-05-18 23:59:59']); // previous period
        User::factory()->create(['created_at' => '2026-04-19 08:00:00']); // previous period
        User::factory()->create(['created_at' => '2026-04-18 08:00:00']); // before both

        $response = $this->fetch('30d')
            ->assertJsonPath('kpis.registrations.value', 3)
            ->assertJsonPath('kpis.registrations.previous', 2)
            ->assertJsonPath('bucket', 'day');

        /** @var list<array{start: string, value: int}> $series */
        $series = $response->json('members.registrations_series');
        $this->assertCount(30, $series);
        $this->assertSame('2026-05-19', $series[0]['start']);
        $this->assertSame('2026-06-17', $series[29]['start']);
        $this->assertSame(3, array_sum(array_column($series, 'value')));
        $this->assertSame(1, $series[0]['value']);
    }

    public function test_weekly_buckets_start_on_monday_and_are_filled(): void
    {
        User::factory()->create(['created_at' => '2026-06-15 09:00:00']); // Monday
        User::factory()->create(['created_at' => '2026-06-17 09:00:00']); // Wednesday, same week

        /** @var list<array{start: string, value: int}> $series */
        $series = $this->fetch('90d')->json('members.registrations_series');

        $last = end($series);
        $this->assertSame(['start' => '2026-06-15', 'value' => 2], $last);
        foreach ($series as $point) {
            $this->assertSame('Monday', date('l', (int) strtotime($point['start'])));
        }
    }

    public function test_member_snapshot_ignores_admins_anonymized_and_deleted_accounts(): void
    {
        // The borrower from setUp is an ACTIVE MEMBER never seen.
        User::factory()->member()->create(['last_seen_at' => now()->subDays(10)]);
        User::factory()->create(['last_seen_at' => now()->subDays(60)]);
        User::factory()->supporter()->create(['last_seen_at' => now()->subDays(200)]);
        User::factory()->create(['last_seen_at' => null]);
        User::factory()->pending()->create();
        User::factory()->suspended()->create();
        User::factory()->create(['last_seen_at' => now(), 'anonymized_at' => now()->subDay()]);
        User::factory()->create(['last_seen_at' => now()])->delete();

        $this->fetch()
            ->assertJsonPath('kpis.active_members.value', 2)
            ->assertJsonPath('kpis.active_members.previous', null)
            ->assertJsonPath('members.by_role', ['USER' => 2, 'SUPPORTER' => 1, 'MEMBER' => 2])
            ->assertJsonPath('members.status', ['PENDING' => 1, 'ACTIVE' => 5, 'SUSPENDED' => 1, 'REJECTED' => 0])
            ->assertJsonPath('members.activity', ['last_30d' => 1, 'last_90d' => 2, 'inactive' => 3]);
    }

    public function test_newsletter_opt_ins_and_issues_sent_in_the_period(): void
    {
        // The borrower from setUp is an active member without opt-in.
        User::factory()->count(3)->create(['newsletter_opt_in' => true]);
        User::factory()->pending()->create(['newsletter_opt_in' => true]); // not active
        User::factory()->admin()->create(['newsletter_opt_in' => true]); // admins never count

        $issue = fn (?string $sentAt, int $recipients) => Newsletter::create([
            'subject' => 'Neu im Regal',
            'body' => '<p>Hallo</p>',
            'sent_at' => $sentAt,
            'recipient_count' => $recipients,
        ]);
        $issue('2026-06-01 09:00:00', 10);
        $issue('2026-06-15 09:00:00', 12);
        $issue('2026-05-01 09:00:00', 9); // previous period
        $issue(null, 0); // draft

        $this->fetch('30d')->assertJsonPath('members.newsletter', [
            'opted_in' => 3,
            'opt_in_rate' => 0.75,
            'sent' => 2,
            'recipients' => 22,
        ]);
    }

    // ── Loans ──────────────────────────────────────────────────────────

    public function test_loans_count_single_and_package_loans_once_and_skip_cancelled(): void
    {
        $this->loan(['start_date' => '2026-06-01']);
        $this->loan(['start_date' => '2026-06-02', 'status' => 'CANCELLED', 'cancelled_at' => '2026-06-02 10:00:00']);
        $this->loan(['start_date' => '2026-05-10']); // previous period

        $packageLoan = PackageLoan::factory()->create([
            'package_id' => Package::factory(),
            'user_id' => $this->borrower->id,
            'start_date' => '2026-06-03',
        ]);
        $this->loan(['start_date' => '2026-06-03', 'package_loan_id' => $packageLoan->id]);
        $this->loan(['start_date' => '2026-06-03', 'package_loan_id' => $packageLoan->id]);

        $response = $this->fetch('30d')
            ->assertJsonPath('kpis.loans.value', 2)
            ->assertJsonPath('kpis.loans.previous', 1);

        $this->assertSame(1, array_sum(array_column((array) $response->json('loans.series.single'), 'value')));
        $this->assertSame(1, array_sum(array_column((array) $response->json('loans.series.package'), 'value')));
    }

    public function test_top_games_count_every_game_loan_in_the_period(): void
    {
        $popular = Game::factory()->create(['title' => 'Popular']);
        $other = Game::factory()->create(['title' => 'Other']);

        $this->loan(['start_date' => '2026-06-01'], $popular);
        $this->loan(['start_date' => '2026-06-05'], $popular);
        $packageLoan = PackageLoan::factory()->create(['user_id' => $this->borrower->id, 'start_date' => '2026-06-07']);
        $this->loan(['start_date' => '2026-06-07', 'package_loan_id' => $packageLoan->id], $popular);
        $this->loan(['start_date' => '2026-06-02'], $other);
        $this->loan(['start_date' => '2026-01-02'], $other); // outside the period

        $this->fetch('30d')
            ->assertJsonPath('loans.top_games', [
                ['game_id' => $popular->id, 'title' => 'Popular', 'slug' => $popular->slug, 'count' => 3],
                ['game_id' => $other->id, 'title' => 'Other', 'slug' => $other->slug, 'count' => 1],
            ]);
    }

    public function test_shelf_warmers_list_never_borrowed_games_first(): void
    {
        $recent = Game::factory()->create(['title' => 'Recent']);
        $this->loan(['start_date' => '2026-06-01'], $recent);

        $old = Game::factory()->create(['title' => 'Old']);
        $this->loan(['start_date' => '2025-03-01'], $old);

        $never = Game::factory()->create(['title' => 'Never', 'created_at' => '2025-01-01 10:00:00']);
        Copy::factory()->create(['game_id' => $never->id]);

        // Not borrowable, so never a shelf warmer.
        $locked = Game::factory()->create(['title' => 'Locked']);
        Copy::factory()->locked()->create(['game_id' => $locked->id]);
        $inactive = Game::factory()->inactive()->create(['title' => 'Inactive']);
        Copy::factory()->create(['game_id' => $inactive->id]);

        $this->fetch()
            ->assertJsonPath('loans.shelf_warmers', [
                ['game_id' => $never->id, 'title' => 'Never', 'slug' => $never->slug, 'last_loan_at' => null, 'added_at' => '2025-01-01'],
                ['game_id' => $old->id, 'title' => 'Old', 'slug' => $old->slug, 'last_loan_at' => '2025-03-01', 'added_at' => '2026-06-17'],
                ['game_id' => $recent->id, 'title' => 'Recent', 'slug' => $recent->slug, 'last_loan_at' => '2026-06-01', 'added_at' => '2026-06-17'],
            ]);
    }

    public function test_duration_extension_and_overdue_rates(): void
    {
        $onTime = $this->loan([
            'start_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'handed_out_at' => '2026-06-01 10:00:00',
            'returned_at' => '2026-06-11 10:00:00',
            'status' => 'RETURNED',
        ]);
        $this->loan([
            'start_date' => '2026-06-01',
            'due_date' => '2026-06-14',
            'handed_out_at' => '2026-06-01 10:00:00',
            'returned_at' => '2026-06-16 22:00:00',
            'status' => 'RETURNED',
        ]);
        Extension::factory()->create(['loan_id' => $onTime->id, 'status' => 'APPROVED']);

        $this->fetch('30d')
            ->assertJsonPath('loans.avg_duration_days', 12.8)
            ->assertJsonPath('loans.extension_rate', 0.5)
            ->assertJsonPath('loans.overdue_rate', 0.5);
    }

    public function test_duration_skips_loans_handed_out_after_their_return(): void
    {
        // Loans from before handout tracking got their creation time as
        // handout; for back-dated ones that lies after the return.
        $this->loan([
            'start_date' => '2026-05-20',
            'due_date' => '2026-06-14',
            'handed_out_at' => '2026-06-15 10:00:00',
            'returned_at' => '2026-06-02 10:00:00',
            'status' => 'RETURNED',
        ]);

        $this->fetch('30d')->assertJsonPath('loans.avg_duration_days', null);
    }

    public function test_rates_are_null_without_data(): void
    {
        $this->fetch()
            ->assertJsonPath('loans.avg_duration_days', null)
            ->assertJsonPath('loans.extension_rate', null)
            ->assertJsonPath('loans.overdue_rate', null)
            ->assertJsonPath('kpis.utilization.value', null);
    }

    public function test_utilization_is_the_share_of_borrowable_copies_out(): void
    {
        $this->loan(); // its copy is out
        Copy::factory()->create(); // available
        Copy::factory()->locked()->create(); // not borrowable

        $this->fetch()->assertJsonPath('kpis.utilization.value', 0.5);
    }

    public function test_most_reserved_games(): void
    {
        $wanted = Game::factory()->create(['title' => 'Wanted']);
        Reservation::factory()->count(2)->sequence(['position' => 1], ['position' => 2])->create(['game_id' => $wanted->id]);
        $less = Game::factory()->create(['title' => 'Less']);
        Reservation::factory()->create(['game_id' => $less->id]);

        $this->fetch()->assertJsonPath('loans.most_reserved', [
            ['game_id' => $wanted->id, 'title' => 'Wanted', 'slug' => $wanted->slug, 'waiting' => 2],
            ['game_id' => $less->id, 'title' => 'Less', 'slug' => $less->slug, 'waiting' => 1],
        ]);
    }

    public function test_loans_by_location_merge_single_and_package_loans(): void
    {
        $location = PickupLocation::factory()->create(['name' => 'Ludothek']);
        $this->loan(['start_date' => '2026-06-01', 'pickup_location_id' => $location->id]);
        $this->loan(['start_date' => '2026-06-02', 'pickup_location_id' => $location->id]);
        PackageLoan::factory()->create([
            'user_id' => $this->borrower->id,
            'start_date' => '2026-06-03',
            'pickup_location_id' => $location->id,
        ]);
        $this->loan(['start_date' => '2026-06-04']);
        $location->delete(); // soft-deleted locations keep their name

        $this->fetch('30d')->assertJsonPath('loans.by_location', [
            ['location_id' => $location->id, 'location' => 'Ludothek', 'count' => 3],
            ['location_id' => null, 'location' => null, 'count' => 1],
        ]);
    }

    // ── Inventory ──────────────────────────────────────────────────────

    public function test_inventory_counts_active_games_copies_and_additions(): void
    {
        Game::factory()->create(['created_at' => '2026-06-10 09:00:00']);
        Game::factory()->create(['created_at' => '2026-05-01 09:00:00']); // previous period
        Game::factory()->create(['created_at' => '2025-01-01 09:00:00']);
        Game::factory()->inactive()->create(['created_at' => '2026-06-10 09:00:00']);
        Copy::factory()->create(['created_at' => '2026-06-11 09:00:00']); // brings its own active game
        Copy::factory()->locked()->create(['created_at' => '2025-01-01 09:00:00']);

        $this->fetch('30d')
            ->assertJsonPath('inventory.games', ['value' => 5, 'added' => 3, 'added_previous' => 1])
            ->assertJsonPath('inventory.copies', ['value' => 2, 'added' => 1, 'added_previous' => 0])
            ->assertJsonPath('inventory.by_condition', [
                'NEW' => 1, 'VERY_GOOD' => 0, 'GOOD' => 0, 'REVIEW' => 0, 'DAMAGED' => 0, 'LOCKED' => 1,
            ]);
    }

    public function test_unavailable_games_name_the_most_hopeful_reason(): void
    {
        $review = Game::factory()->create(['title' => 'B Review']);
        Copy::factory()->create(['game_id' => $review->id, 'condition' => 'REVIEW']);
        Copy::factory()->damaged()->create(['game_id' => $review->id]);

        $damaged = Game::factory()->create(['title' => 'C Damaged']);
        Copy::factory()->damaged()->create(['game_id' => $damaged->id]);
        Copy::factory()->locked()->create(['game_id' => $damaged->id]);

        $locked = Game::factory()->create(['title' => 'D Locked']);
        Copy::factory()->locked()->create(['game_id' => $locked->id]);

        $empty = Game::factory()->create(['title' => 'A Empty']);

        // Borrowable through one good copy, or not offered at all: not listed.
        $fine = Game::factory()->create(['title' => 'E Fine']);
        Copy::factory()->locked()->create(['game_id' => $fine->id]);
        Copy::factory()->create(['game_id' => $fine->id, 'condition' => 'GOOD']);
        Game::factory()->inactive()->create(['title' => 'F Inactive']);

        $this->fetch()
            ->assertJsonPath('inventory.unavailable_games.total', 4)
            ->assertJsonPath('inventory.unavailable_games.games', [
                ['game_id' => $empty->id, 'title' => 'A Empty', 'slug' => $empty->slug, 'reason' => 'NO_COPY'],
                ['game_id' => $review->id, 'title' => 'B Review', 'slug' => $review->slug, 'reason' => 'REVIEW'],
                ['game_id' => $damaged->id, 'title' => 'C Damaged', 'slug' => $damaged->slug, 'reason' => 'DAMAGED'],
                ['game_id' => $locked->id, 'title' => 'D Locked', 'slug' => $locked->slug, 'reason' => 'LOCKED'],
            ]);
    }

    public function test_damage_reports_per_period_and_most_damaged_games(): void
    {
        $fragile = Game::factory()->create(['title' => 'Fragile']);
        $sturdy = Game::factory()->create(['title' => 'Sturdy']);
        $fragileLoan = $this->loan([], $fragile);
        $sturdyLoan = $this->loan([], $sturdy);

        $report = fn (Loan $loan, string $at) => DamageReport::factory()->create([
            'loan_id' => $loan->id,
            'user_id' => $this->borrower->id,
            'description' => 'Karten fehlen, Erika hat es bemerkt',
            'created_at' => $at,
        ]);
        $report($fragileLoan, '2026-06-01 10:00:00');
        $report($fragileLoan, '2026-06-05 10:00:00');
        $report($sturdyLoan, '2026-06-06 10:00:00');
        $report($sturdyLoan, '2026-05-10 10:00:00'); // previous period

        $response = $this->fetch('30d')
            ->assertJsonPath('inventory.damage_reports', ['value' => 3, 'previous' => 1])
            ->assertJsonPath('inventory.most_damaged', [
                ['game_id' => $fragile->id, 'title' => 'Fragile', 'slug' => $fragile->slug, 'count' => 2],
                ['game_id' => $sturdy->id, 'title' => 'Sturdy', 'slug' => $sturdy->slug, 'count' => 1],
            ]);

        // Report texts can name people; they never leave the service.
        $this->assertStringNotContainsString('Erika', (string) $response->getContent());
    }

    public function test_return_conditions_of_loans_returned_in_the_period(): void
    {
        $returned = fn (?string $condition, string $at) => $this->loan([
            'status' => 'RETURNED',
            'returned_at' => $at,
            'return_condition' => $condition,
        ]);
        $returned('GOOD', '2026-06-01 10:00:00');
        $returned('GOOD', '2026-06-02 10:00:00');
        $returned('WORN', '2026-06-03 10:00:00');
        $returned('DAMAGED', '2026-06-04 10:00:00');
        $returned(null, '2026-06-05 10:00:00');
        $returned('DAMAGED', '2026-04-01 10:00:00'); // outside the period

        $this->fetch('30d')->assertJsonPath('inventory.return_conditions', [
            'GOOD' => 2, 'WORN' => 1, 'DAMAGED' => 1, 'UNKNOWN' => 1,
        ]);
    }

    // ── Finance ────────────────────────────────────────────────────────

    private function membershipPayment(string $type, int $cents, string $status, ?string $capturedAt): MembershipPayment
    {
        return MembershipPayment::create([
            'user_id' => $this->borrower->id,
            'type' => $type,
            'provider' => 'mollie',
            'provider_payment_id' => 'tr_'.uniqid(),
            'price_cents' => $cents,
            'currency' => 'EUR',
            'status' => $status,
            'captured_at' => $capturedAt,
        ]);
    }

    private function tokenPurchase(int $tokens, int $cents, string $status, ?string $capturedAt): TokenPurchase
    {
        return TokenPurchase::factory()->create([
            'user_id' => $this->borrower->id,
            'token_amount' => $tokens,
            'price_cents' => $cents,
            'status' => $status,
            'captured_at' => $capturedAt,
        ]);
    }

    private function cancellation(string $status, int $refundCents, ?string $refundedAt): MembershipCancellation
    {
        return MembershipCancellation::create([
            'user_id' => $this->borrower->id,
            'previous_role' => 'MEMBER',
            'tokens_total' => 10,
            'bonus_tokens_forfeited' => 0,
            'refund_tokens' => 10,
            'gross_cents' => $refundCents + 200,
            'fee_cents' => 200,
            'refund_cents' => $refundCents,
            'account_holder' => 'Erika Mustermann',
            'iban' => 'AT611904300234573201',
            'status' => $status,
            'refunded_at' => $refundedAt,
        ]);
    }

    public function test_membership_revenue_counts_paid_and_later_refunded_payments_only(): void
    {
        $this->membershipPayment('MEMBER', 2400, 'COMPLETED', '2026-06-01 10:00:00');
        $this->membershipPayment('MEMBER', 2400, 'REFUNDED', '2026-06-02 10:00:00'); // refunded later
        $this->membershipPayment('SUPPORTER', 1200, 'COMPLETED', '2026-06-03 10:00:00');
        $this->membershipPayment('RENEWAL', 2400, 'COMPLETED', '2026-06-04 10:00:00');
        // Not revenue: failed, never paid, duplicates, or outside the period.
        $this->membershipPayment('MEMBER', 2400, 'FAILED', null);
        $this->membershipPayment('MEMBER', 2400, 'CREATED', null);
        $this->membershipPayment('MEMBER', 2400, 'DUPLICATE', '2026-06-05 10:00:00');
        $this->membershipPayment('MEMBER', 2400, 'DUP_REFUNDED', '2026-06-05 11:00:00');
        $this->membershipPayment('MEMBER', 2400, 'COMPLETED', '2026-04-01 10:00:00');

        $this->fetch('30d')
            ->assertJsonPath('finance.currency', 'EUR')
            ->assertJsonPath('finance.memberships', [
                'by_type' => [
                    'MEMBER' => ['count' => 2, 'cents' => 4800],
                    'SUPPORTER' => ['count' => 1, 'cents' => 1200],
                    'RENEWAL' => ['count' => 1, 'cents' => 2400],
                ],
                'gross_cents' => 8400,
                'refunded_cents' => 2400,
            ]);
    }

    public function test_token_sales_with_their_withdrawals(): void
    {
        $this->tokenPurchase(20, 1000, 'COMPLETED', '2026-06-01 10:00:00');
        $this->tokenPurchase(50, 2250, 'COMPLETED', '2026-06-02 10:00:00');
        $this->tokenPurchase(20, 1000, 'REFUNDED', '2026-06-03 10:00:00'); // withdrawn
        $this->tokenPurchase(20, 1000, 'FAILED', null);
        $this->tokenPurchase(20, 1000, 'COMPLETED', '2026-04-01 10:00:00');

        $this->fetch('30d')->assertJsonPath('finance.tokens', [
            'count' => 3,
            'tokens' => 90,
            'gross_cents' => 4250,
            'refunded_cents' => 1000,
        ]);
    }

    public function test_net_takes_off_refunds_and_cancellation_payouts_per_period(): void
    {
        $this->membershipPayment('MEMBER', 2400, 'COMPLETED', '2026-06-01 10:00:00');
        $this->membershipPayment('MEMBER', 2400, 'REFUNDED', '2026-06-02 10:00:00');
        $this->tokenPurchase(20, 1000, 'COMPLETED', '2026-06-03 10:00:00');
        $this->cancellation('REFUNDED', 300, '2026-06-10 10:00:00');
        $this->cancellation('REFUNDED', 999, '2026-04-10 10:00:00'); // outside
        // previous period: 2400 in, 500 paid out
        $this->membershipPayment('RENEWAL', 2400, 'COMPLETED', '2026-05-01 10:00:00');
        $this->cancellation('REFUNDED', 500, '2026-05-02 10:00:00');

        $this->fetch('30d')
            ->assertJsonPath('finance.cancellation_payouts_cents', 300)
            ->assertJsonPath('finance.net_cents', 2400 + 2400 - 2400 + 1000 - 300)
            ->assertJsonPath('finance.previous_net_cents', 1900);
    }

    public function test_revenue_series_adds_up_cents_per_bucket(): void
    {
        $this->membershipPayment('MEMBER', 2400, 'COMPLETED', '2026-06-01 10:00:00');
        $this->membershipPayment('RENEWAL', 2400, 'COMPLETED', '2026-06-01 18:00:00');
        $this->tokenPurchase(20, 1000, 'COMPLETED', '2026-06-02 10:00:00');

        $response = $this->fetch('30d');

        /** @var list<array{start: string, value: int}> $memberships */
        $memberships = $response->json('finance.series.memberships');
        $day = array_values(array_filter($memberships, fn (array $p) => $p['start'] === '2026-06-01'));
        $this->assertSame(4800, $day[0]['value']);
        $this->assertSame(1000, array_sum(array_column((array) $response->json('finance.series.tokens'), 'value')));
    }

    public function test_open_duplicates_and_cancellations_without_bank_details(): void
    {
        $this->membershipPayment('MEMBER', 2400, 'DUPLICATE', '2025-06-05 10:00:00');
        $this->membershipPayment('MEMBER', 2400, 'DUP_REFUNDED', '2026-06-05 10:00:00');
        $this->cancellation('REQUESTED', 450, null);
        $this->cancellation('REQUESTED', 50, null);
        $this->cancellation('NO_REFUND', 0, null);
        $this->cancellation('REFUNDED', 300, '2026-06-10 10:00:00');

        $response = $this->fetch()
            ->assertJsonPath('finance.open', [
                'duplicates' => ['count' => 1, 'cents' => 2400],
                'cancellations' => ['count' => 2, 'cents' => 500],
            ]);

        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('AT611904300234573201', $content);
        $this->assertStringNotContainsString('Mustermann', $content);
    }

    // ── Tokens ─────────────────────────────────────────────────────────

    public function test_token_flow_in_the_period(): void
    {
        $tx = fn (string $type, int $amount, ?int $loanId = null, string $at = '2026-06-05 10:00:00') => TokenTransaction::factory()->create([
            'user_id' => $this->borrower->id,
            'type' => $type,
            'amount' => $amount,
            'loan_id' => $loanId,
            'created_at' => $at,
        ]);
        $loan = $this->loan();

        $tx('PURCHASE', 50);
        $tx('BONUS_GRANT', 10);
        $tx('BORROW', -12);
        $tx('BORROW', -8);
        $tx('REFUND', 8, $loan->id); // cancelled loan, tokens back
        $tx('EXTENSION', -3);
        $tx('RESERVATION', -1);
        $tx('LATE_FEE', -2);
        $tx('DEPOSIT_FORFEIT', -5);
        $tx('BONUS_EXPIRE', -4);
        $tx('WITHDRAWAL', -20);
        $tx('REFUND', -6); // paid out on membership cancellation
        $tx('DEPOSIT_BLOCK', -5); // holds only
        $tx('DEPOSIT_RELEASE', 5);
        $tx('PURCHASE', 99, null, '2026-04-01 10:00:00'); // outside

        $this->fetch('30d')
            ->assertJsonPath('token_flow.purchased', 50)
            ->assertJsonPath('token_flow.bonus_granted', 10)
            ->assertJsonPath('token_flow.spent_by_type', [
                'BORROW' => 20, 'EXTENSION' => 3, 'RESERVATION' => 1, 'LATE_FEE' => 2, 'DEPOSIT_FORFEIT' => 5,
            ])
            ->assertJsonPath('token_flow.spent', 31 - 8)
            ->assertJsonPath('token_flow.expired', 4)
            ->assertJsonPath('token_flow.returned', 26);
    }

    public function test_tokens_circulating_today_with_their_value(): void
    {
        $lot = fn (string $kind, int $remaining, int $unitCents, ?string $expiredAt = null, string $source = 'PURCHASE') => TokenLot::create([
            'user_id' => $this->borrower->id,
            'kind' => $kind,
            'source' => $source,
            'amount' => 50,
            'remaining' => $remaining,
            'unit_cents' => $unitCents,
            'acquired_at' => '2026-05-01 10:00:00',
            'expired_at' => $expiredAt,
        ]);
        $lot(TokenLot::KIND_NORMAL, 20, 50);
        $lot(TokenLot::KIND_NORMAL, 10, 45);
        $lot(TokenLot::KIND_NORMAL, 0, 50); // used up
        $lot(TokenLot::KIND_NORMAL, 8, 0, null, 'LEGACY'); // carried over, worth nothing
        $lot(TokenLot::KIND_BONUS, 7, 0);
        $lot(TokenLot::KIND_BONUS, 5, 0, '2026-06-01 00:00:00'); // expired

        $this->fetch()->assertJsonPath('token_flow.circulating', [
            'normal' => 38,
            'legacy' => 8,
            'bonus' => 7,
            'normal_value_cents' => 20 * 50 + 10 * 45,
        ]);
    }

    // ── Range "all" & privacy ──────────────────────────────────────────

    public function test_all_range_starts_at_first_activity_without_previous_period(): void
    {
        $this->loan(['start_date' => '2023-11-20']);

        $response = $this->fetch('all')
            ->assertJsonPath('from', '2023-11-20')
            ->assertJsonPath('bucket', 'month')
            ->assertJsonPath('kpis.loans.value', 1)
            ->assertJsonPath('kpis.loans.previous', null)
            ->assertJsonPath('previous_from', null);

        /** @var list<array{start: string, value: int}> $series */
        $series = $response->json('loans.series.single');
        $this->assertSame('2023-11-01', $series[0]['start']);
        $this->assertSame(1, $series[0]['value']);
        $this->assertSame('2026-06-01', end($series)['start']);
    }

    public function test_response_contains_no_personal_data(): void
    {
        $person = User::factory()->member()->create([
            'name' => 'Erika Mustermann',
            'email' => 'erika@example.test',
            'created_at' => '2026-06-10 09:00:00',
            'last_seen_at' => now(),
        ]);
        $this->loan(['start_date' => '2026-06-01', 'user_id' => $person->id]);

        $content = (string) $this->fetch('30d')->getContent();

        $this->assertStringNotContainsString('Erika', $content);
        $this->assertStringNotContainsString('erika@example.test', $content);
        $this->assertStringNotContainsString('user_id', $content);
    }
}
