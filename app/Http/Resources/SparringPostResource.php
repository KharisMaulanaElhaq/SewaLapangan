<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SparringPostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user('sanctum') ?? $request->user();
        $isHost = $viewer && (int) $viewer->id === (int) $this->host_user_id;

        $booking = $this->whenLoaded('booking');
        $slots = $this->relationLoaded('booking') && $this->booking?->relationLoaded('bookingSlots')
            ? $this->booking->bookingSlots->sortBy('slot_start')->values()
            : collect();
        $firstSlot = $slots->first();
        $lastSlot = $slots->last();

        return [
            'id' => $this->id,
            'booking_id' => (int) $this->booking_id,
            'host_user_id' => (int) $this->host_user_id,
            'title' => $this->title,
            'match_type' => $this->match_type,
            'match_type_label' => $this->match_type_label,
            'skill_level' => $this->skill_level,
            'skill_level_label' => $this->skill_level_label,
            'needed_slots' => (int) $this->needed_slots,
            'filled_slots' => (int) $this->filled_slots,
            'remaining_slots' => $this->remainingSlots(),
            'cost_per_slot' => (float) $this->cost_per_slot,
            'description' => $this->description,
            'status' => $this->status,
            'host' => $this->whenLoaded('host', fn () => [
                'id' => $this->host->id,
                'name' => $this->host->name,
            ]),
            'schedule' => $this->when($firstSlot !== null, fn () => [
                'date_local' => Carbon::parse($firstSlot->slot_start)->setTimezone('Asia/Jakarta')->format('Y-m-d'),
                'start_time_local' => Carbon::parse($firstSlot->slot_start)->setTimezone('Asia/Jakarta')->format('H:i'),
                'end_time_local' => Carbon::parse($lastSlot->slot_end)->setTimezone('Asia/Jakarta')->format('H:i'),
                'slot_start_iso' => Carbon::parse($firstSlot->slot_start)->utc()->toIso8601String(),
                'slot_end_iso' => Carbon::parse($lastSlot->slot_end)->utc()->toIso8601String(),
                'slots_count' => $slots->count(),
            ]),
            'venue' => $this->when(
                $this->relationLoaded('booking') && $this->booking?->relationLoaded('court') && $this->booking->court?->relationLoaded('venue'),
                fn () => [
                    'id' => $this->booking->court->venue->id,
                    'name' => $this->booking->court->venue->name,
                    'city' => $this->booking->court->venue->city,
                    'address' => $this->booking->court->venue->address,
                ]
            ),
            'court' => $this->when(
                $this->relationLoaded('booking') && $this->booking?->relationLoaded('court'),
                fn () => [
                    'id' => $this->booking->court->id,
                    'name' => $this->booking->court->name,
                    'sport_type' => $this->booking->court->sport_type,
                ]
            ),
            'booking_code' => $this->when($this->relationLoaded('booking'), fn () => $this->booking?->code),
            'accepted_participants' => SparringParticipantResource::collection($this->whenLoaded('acceptedParticipants')),
            'participants' => $this->when(
                $isHost && $this->relationLoaded('participants'),
                fn () => SparringParticipantResource::collection($this->participants)
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
