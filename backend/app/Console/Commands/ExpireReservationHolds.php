<?php

namespace App\Console\Commands;

use App\Services\ReservationQueue;
use Illuminate\Console\Command;

/**
 * A member notified about a free copy who has not borrowed it within
 * `reservation_hold_days` loses the reservation; the copy goes to the next
 * member in line (terms § 6).
 */
class ExpireReservationHolds extends Command
{
    protected $signature = 'reservations:expire-holds';

    protected $description = 'Ends reservation holds that ran out and hands the copies to the next member in line';

    public function handle(ReservationQueue $queue): int
    {
        $count = $queue->expireHolds();
        $this->info("Expired {$count} reservation hold(s).");

        return self::SUCCESS;
    }
}
