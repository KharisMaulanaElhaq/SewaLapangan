<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'round_name' => $this->round_name,
            'round_order' => $this->round_order,
            'match_number' => $this->match_number,
            'court' => $this->whenLoaded('court', fn () => $this->court ? [
                'id' => $this->court->id,
                'name' => $this->court->name,
            ] : null),
            'participant_a' => $this->whenLoaded('participantA', fn () => $this->participantA ? [
                'id' => $this->participantA->id,
                'registration_code' => $this->participantA->registration_code,
                'name' => $this->participantA->participant_name,
            ] : null),
            'participant_b' => $this->whenLoaded('participantB', fn () => $this->participantB ? [
                'id' => $this->participantB->id,
                'registration_code' => $this->participantB->registration_code,
                'name' => $this->participantB->participant_name,
            ] : null),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'score_a' => $this->score_a,
            'score_b' => $this->score_b,
            'score_detail' => $this->score_detail,
            'winner_id' => $this->winner_id,
            'winner_name' => $this->whenLoaded('winner', fn () => $this->winner?->participant_name),
            'status' => $this->status,
            'notes' => $this->notes,
        ];
    }
}
