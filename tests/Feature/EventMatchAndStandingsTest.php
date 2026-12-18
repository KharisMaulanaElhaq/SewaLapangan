<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\Event;
use App\Models\EventCourtSchedule;
use App\Models\EventRegistration;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventMatchAndStandingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengelola_can_generate_matches_record_scores_and_compute_standings_with_rbac(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $pengelola1 = User::factory()->create(['role' => 'pengelola', 'status' => 'active']);
        $pengelola2 = User::factory()->create(['role' => 'pengelola', 'status' => 'active']);
        $u1 = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);
        $u2 = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);
        $u3 = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        $venue = Venue::create([
            'owner_id' => $pengelola1->id,
            'name' => 'Liga Center',
            'slug' => 'liga-center',
            'address' => 'Jl. Olahraga 1',
            'city' => 'Bandung',
            'phone' => '08123456789',
        ]);

        $court = Court::create([
            'venue_id' => $venue->id,
            'name' => 'Lapangan Utama',
            'sport_type' => 'futsal',
            'is_active' => true,
        ]);

        $start = Carbon::now()->addDays(5);
        $event = Event::create([
            'venue_id' => $venue->id,
            'created_by' => $pengelola1->id,
            'title' => 'Bandung Futsal League',
            'slug' => 'bandung-futsal-league',
            'sport_type' => 'futsal',
            'event_type' => 'league',
            'competition_format' => Event::FORMAT_ROUND_ROBIN,
            'participant_type' => Event::PARTICIPANT_INDIVIDUAL,
            'description' => 'Liga round robin.',
            'is_free' => true,
            'registration_fee' => 0,
            'max_participants' => 8,
            'registration_close_at' => $start->copy()->subDay(),
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(6),
            'status' => Event::STATUS_ONGOING,
            'approved_by' => $admin->id,
            'approved_at' => Carbon::now(),
        ]);

        EventCourtSchedule::create([
            'event_id' => $event->id,
            'court_id' => $court->id,
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(6),
        ]);

        $r1 = EventRegistration::create([
            'registration_code' => 'EVT-L1',
            'event_id' => $event->id,
            'user_id' => $u1->id,
            'participant_name' => 'Tim Alpha',
            'contact_phone' => '08120001',
            'status' => EventRegistration::STATUS_CONFIRMED,
            'registered_at' => Carbon::now(),
        ]);
        $r2 = EventRegistration::create([
            'registration_code' => 'EVT-L2',
            'event_id' => $event->id,
            'user_id' => $u2->id,
            'participant_name' => 'Tim Beta',
            'contact_phone' => '08120002',
            'status' => EventRegistration::STATUS_CONFIRMED,
            'registered_at' => Carbon::now(),
        ]);
        EventRegistration::create([
            'registration_code' => 'EVT-L3',
            'event_id' => $event->id,
            'user_id' => $u3->id,
            'participant_name' => 'Tim Gamma',
            'contact_phone' => '08120003',
            'status' => EventRegistration::STATUS_CONFIRMED,
            'registered_at' => Carbon::now(),
        ]);

        // Another pengelola cannot manage this event -> 403
        $this->actingAs($pengelola2, 'sanctum')
            ->postJson("/api/v1/manage/events/{$event->id}/matches/generate")
            ->assertStatus(403);

        // Owner generates 3 round-robin matches for 3 participants (C(3,2) = 3)
        $genRes = $this->actingAs($pengelola1, 'sanctum')
            ->postJson("/api/v1/manage/events/{$event->id}/matches/generate");

        $genRes->assertStatus(201)->assertJsonCount(3, 'data');

        $firstMatchId = $genRes->json('data.0.id');

        // Record match 1 result: Tim Alpha 4 - 1 Tim Beta
        $this->actingAs($pengelola1, 'sanctum')
            ->patchJson("/api/v1/manage/event-matches/{$firstMatchId}", [
                'score_a' => 4,
                'score_b' => 1,
                'status' => 'FINISHED',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.winner_id', $r1->id);

        // Public standings endpoint shows Tim Alpha on top with 3 points & +3 goal diff
        $standingsRes = $this->getJson("/api/v1/events/{$event->slug}/standings");
        $standingsRes->assertStatus(200)
            ->assertJsonPath('data.standings.0.participant_name', 'Tim Alpha')
            ->assertJsonPath('data.standings.0.points', 3)
            ->assertJsonPath('data.standings.0.score_diff', 3);

        // Public web tabs render cleanly (200 OK)
        $this->get("/events/{$event->slug}?tab=participants")->assertStatus(200)->assertSee('Tim Alpha');
        $this->get("/events/{$event->slug}?tab=schedule")->assertStatus(200)->assertSee('Fase Liga');
        $this->get("/events/{$event->slug}?tab=results")->assertStatus(200)->assertSee('Tim Alpha');
    }
}
