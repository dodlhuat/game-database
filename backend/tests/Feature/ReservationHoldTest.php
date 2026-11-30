<?php

namespace Tests\Feature;

use App\Models\Copy;
use App\Models\Game;
use App\Models\Loan;
use App\Models\LoanSetting;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ReservationAvailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Terms § 6: a notified member gets the free copy held for a few days. */
class ReservationHoldTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;

    private Copy $copy;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        LoanSetting::factory()->create(['reservation_hold_days' => 7, 'deposit_pct_very_good' => 0, 'deposit_pct_good' => 0]);
        $this->game = Game::factory()->create();
        $this->copy = Copy::factory()->create(['game_id' => $this->game->id, 'condition' => 'REVIEW']);
    }

    private function member(): User
    {
        return User::factory()->member()->create(['tokens' => 30]);
    }

    private function reserve(User $user, int $position): Reservation
    {
        return Reservation::create(['game_id' => $this->game->id, 'user_id' => $user->id, 'position' => $position]);
    }

    /** The returned copy passes the check and is free again. */
    private function releaseCopy(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson("/api/admin/copies/{$this->copy->id}/approve", ['condition' => 'GOOD'])
            ->assertOk();
    }

    public function test_the_first_in_line_is_notified_with_a_deadline_and_others_cannot_borrow(): void
    {
        $first = $this->member();
        $second = $this->member();
        $this->reserve($first, 1);
        $this->reserve($second, 2);

        $this->releaseCopy();

        Notification::assertSentTo($first, ReservationAvailable::class);
        Notification::assertNotSentTo($second, ReservationAvailable::class);

        $outsider = $this->member();
        $this->actingAs($outsider)->postJson('/api/loans', ['copy_id' => $this->copy->id])->assertStatus(422);
        $this->actingAs($outsider)->getJson("/api/games/{$this->game->slug}")
            ->assertJsonPath('data.available_copies_count', 0);

        $this->actingAs($first)->getJson('/api/reservations')
            ->assertJsonPath('data.0.held_until', fn ($v) => is_string($v));
    }

    public function test_borrowing_fulfils_the_reservation(): void
    {
        $first = $this->member();
        $this->reserve($first, 1);
        $this->releaseCopy();

        $this->actingAs($first)->getJson("/api/games/{$this->game->slug}")
            ->assertJsonPath('data.available_copies_count', 1);
        $this->actingAs($first)->postJson('/api/loans', ['copy_id' => $this->copy->id])->assertCreated();

        $this->assertDatabaseMissing('reservations', ['user_id' => $first->id]);
    }

    public function test_cancelling_a_held_reservation_hands_the_copy_on(): void
    {
        $first = $this->member();
        $second = $this->member();
        $held = $this->reserve($first, 1);
        $this->reserve($second, 2);
        $this->releaseCopy();

        $this->actingAs($first)->deleteJson("/api/reservations/{$held->id}")->assertOk();

        Notification::assertSentTo($second, ReservationAvailable::class);
        $this->assertSame(1, Reservation::where('user_id', $second->id)->value('position'));
    }

    public function test_an_expired_hold_ends_and_moves_on(): void
    {
        $first = $this->member();
        $second = $this->member();
        $this->reserve($first, 1);
        $this->reserve($second, 2);
        $this->releaseCopy();

        $this->travel(7)->days();
        $this->artisan('reservations:expire-holds')->assertSuccessful();
        $this->assertDatabaseHas('reservations', ['user_id' => $first->id]);

        $this->travel(1)->days();
        $this->artisan('reservations:expire-holds')->assertSuccessful();

        $this->assertDatabaseMissing('reservations', ['user_id' => $first->id]);
        Notification::assertSentTo($second, ReservationAvailable::class);
    }

    public function test_a_second_free_copy_stays_open_to_everyone(): void
    {
        $first = $this->member();
        $this->reserve($first, 1);
        $this->releaseCopy();
        $other = Copy::factory()->create(['game_id' => $this->game->id, 'condition' => 'GOOD']);

        $this->actingAs($this->member())->postJson('/api/loans', ['copy_id' => $other->id])->assertCreated();

        // the held copy is still there for the first in line
        $this->actingAs($first)->postJson('/api/loans', ['copy_id' => $this->copy->id])->assertCreated();
    }

    public function test_cancelling_the_membership_ends_all_reservations(): void
    {
        $member = $this->member();
        $next = $this->member();
        $this->reserve($member, 1);
        $this->reserve($next, 2);
        $this->releaseCopy();

        $this->actingAs($member)->postJson('/api/membership/cancel', ['confirm' => true])
            ->assertSuccessful();

        $this->assertDatabaseMissing('reservations', ['user_id' => $member->id]);
        Notification::assertSentTo($next, ReservationAvailable::class);
    }

    public function test_nobody_waiting_means_no_hold(): void
    {
        Loan::factory()->returned()->create(['copy_id' => $this->copy->id]);
        $this->releaseCopy();

        $this->actingAs($this->member())->postJson('/api/loans', ['copy_id' => $this->copy->id])->assertCreated();
    }
}
