<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventRegistrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'registration_code' => $this->registration_code,
            'event_id' => $this->event_id,
            'user_id' => $this->user_id,
            'participant_name' => $this->participant_name,
            'contact_phone' => $this->contact_phone,
            'team_logo_url' => $this->team_logo_url,
            'group_name' => $this->group_name,
            'notes' => $this->notes,
            'fee_amount' => (float) $this->fee_amount,
            'cancel_free_hours_snapshot' => $this->cancel_free_hours_snapshot,
            'cancel_refund_percent_snapshot' => $this->cancel_refund_percent_snapshot,
            'status' => $this->status,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'refund_amount' => (float) $this->refund_amount,
            'refund_status' => $this->refund_status,
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'refund_reference' => $this->refund_reference,
            'registered_at' => $this->registered_at?->toIso8601String(),
            'members' => $this->whenLoaded('members', fn () => $this->members->map(fn ($m) => [
                'id' => $m->id,
                'member_name' => $m->member_name,
                'member_phone' => $m->member_phone,
                'jersey_number' => $m->jersey_number,
                'role_in_team' => $m->role_in_team,
            ])->values()),
            'event' => $this->whenLoaded('event', fn () => [
                'id' => $this->event->id,
                'title' => $this->event->title,
                'slug' => $this->event->slug,
                'sport_type' => $this->event->sport_type,
                'participant_type' => $this->event->participant_type,
                'start_at' => $this->event->start_at?->toIso8601String(),
                'status' => $this->event->status,
                'venue_name' => $this->event->relationLoaded('venue') ? $this->event->venue?->name : null,
            ]),
            'latest_payment' => $this->whenLoaded('latestPayment', fn () => $this->latestPayment ? [
                'order_id' => $this->latestPayment->order_id,
                'amount' => (float) $this->latestPayment->amount,
                'status' => $this->latestPayment->status,
                'payment_type' => $this->latestPayment->payment_type,
                'snap_token' => $this->latestPayment->snap_token,
                'snap_redirect_url' => $this->latestPayment->snap_redirect_url,
                'paid_at' => $this->latestPayment->paid_at?->toIso8601String(),
            ] : null),
        ];
    }
}
