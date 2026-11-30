<?php

namespace App\Services;

use App\Models\TokenLot;
use App\Models\TokenTransaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Single place that changes token balances.
 *
 * `users.tokens` is the cached sum of normal tokens, `users.bonus_tokens` the
 * cached sum of non-expired bonus tokens. Both are backed by `token_lots`.
 * Tokens that exist on `users.tokens` without a lot (e.g. set directly) are
 * treated as worthless legacy tokens and are spent first.
 */
class TokenWallet
{
    /**
     * Credit normal tokens as a new lot. `$unitCents` is what one token cost
     * and decides how much is refunded when the membership is cancelled.
     */
    public function grantTokens(
        User $user,
        int $amount,
        string $source,
        int $unitCents,
        ?CarbonInterface $refundableAfter = null,
        ?int $purchaseId = null,
    ): TokenLot {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be positive.');
        }

        return DB::transaction(function () use ($user, $amount, $source, $unitCents, $refundableAfter, $purchaseId) {
            $lot = TokenLot::create([
                'user_id' => $user->id,
                'token_purchase_id' => $purchaseId,
                'kind' => TokenLot::KIND_NORMAL,
                'source' => $source,
                'amount' => $amount,
                'remaining' => $amount,
                'unit_cents' => $unitCents,
                'acquired_at' => now(),
                'refundable_after' => $refundableAfter,
            ]);

            User::whereKey($user->id)->increment('tokens', $amount);
            $user->refresh();
            $this->settleDebt($user);

            return $lot;
        });
    }

    /** Credit bonus tokens that expire at `$expiresAt`. */
    public function grantBonus(User $user, int $amount, string $source, CarbonInterface $expiresAt, ?string $description = null): TokenLot
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be positive.');
        }

        return DB::transaction(function () use ($user, $amount, $source, $expiresAt, $description) {
            $lot = TokenLot::create([
                'user_id' => $user->id,
                'kind' => TokenLot::KIND_BONUS,
                'source' => $source,
                'amount' => $amount,
                'remaining' => $amount,
                'unit_cents' => 0,
                'acquired_at' => now(),
                'expires_at' => $expiresAt,
            ]);

            User::whereKey($user->id)->increment('bonus_tokens', $amount);

            TokenTransaction::create([
                'user_id' => $user->id,
                'token_lot_id' => $lot->id,
                'type' => 'BONUS_GRANT',
                'amount' => $amount,
                'description' => $description ?? 'Bonus-Token',
            ]);

            $user->refresh();
            $this->settleDebt($user);

            return $lot;
        });
    }

    /**
     * Consume tokens: bonus first (earliest expiry), then normal tokens
     * (worthless legacy first, then oldest lot). Callers must check the
     * balance beforehand.
     *
     * Returns a receipt of what was taken from where, so a later refund can
     * put every token back into the lot it came from (see restore()).
     *
     * @return list<array{lot_id: int|null, amount: int}>
     */
    public function spend(User $user, int $amount): array
    {
        if ($amount <= 0) {
            return [];
        }

        /** @var list<array{lot_id: int|null, amount: int}> $receipt */
        $receipt = DB::transaction(function () use ($user, $amount) {
            $receipt = [];
            /** @var User $locked */
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->tokens + $locked->bonus_tokens < $amount) {
                throw new RuntimeException('Insufficient tokens.');
            }

            $left = $amount;
            $bonusUsed = 0;
            $normalUsed = 0;

            $bonusLots = TokenLot::where('user_id', $locked->id)
                ->where('kind', TokenLot::KIND_BONUS)
                ->where('remaining', '>', 0)
                ->whereNull('expired_at')
                ->orderBy('expires_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($bonusLots as $lot) {
                if ($left === 0) {
                    break;
                }
                $take = min($left, $lot->remaining);
                $lot->decrement('remaining', $take);
                $left -= $take;
                $bonusUsed += $take;
                $receipt[] = ['lot_id' => $lot->id, 'amount' => $take];
            }

            if ($left > 0) {
                $normalLots = TokenLot::where('user_id', $locked->id)
                    ->where('kind', TokenLot::KIND_NORMAL)
                    ->where('remaining', '>', 0)
                    ->orderBy('acquired_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                // Tokens without a lot are worthless legacy tokens: spend them first.
                $legacy = max(0, $locked->tokens - (int) $normalLots->sum(fn (TokenLot $lot) => $lot->remaining));
                $take = min($left, $legacy);
                $left -= $take;
                $normalUsed += $take;
                if ($take > 0) {
                    $receipt[] = ['lot_id' => null, 'amount' => $take];
                }

                foreach ($normalLots as $lot) {
                    if ($left === 0) {
                        break;
                    }
                    $take = min($left, $lot->remaining);
                    $lot->decrement('remaining', $take);
                    $left -= $take;
                    $normalUsed += $take;
                    $receipt[] = ['lot_id' => $lot->id, 'amount' => $take];
                }
            }

            if ($bonusUsed > 0) {
                $locked->decrement('bonus_tokens', $bonusUsed);
            }
            if ($normalUsed > 0) {
                $locked->decrement('tokens', $normalUsed);
            }

            return $receipt;
        });

        $user->refresh();

        return $receipt;
    }

    /**
     * Puts tokens back where spend() took them from. Bonus tokens return to
     * their lot and keep its expiry; a lot that has expired in the meantime
     * gets nothing back, as those tokens would be gone by now anyway.
     *
     * @param  list<array{lot_id: int|null, amount: int}>  $receipt
     * @return int tokens actually restored
     */
    public function restore(User $user, array $receipt): int
    {
        $restored = DB::transaction(function () use ($user, $receipt) {
            $normal = 0;
            $bonus = 0;

            foreach ($receipt as $line) {
                $amount = $line['amount'];
                if ($amount <= 0) {
                    continue;
                }
                if ($line['lot_id'] === null) {
                    $normal += $amount; // legacy tokens have no lot

                    continue;
                }

                /** @var TokenLot|null $lot */
                $lot = TokenLot::whereKey($line['lot_id'])->where('user_id', $user->id)->lockForUpdate()->first();
                if (! $lot) {
                    continue;
                }
                if ($lot->kind === TokenLot::KIND_BONUS) {
                    if ($lot->expired_at !== null) {
                        continue;
                    }
                    $lot->increment('remaining', $amount);
                    $bonus += $amount;
                } else {
                    $lot->increment('remaining', $amount);
                    $normal += $amount;
                }
            }

            if ($normal > 0) {
                User::whereKey($user->id)->increment('tokens', $normal);
            }
            if ($bonus > 0) {
                User::whereKey($user->id)->increment('bonus_tokens', $bonus);
            }

            return $normal + $bonus;
        });

        $user->refresh();

        return $restored;
    }

    /**
     * Charges a fee that may exceed the balance (late fees): free tokens pay
     * what they can, the rest is booked as token debt. While a debt is open
     * the member cannot borrow, reserve or extend; settleDebt() clears it as
     * soon as tokens become free again.
     *
     * @return array{paid: int, debt: int}
     */
    public function charge(User $user, int $amount, string $type, string $description, ?int $loanId = null): array
    {
        if ($amount <= 0) {
            return ['paid' => 0, 'debt' => 0];
        }

        $result = DB::transaction(function () use ($user, $amount, $type, $description, $loanId) {
            /** @var User $locked */
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $paid = min($amount, $locked->freeTokens());
            $debt = $amount - $paid;

            if ($paid > 0) {
                $this->spend($locked, $paid);
                TokenTransaction::create([
                    'user_id' => $locked->id,
                    'loan_id' => $loanId,
                    'type' => $type,
                    'amount' => -$paid,
                    'description' => $debt > 0 ? "{$description} – {$debt} Token offen" : $description,
                ]);
            }
            if ($debt > 0) {
                if ($paid === 0) {
                    // Still on record, so the history explains where the debt comes from
                    TokenTransaction::create([
                        'user_id' => $locked->id,
                        'loan_id' => $loanId,
                        'type' => $type,
                        'amount' => 0,
                        'description' => "{$description} – {$debt} Token offen",
                    ]);
                }
                User::whereKey($locked->id)->increment('token_debt', $debt);
            }

            return ['paid' => $paid, 'debt' => $debt];
        });

        $user->refresh();

        return $result;
    }

    /**
     * Pays an open token debt from free tokens, as far as they reach. Called
     * whenever tokens become free: a purchase, a bonus grant, a released deposit.
     */
    public function settleDebt(User $user): int
    {
        $settled = DB::transaction(function () use ($user) {
            /** @var User $locked */
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $take = min($locked->token_debt, $locked->freeTokens());
            if ($take <= 0) {
                return 0;
            }

            $this->spend($locked, $take);
            User::whereKey($locked->id)->decrement('token_debt', $take);
            TokenTransaction::create([
                'user_id' => $locked->id,
                'type' => 'LATE_FEE',
                'amount' => -$take,
                'description' => 'Offene Verspätungsgebühr nachverrechnet',
            ]);

            return $take;
        });

        $user->refresh();

        return $settled;
    }

    /**
     * Takes a purchased lot back out of the wallet (withdrawal of a token
     * purchase). Only a lot nobody has touched can go, and only while its
     * tokens are not needed to cover a blocked deposit.
     */
    public function withdrawLot(User $user, TokenLot $lot): void
    {
        DB::transaction(function () use ($user, $lot) {
            /** @var User $locked */
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            /** @var TokenLot $fresh */
            $fresh = TokenLot::whereKey($lot->id)->lockForUpdate()->firstOrFail();

            if ($fresh->kind !== TokenLot::KIND_NORMAL || $fresh->remaining !== $fresh->amount) {
                throw new RuntimeException('Lot already used.');
            }
            if ($locked->freeTokens() < $fresh->amount) {
                throw new RuntimeException('Tokens are blocked.');
            }

            $fresh->update(['remaining' => 0]);
            $locked->decrement('tokens', $fresh->amount);
        });

        $user->refresh();
    }

    /**
     * Expire all bonus lots that are past their expiry date.
     *
     * @return int number of expired lots
     */
    public function expireBonus(): int
    {
        $count = 0;

        TokenLot::where('kind', TokenLot::KIND_BONUS)
            ->whereNull('expired_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->each(function (TokenLot $lot) use (&$count) {
                DB::transaction(function () use ($lot, &$count) {
                    $fresh = TokenLot::whereKey($lot->id)->lockForUpdate()->first();
                    if (! $fresh || $fresh->expired_at !== null) {
                        return;
                    }

                    $remaining = $fresh->remaining;
                    $fresh->update(['remaining' => 0, 'expired_at' => now()]);

                    if ($remaining > 0) {
                        User::whereKey($fresh->user_id)->decrement('bonus_tokens', $remaining);
                        TokenTransaction::create([
                            'user_id' => $fresh->user_id,
                            'token_lot_id' => $fresh->id,
                            'type' => 'BONUS_EXPIRE',
                            'amount' => -$remaining,
                            'description' => 'Bonus-Token verfallen',
                        ]);
                    }

                    $count++;
                });
            });

        return $count;
    }

    /**
     * Empties the wallet (membership cancellation): all bonus tokens expire,
     * all normal tokens leave the balance as a REFUND transaction. The money
     * side is handled by the caller.
     *
     * @return array{normal: int, bonus: int}
     */
    public function closeAccount(User $user): array
    {
        $result = DB::transaction(function () use ($user) {
            /** @var User $locked */
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $bonus = 0;
            TokenLot::where('user_id', $locked->id)
                ->where('kind', TokenLot::KIND_BONUS)
                ->where('remaining', '>', 0)
                ->whereNull('expired_at')
                ->lockForUpdate()
                ->get()
                ->each(function (TokenLot $lot) use ($locked, &$bonus) {
                    $bonus += $lot->remaining;
                    TokenTransaction::create([
                        'user_id' => $locked->id,
                        'token_lot_id' => $lot->id,
                        'type' => 'BONUS_EXPIRE',
                        'amount' => -$lot->remaining,
                        'description' => 'Bonus-Token verfallen (Kündigung)',
                    ]);
                    $lot->update(['remaining' => 0, 'expired_at' => now()]);
                });

            $normal = $locked->tokens;
            TokenLot::where('user_id', $locked->id)
                ->where('kind', TokenLot::KIND_NORMAL)
                ->where('remaining', '>', 0)
                ->update(['remaining' => 0]);

            if ($normal > 0) {
                TokenTransaction::create([
                    'user_id' => $locked->id,
                    'type' => 'REFUND',
                    'amount' => -$normal,
                    'description' => 'Rückerstattung bei Kündigung',
                ]);
            }

            $locked->update(['tokens' => 0, 'bonus_tokens' => 0]);

            return ['normal' => $normal, 'bonus' => $bonus];
        });

        $user->refresh();

        return $result;
    }
}
