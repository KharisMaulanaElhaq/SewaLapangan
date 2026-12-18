<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $confirmedCount = $this->confirmed_registrations_count
            ?? ($this->relationLoaded('confirmedRegistrations') ? $this->confirmedRegistrations->count() : $this->confirmedRegistrations()->count());

        $activeCount = $this->active_registrations_count
            ?? ($this->relationLoaded('activeRegistrations') ? $this->activeRegistrations->count() : $this->activeRegistrations()->count());

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'sport_type' => $this->sport_type,
            'event_type' => $this->event_type,
            'competition_format' => $this->competition_format,
            'format_label' => $this->format_label,
            'participant_type' => $this->participant_type,
            'min_team_members' => $this->min_team_members,
            'max_team_members' => $this->max_team_members,
            'description' => $this->description,
            'rules' => $this->rules,
            'prize_info' => $this->prize_info,
            'banner_url' => $this->banner_url,
            'is_free' => (bool) $this->is_free,
            'registration_fee' => (float) $this->registration_fee,
            'is_refundable' => (bool) $this->is_refundable,
            'cancel_free_hours' => $this->cancel_free_hours,
            'cancel_refund_percent' => $this->cancel_refund_percent,
            'max_participants' => $this->max_participants,
            'confirmed_participants_count' => (int) $confirmedCount,
            'active_participants_count' => (int) $activeCount,
            'remaining_quota' => max(0, (int) $this->max_participants - (int) $activeCount),
            'registration_open_at' => $this->registration_open_at?->toIso8601String(),
            'registration_close_at' => $this->registration_close_at?->toIso8601String(),
            'start_at' => $this->start_at?->toIso8601String(),
            'end_at' => $this->end_at?->toIso8601String(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'venue' => $this->whenLoaded('venue', fn () => [
                'id' => $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
                'address' => $this->venue->address,
                'phone' => $this->venue->phone,
            ]),
            'court_schedules' => $this->whenLoaded('courtSchedules', fn () => $this->courtSchedules->map(fn ($s) => [
                'id' => $s->id,
                'court_id' => $s->court_id,
                'court_name' => $s->court?->name,
                'sport_type' => $s->court?->sport_type,
                'start_at' => $s->start_at?->toIso8601String(),
                'end_at' => $s->end_at?->toIso8601String(),
                'session_label' => $s->session_label,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
