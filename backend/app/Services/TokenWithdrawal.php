<?php

namespace App\Services;

use App\Models\TokenLot;
use App\Models\TokenPurchase;
use App\Models\TokenTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Withdrawal from a token purchase (terms § 11): within the withdrawal period
 * and only while the whole package is unused, the purchase is undone — the
 * tokens leave the wallet and Mollie pays the full price back on the same
 * payment method, without processing fee. Anything else goes through the
 * membership cancellation (§ 10).
 */
class TokenWithdrawal
{
    public const BLOCK_PERIOD_OVER = 'period_over';

    public const BLOCK_USED = 'used';

    public const BLOCK_DEPOSIT = 'deposit';

    public const BLOCK_NOT_WITHDRAWABLE = 'not_withdrawable';

    public function __construct(
        private TokenWallet $wallet,
        private MollieClient $mollie,
    ) {}

    /** Last moment a purchase can be withdrawn, or null if it never could. */
    public function deadline(TokenPurchase $purchase): ?Carbon
    {
        /** @var Carbon|null $captured */
        $captured = $purchase->captured_at;

        return $captured?->copy()->addDays(config()->integer('membership.withdrawal_days'))->endOfDay();
    }

    /** Why the purchase cannot be withdrawn right now, or null if it can. */
    public function blockReason(TokenPurchase $purchase, User $user): ?string
    {
        if ($purchase->status !== 'COMPLETED' || $purchase->withdrawn_at !== null
            || $purchase->provider !== 'mollie' || $purchase->provider_payment_id === null) {
            return self::BLOCK_NOT_WITHDRAWABLE;
        }

        $deadline = $this->deadline($purchase);
        if ($deadline === null || $deadline->isPast()) {
            return self::BLOCK_PERIOD_OVER;
        }

        $lot = $this->lot($purchase);
        if ($lot === null || $lot->remaining !== $lot->amount) {
            return self::BLOCK_USED;
        }

        // The package's tokens are needed to cover a blocked deposit (balance read fresh)
        if (($user->fresh() ?? $user)->freeTokens() < $lot->amount) {
            return self::BLOCK_DEPOSIT;
        }

        return null;
    }

    public function withdraw(TokenPurchase $purchase, User $user): TokenPurchase
    {
        return DB::transaction(function () use ($purchase, $user) {
            /** @var TokenPurchase $locked */
            $locked = TokenPurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $user->refresh();

            $reason = $this->blockReason($locked, $user);
            if ($reason !== null) {
                throw new RuntimeException($reason);
            }

            /** @var TokenLot $lot */
            $lot = $this->lot($locked);
            $this->wallet->withdrawLot($user, $lot);

            $locked->update(['status' => 'REFUNDED', 'withdrawn_at' => now()]);
            TokenTransaction::create([
                'user_id' => $user->id,
                'token_purchase_id' => $locked->id,
                'token_lot_id' => $lot->id,
                'type' => 'WITHDRAWAL',
                'amount' => -$lot->amount,
                'description' => "Widerruf Token-Kauf ({$lot->amount} Token)",
            ]);

            // Last step: if Mollie refuses, everything above is rolled back
            /** @var string $paymentId */
            $paymentId = $locked->provider_payment_id;
            $this->mollie->refundPayment(
                $paymentId,
                $locked->price_cents,
                $locked->currency,
                "Widerruf Token-Kauf ({$lot->amount} Token)",
            );

            return $locked;
        });
    }

    private function lot(TokenPurchase $purchase): ?TokenLot
    {
        return TokenLot::where('token_purchase_id', $purchase->id)->first();
    }
}
