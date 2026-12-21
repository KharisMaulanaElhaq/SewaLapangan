<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VenueReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => (int) $this->booking_id,
            'venue_id' => (int) $this->venue_id,
            'court_id' => (int) $this->court_id,
            'court_name' => $this->whenLoaded('court', fn () => $this->court->name),
            'rating' => (int) $this->rating,
            'comment' => $this->comment,
            'owner_reply' => $this->owner_reply,
            'replied_at' => $this->replied_at?->toIso8601String(),
            'is_verified_booking' => true,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'court' => $this->whenLoaded('court', fn () => [
                'id' => $this->court->id,
                'name' => $this->court->name,
                'sport_type' => $this->court->sport_type,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
