<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * An unpaid late fee blocks borrowing, reserving and extending (terms § 9)
     * until new tokens settle it. Null when the member may go on.
     */
    protected function tokenDebtResponse(User $user): ?JsonResponse
    {
        if ($user->isAdmin() || ! $user->hasTokenDebt()) {
            return null;
        }

        return response()->json([
            'message' => "Du hast eine offene Verspätungsgebühr von {$user->token_debt} Token. Lade Token auf, um wieder ausleihen, reservieren und verlängern zu können.",
            'reason' => 'token_debt',
            'token_debt' => $user->token_debt,
        ], 402);
    }
}
