<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'address' => $this->address,
            'street' => $this->street,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'date_of_birth' => $this->date_of_birth?->format('Y-m-d'),
            'role' => $this->role,
            'status' => $this->status,
            'newsletter_opt_in' => $this->newsletter_opt_in,
            'terms_accepted_at' => $this->terms_accepted_at,
            'terms_version' => $this->terms_version,
            'tokens' => $this->tokens,
            'bonus_tokens' => $this->bonus_tokens,
            // Active bonus lots (earliest expiry first) — only queried when there is any bonus
            'bonus_lots' => $this->bonus_tokens > 0
                ? $this->bonusLots->map(fn ($lot) => [
                    'remaining' => $lot->remaining,
                    'expires_at' => $lot->expires_at,
                ])->values()
                : [],
            'tokens_blocked' => $this->tokens_blocked,
            // Unpaid late fee; blocks borrowing, reserving and extending
            'token_debt' => $this->token_debt,
            'membership_expires_at' => $this->membership_expires_at,
            'is_member' => $this->isMember(),
            'email_verified_at' => $this->email_verified_at,
            'created_at' => $this->created_at,
            'deleted_at' => $this->deleted_at,
            'anonymized_at' => $this->anonymized_at,
        ];
    }
}
