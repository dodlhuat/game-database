<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\TokenPurchase;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\TokenWithdrawal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class TokenController extends Controller
{
    public function __construct(
        private PaymentService $payments,
        private TokenWithdrawal $withdrawals,
    ) {}

    /**
     * Public price list for the token packages — token amount + price, read
     * straight from config('tokens.packages') so the frontend never has to
     * hardcode prices. A signed-in admin also gets the test package. The
     * route is public, so the user comes from the Sanctum token, if any.
     */
    public function packages(): JsonResponse
    {
        $currency = config()->string('tokens.currency');

        $packages = [];
        foreach ($this->priceList($this->viewer()) as $amount => $priceCents) {
            $packages[] = [
                'amount' => $amount,
                'price_cents' => $priceCents,
                'currency' => $currency,
                'test' => $amount === $this->testAmount(),
            ];
        }

        return response()->json(['data' => $packages]);
    }

    /**
     * Opens a Mollie checkout for a token package. The price is looked up
     * server-side from config('tokens.packages') — the client only ever
     * picks a token amount, never a price. Tokens are credited once Mollie
     * reports the payment as paid (return page or webhook).
     */
    public function checkout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $packages = $this->priceList($user);

        $request->validate([
            'amount' => ['required', 'integer', Rule::in(array_keys($packages))],
        ]);

        if (! $user->isMember() && ! $user->isAdmin()) {
            return response()->json(['message' => 'Nur Mitglieder können Token kaufen.'], 403);
        }

        $amount = $request->integer('amount');

        $purchase = TokenPurchase::create([
            'user_id' => $user->id,
            'provider' => 'mollie',
            'token_amount' => $amount,
            'price_cents' => $packages[$amount],
            'currency' => config()->string('tokens.currency'),
            'status' => 'CREATED',
        ]);

        try {
            $label = $amount === $this->testAmount() ? "{$amount} Token (Testpaket)" : "{$amount} Token";
            $checkoutUrl = $this->payments->startCheckout($purchase, "AUA Spieleausleihe · {$label}");
        } catch (Throwable $e) {
            report($e);
            $purchase->update(['status' => 'FAILED']);

            return response()->json(['message' => 'Zahlung konnte nicht vorbereitet werden.'], 502);
        }

        return response()->json(['checkoutUrl' => $checkoutUrl, 'id' => $purchase->id]);
    }

    /**
     * The member's completed token purchases of the withdrawal period, with
     * whether each can still be withdrawn and until when.
     */
    public function purchases(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $purchases = TokenPurchase::where('user_id', $user->id)
            ->whereIn('status', ['COMPLETED', 'REFUNDED'])
            ->where('captured_at', '>=', now()->subDays(config()->integer('membership.withdrawal_days') + 1))
            ->orderByDesc('captured_at')
            ->get();

        return response()->json(['data' => $purchases->map(fn (TokenPurchase $p) => [
            'id' => $p->id,
            'token_amount' => $p->token_amount,
            'price_cents' => $p->price_cents,
            'currency' => $p->currency,
            'purchased_at' => $p->captured_at?->toIso8601String(),
            'withdrawn_at' => $p->withdrawn_at?->toIso8601String(),
            'withdrawable_until' => $this->withdrawals->deadline($p)?->toIso8601String(),
            'block_reason' => $this->withdrawals->blockReason($p, $user),
        ])->values()]);
    }

    /** Withdraws a token purchase: tokens out, full price back via Mollie. */
    public function withdraw(Request $request, TokenPurchase $purchase): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($purchase->user_id !== $user->id) {
            return response()->json(['message' => 'Kauf nicht gefunden.'], 404);
        }

        $messages = [
            TokenWithdrawal::BLOCK_PERIOD_OVER => 'Die Widerrufsfrist für diesen Kauf ist abgelaufen.',
            TokenWithdrawal::BLOCK_USED => 'Aus diesem Paket wurden bereits Token verwendet. Eine Erstattung ist nur über die Kündigung möglich.',
            TokenWithdrawal::BLOCK_DEPOSIT => 'Token aus diesem Paket sind gerade als Kaution blockiert. Ein Widerruf ist nach der Rückgabeprüfung möglich.',
            TokenWithdrawal::BLOCK_NOT_WITHDRAWABLE => 'Dieser Kauf kann nicht widerrufen werden.',
        ];

        $reason = $this->withdrawals->blockReason($purchase, $user);
        if ($reason !== null) {
            return response()->json(['message' => $messages[$reason], 'reason' => $reason], 422);
        }

        try {
            $this->withdrawals->withdraw($purchase, $user);
        } catch (RuntimeException $e) {
            if (isset($messages[$e->getMessage()])) {
                return response()->json(['message' => $messages[$e->getMessage()], 'reason' => $e->getMessage()], 422);
            }
            report($e);

            return response()->json(['message' => 'Die Erstattung konnte gerade nicht veranlasst werden. Bitte versuche es später erneut.'], 502);
        }

        $user->refresh();

        return response()->json([
            'message' => 'Kauf widerrufen. Der Betrag wird auf dein ursprüngliches Zahlungsmittel zurückerstattet.',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Token amount => price in cents of what this user may buy: the regular
     * packages, plus the test package for admins.
     *
     * @return array<int, int>
     */
    private function priceList(?User $user): array
    {
        $packages = [];
        foreach (array_keys(config()->array('tokens.packages')) as $amount) {
            $packages[(int) $amount] = config()->integer("tokens.packages.{$amount}");
        }

        if ($user?->isAdmin()) {
            $packages[$this->testAmount()] = config()->integer('tokens.test_package.price_cents');
        }

        return $packages;
    }

    private function testAmount(): int
    {
        return config()->integer('tokens.test_package.amount');
    }

    /** The signed-in user on a public route, from the Sanctum token if one was sent. */
    private function viewer(): ?User
    {
        $user = auth('sanctum')->user();

        return $user instanceof User ? $user : null;
    }
}
