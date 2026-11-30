<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use App\Services\ReservationQueue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Reservation */
class ReservationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'game' => new GameResource($this->whenLoaded('game')),
            'user' => new UserResource($this->whenLoaded('user')),
            'position' => $this->position,
            'notified_at' => $this->notified_at,
            // A free copy is held for this member until then (terms § 6)
            'held_until' => $this->notified_at !== null
                ? app(ReservationQueue::class)->deadline($this->notified_at)->toIso8601String()
                : null,
            'created_at' => $this->created_at,
        ];
    }
}
