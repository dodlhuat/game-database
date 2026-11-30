<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Models\LoanSetting;
use App\Models\PackageLoan;
use App\Models\User;
use App\Services\TokenWallet;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Late fee per started week past the due date (terms § 9). Runs nightly and
 * only books the weeks that are new since the last run, so it can be run
 * again any time without charging twice. A confirmed return stops the fee.
 */
class ChargeLateFees extends Command
{
    protected $signature = 'loans:charge-late-fees';

    protected $description = 'Charges the late fee for every started week a loan is overdue';

    public function handle(TokenWallet $wallet): int
    {
        $fee = LoanSetting::instance()->late_fee_tokens;
        if ($fee <= 0) {
            $this->info('Late fee is 0, nothing charged.');

            return self::SUCCESS;
        }

        $charged = 0;
        $today = Carbon::today();
        $notAdmin = fn (Builder $q) => $q->where('role', '!=', 'ADMIN');

        Loan::whereIn('status', Loan::OPEN_STATUSES)
            ->handedOut()
            ->where('due_date', '<', $today)
            ->whereHas('user', $notAdmin)
            ->with(['user', 'copy.game'])
            ->each(function (Loan $loan) use ($wallet, $fee, $today, &$charged) {
                $charged += $this->charge($wallet, $loan, $fee, $today, $loan->copy->game->title ?? 'Spiel', $loan->id);
            });

        PackageLoan::whereIn('status', ['ACTIVE', 'OVERDUE'])
            ->whereNull('returned_at')
            ->where(fn (Builder $q) => $q->whereNull('pickup_event_id')->orWhereNotNull('handed_out_at'))
            ->where('due_date', '<', $today)
            ->whereHas('user', $notAdmin)
            ->with(['user', 'package'])
            ->each(function (PackageLoan $loan) use ($wallet, $fee, $today, &$charged) {
                $charged += $this->charge($wallet, $loan, $fee, $today, 'Paket '.($loan->package->name ?? ''), null);
            });

        $this->info("Charged {$charged} late fee week(s).");

        return self::SUCCESS;
    }

    /** Books the weeks not charged yet. Returns how many weeks were new. */
    private function charge(TokenWallet $wallet, Loan|PackageLoan $loan, int $fee, Carbon $today, string $title, ?int $loanId): int
    {
        $weeks = (int) ceil($loan->due_date->diffInDays($today) / 7);
        $new = $weeks - $loan->late_fee_weeks;
        if ($new <= 0) {
            return 0;
        }

        /** @var User $user */
        $user = $loan->user;

        DB::transaction(function () use ($wallet, $loan, $user, $fee, $new, $weeks, $title, $loanId) {
            $loan->update(['late_fee_weeks' => $weeks]);
            $label = $new === 1 ? "{$weeks}. Woche" : ($weeks - $new + 1).".–{$weeks}. Woche";
            $wallet->charge($user, $new * $fee, 'LATE_FEE', "Verspätungsgebühr: {$title} ({$label})", $loanId);
        });

        return $new;
    }
}
