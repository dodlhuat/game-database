<?php

namespace App\Services;

use App\Models\Copy;
use App\Models\Game;
use App\Models\LoanSetting;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ReservationAvailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The waiting list of a game (terms § 6). When a copy becomes free, the first
 * member in line is notified and the copy is held for them for
 * `reservation_hold_days`: nobody else can borrow it in that time. A hold ends
 * when the member borrows the game, cancels, or lets it run out — then the
 * next member in line gets the copy.
 *
 * "Held" is counted, not stored per copy: a game has as many held copies as
 * it has notified reservations.
 */
class ReservationQueue
{
    /** Copies that are lendable and not out on a loan. */
    public function freeCopies(int $gameId): int
    {
        return Copy::where('game_id', $gameId)
            ->whereNotIn('condition', ['LOCKED', 'REVIEW', 'DAMAGED'])
            ->whereDoesntHave('activeLoans')
            ->count();
    }

    /** Notified reservations, i.e. copies held for someone — optionally not counting one member. */
    public function holds(int $gameId, ?int $exceptUserId = null): int
    {
        return Reservation::where('game_id', $gameId)
            ->whereNotNull('notified_at')
            ->when($exceptUserId !== null, fn ($q) => $q->where('user_id', '!=', $exceptUserId))
            ->count();
    }

    /** Whether every free copy is held for other members. */
    public function heldForOthers(int $gameId, int $userId): bool
    {
        return $this->freeCopies($gameId) <= $this->holds($gameId, $userId);
    }

    /**
     * Free copies minus the ones held for others, per game: what the catalogue
     * shows as available to this viewer.
     *
     * @param  Collection<int, Game>  $games  games loaded with `available_copies_count`
     * @param  int|string|null  $viewerId  the logged-in member, as the auth guard hands it out
     */
    public function applyHolds(Collection $games, int|string|null $viewerId): void
    {
        $ids = $games->pluck('id')->all();
        if ($ids === []) {
            return;
        }

        $holds = Reservation::whereIn('game_id', $ids)
            ->whereNotNull('notified_at')
            ->when($viewerId !== null, fn ($q) => $q->where('user_id', '!=', $viewerId))
            ->get(['game_id'])
            ->countBy(fn (Reservation $reservation) => $reservation->game_id);

        foreach ($games as $game) {
            $held = $holds->get($game->id, 0);
            if ($held > 0) {
                $game->available_copies_count = max(0, (int) $game->available_copies_count - $held);
            }
        }
    }

    /** The last moment a notified member can still borrow the held copy. */
    public function deadline(Carbon $notifiedAt): Carbon
    {
        return $notifiedAt->copy()->addDays(LoanSetting::instance()->reservation_hold_days)->endOfDay();
    }

    /**
     * Takes a reservation off the list and closes the gap behind it. Call
     * fill() afterwards (outside any transaction) so a freed hold moves on.
     */
    public function remove(Reservation $reservation): void
    {
        Reservation::where('game_id', $reservation->game_id)
            ->where('position', '>', $reservation->position)
            ->decrement('position');

        $reservation->delete();
    }

    /** Removes the member's reservation for a game they are borrowing now. */
    public function fulfil(int $gameId, int $userId): void
    {
        $reservation = Reservation::where('game_id', $gameId)->where('user_id', $userId)->first();
        if ($reservation) {
            $this->remove($reservation);
        }
    }

    /**
     * Hands free copies that nobody holds to the next members in line and
     * tells them. Safe to call any time; does nothing when there is no free
     * copy or nobody waiting.
     */
    public function fill(int $gameId): void
    {
        $free = $this->freeCopies($gameId) - $this->holds($gameId);

        $next = Reservation::where('game_id', $gameId)
            ->whereNull('notified_at')
            ->orderBy('position')
            ->with(['user', 'game'])
            ->limit(max(0, $free))
            ->get();

        foreach ($next as $reservation) {
            $notifiedAt = now();
            $reservation->update(['notified_at' => $notifiedAt]);

            try {
                /** @var User|null $user */
                $user = $reservation->user;
                /** @var Game $game */
                $game = $reservation->game;
                $user?->notify(new ReservationAvailable($game, $this->deadline($notifiedAt)));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Ends holds whose time ran out, and hands their copies on.
     *
     * @return int number of expired reservations
     */
    public function expireHolds(): int
    {
        $days = LoanSetting::instance()->reservation_hold_days;

        $expired = Reservation::whereNotNull('notified_at')
            ->where('notified_at', '<', now()->subDays($days)->startOfDay())
            ->orderBy('game_id')
            ->orderBy('position')
            ->get();

        foreach ($expired as $reservation) {
            $this->remove($reservation);
        }

        foreach ($expired->map(fn (Reservation $r) => $r->game_id)->unique() as $gameId) {
            $this->fill($gameId);
        }

        return $expired->count();
    }

    /** Membership cancelled: the member leaves every waiting list. */
    public function removeAllFor(User $user): void
    {
        $reservations = Reservation::where('user_id', $user->id)->get();

        foreach ($reservations as $reservation) {
            $this->remove($reservation);
        }

        foreach ($reservations->map(fn (Reservation $r) => $r->game_id)->unique() as $gameId) {
            $this->fill($gameId);
        }
    }
}
