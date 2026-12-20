<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SparringParticipantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user('sanctum') ?? $request->user();
        $postHostId = $this->relationLoaded('sparringPost')
            ? $this->sparringPost?->host_user_id
            : null;

        $canViewContact = $viewer && (
            (int) $viewer->id === (int) $this->user_id
            || ($postHostId !== null && (int) $viewer->id === (int) $postHostId)
            || $viewer->isAdmin()
        );

        return [
            'id' => $this->id,
            'sparring_post_id' => (int) $this->sparring_post_id,
            'user_id' => (int) $this->user_id,
            'participant_name' => $this->participant_name,
            'contact_phone' => $this->when($canViewContact, $this->contact_phone),
            'message' => $this->message,
            'status' => $this->status,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
