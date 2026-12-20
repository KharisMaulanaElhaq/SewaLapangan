<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Court;
use App\Models\NotificationLog;
use App\Models\SparringParticipant;
use App\Models\SparringPost;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SparringMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $pengelola;

    private User $host;

    private User $challengerA;

    private User $challengerB;

    private User $challengerC;

    private Venue $venue;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pengelola = User::factory()->create([
            'name' => 'Pengelola Arena',
            'role' => 'pengelola',
            'status' => 'active',
        ]);

        $this->host = User::factory()->create([
            'name' => 'Host Penyewa',
            'phone' => '081200000001',
            'role' => 'penyewa',
            'status' => 'active',
        ]);

        $this->challengerA = User::factory()->create([
            'name' => 'Challenger A',
            'phone' => '081200000002',
            'role' => 'penyewa',
            'status' => 'active',
        ]);

        $this->challengerB = User::factory()->create([
            'name' => 'Challenger B',
            'phone' => '081200000003',
            'role' => 'penyewa',
            'status' => 'active',
        ]);

        $this->challengerC = User::factory()->create([
            'name' => 'Challenger C',
            'phone' => '081200000004',
            'role' => 'penyewa',
            'status' => 'active',
        ]);

        $this->venue = Venue::create([
            'owner_id' => $this->pengelola->id,
            'name' => 'Champions Sport Arena',
            'slug' => 'champions-sport-arena-sparring',
            'address' => 'Jl. Sudirman No. 10',
            'city' => 'Jakarta Selatan',
            'phone' => '021-889900',
            'dp_percent' => 30,
            'cancel_free_hours' => 24,
            'cancel_refund_percent' => 100,
        ]);

        $this->court = Court::create([
            'venue_id' => $this->venue->id,
            'name' => 'Lapangan Futsal Pro 1',
            'sport_type' => 'futsal',
            'is_active' => true,
        ]);
    }

    private function createBooking(User $owner, string $status = Booking::STATUS_CONFIRMED, int $hoursAhead = 48): Booking
    {
        $slotStart = Carbon::now()->addHours($hoursAhead)->startOfHour();
        $slotEnd = $slotStart->copy()->addHour();

        $booking = Booking::create([
            'code' => 'BK-SPAR-'.strtoupper(substr(md5((string) microtime(true).rand()), 0, 6)),
            'user_id' => $owner->id,
            'court_id' => $this->court->id,
            'total_price' => 180000,
            'dp_amount' => 54000,
            'status' => $status,
            'expires_at' => Carbon::now()->addMinutes(15),
            'cancel_free_hours_snapshot' => 24,
            'cancel_refund_percent_snapshot' => 100,
        ]);

        BookingSlot::create([
            'booking_id' => $booking->id,
            'court_id' => $this->court->id,
            'slot_start' => $slotStart,
            'slot_end' => $slotEnd,
            'price' => 180000,
        ]);

        return $booking;
    }

    public function test_host_can_create_sparring_from_confirmed_booking_and_filter_public_catalog(): void
    {
        $booking = $this->createBooking($this->host, Booking::STATUS_CONFIRMED, 48);

        // Non-owner cannot create sparring for someone else's booking (403)
        Sanctum::actingAs($this->challengerA);
        $this->postJson("/api/v1/bookings/{$booking->id}/sparring", [
            'title' => 'Coba Bajak Booking',
            'match_type' => 'sparring_team',
            'skill_level' => 'intermediate',
            'needed_slots' => 1,
        ])->assertStatus(403);

        // Host creates sparring from CONFIRMED booking (201 + Location)
        Sanctum::actingAs($this->host);
        $response = $this->postJson("/api/v1/bookings/{$booking->id}/sparring", [
            'title' => 'Sparring Futsal 5v5 Malam Minggu',
            'match_type' => 'sparring_team',
            'skill_level' => 'intermediate',
            'needed_slots' => 1,
            'cost_per_slot' => 90000,
            'description' => 'Fun game sportif 5v5, patungan 50:50.',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', SparringPost::STATUS_OPEN)
            ->assertJsonPath('data.needed_slots', 1)
            ->assertJsonPath('data.filled_slots', 0)
            ->assertJsonPath('data.booking_id', $booking->id);

        $sparringId = $response->json('data.id');
        $response->assertHeader('Location', "/api/v1/sparrings/{$sparringId}");

        // Duplicate sparring post for the same booking is rejected (409)
        $this->postJson("/api/v1/bookings/{$booking->id}/sparring", [
            'title' => 'Duplikat Sparring',
            'match_type' => 'open_play',
            'skill_level' => 'all',
            'needed_slots' => 3,
        ])->assertStatus(409)->assertJsonPath('code', 'SPARRING_ALREADY_EXISTS');

        // Public catalog returns the sparring post and supports filters
        $this->getJson('/api/v1/sparrings?city=Jakarta&sport_type=futsal&skill_level=intermediate&match_type=sparring_team')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sparringId);

        // Non-matching filter returns empty list
        $this->getJson('/api/v1/sparrings?sport_type=badminton')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Invalid filter returns 422
        $this->getJson('/api/v1/sparrings?skill_level=pro_legend')
            ->assertStatus(422);

        // Public detail returns 200
        $this->getJson("/api/v1/sparrings/{$sparringId}")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Sparring Futsal 5v5 Malam Minggu')
            ->assertJsonPath('data.venue.city', 'Jakarta Selatan');
    }

    public function test_rejects_creating_sparring_from_pending_cancelled_or_past_booking(): void
    {
        $pendingBooking = $this->createBooking($this->host, Booking::STATUS_PENDING_PAYMENT, 48);
        $cancelledBooking = $this->createBooking($this->host, Booking::STATUS_CANCELLED, 72);
        $pastBooking = $this->createBooking($this->host, Booking::STATUS_CONFIRMED, -5);

        Sanctum::actingAs($this->host);

        $payload = [
            'title' => 'Sparring Tidak Valid',
            'match_type' => 'sparring_team',
            'skill_level' => 'beginner',
            'needed_slots' => 1,
        ];

        $this->postJson("/api/v1/bookings/{$pendingBooking->id}/sparring", $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'BOOKING_NOT_CONFIRMED');

        $this->postJson("/api/v1/bookings/{$cancelledBooking->id}/sparring", $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'BOOKING_NOT_CONFIRMED');

        $this->postJson("/api/v1/bookings/{$pastBooking->id}/sparring", $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'BOOKING_ALREADY_PASSED');
    }

    public function test_other_penyewa_joins_and_host_approves_until_automatically_full_with_anti_overcapacity(): void
    {
        $booking = $this->createBooking($this->host, Booking::STATUS_CONFIRMED, 48);

        Sanctum::actingAs($this->host);
        $postId = $this->postJson("/api/v1/bookings/{$booking->id}/sparring", [
            'title' => 'Open Play Futsal Butuh 1 Orang',
            'match_type' => 'open_play',
            'skill_level' => 'all',
            'needed_slots' => 1,
            'cost_per_slot' => 25000,
        ])->assertStatus(201)->json('data.id');

        // Host cannot join their own sparring post (422)
        $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Host Sendiri',
            'contact_phone' => '081200000001',
        ])->assertStatus(422)->assertJsonPath('code', 'CANNOT_JOIN_OWN_SPARRING');

        // Challenger A joins (201)
        Sanctum::actingAs($this->challengerA);
        $joinA = $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Tim Elang A',
            'contact_phone' => '081200000002',
            'message' => 'Siap main tepat waktu!',
        ]);
        $joinA->assertStatus(201)
            ->assertJsonPath('data.status', SparringParticipant::STATUS_PENDING);
        $participantAId = $joinA->json('data.id');

        // Host received notification
        $this->assertDatabaseHas('notifications_log', [
            'user_id' => $this->host->id,
            'type' => 'sparring_join_requested',
        ]);

        // Duplicate join by Challenger A is rejected (409 ALREADY_JOINED)
        $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Tim Elang A Lagi',
            'contact_phone' => '081200000002',
        ])->assertStatus(409)->assertJsonPath('code', 'ALREADY_JOINED');

        // Challenger B also submits a join request while still OPEN (201)
        Sanctum::actingAs($this->challengerB);
        $participantBId = $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Tim Rajawali B',
            'contact_phone' => '081200000003',
        ])->assertStatus(201)->json('data.id');

        // Non-host cannot approve participants (403)
        $this->patchJson("/api/v1/sparrings/{$postId}/participants/{$participantAId}", [
            'status' => 'ACCEPTED',
        ])->assertStatus(403);

        // Host approves Challenger A -> filled_slots becomes 1 & post status becomes FULL
        Sanctum::actingAs($this->host);
        $this->patchJson("/api/v1/sparrings/{$postId}/participants/{$participantAId}", [
            'status' => 'ACCEPTED',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SparringParticipant::STATUS_ACCEPTED)
            ->assertJsonPath('sparring.status', SparringPost::STATUS_FULL)
            ->assertJsonPath('sparring.filled_slots', 1);

        $this->assertDatabaseHas('sparring_posts', [
            'id' => $postId,
            'filled_slots' => 1,
            'status' => SparringPost::STATUS_FULL,
        ]);

        $this->assertDatabaseHas('notifications_log', [
            'user_id' => $this->challengerA->id,
            'type' => 'sparring_join_accepted',
        ]);

        // Host tries to approve Challenger B when quota is already FULL -> 409 SPARRING_QUOTA_FULL
        $this->patchJson("/api/v1/sparrings/{$postId}/participants/{$participantBId}", [
            'status' => 'ACCEPTED',
        ])->assertStatus(409)->assertJsonPath('code', 'SPARRING_QUOTA_FULL');

        // Challenger C tries to join a FULL sparring post -> 409 SPARRING_QUOTA_FULL
        Sanctum::actingAs($this->challengerC);
        $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Tim Telat C',
            'contact_phone' => '081200000004',
        ])->assertStatus(409)->assertJsonPath('code', 'SPARRING_QUOTA_FULL');
    }

    public function test_cancelling_parent_booking_automatically_cancels_sparring_and_notifies_participants(): void
    {
        $booking = $this->createBooking($this->host, Booking::STATUS_CONFIRMED, 48);

        Sanctum::actingAs($this->host);
        $postId = $this->postJson("/api/v1/bookings/{$booking->id}/sparring", [
            'title' => 'Sparring Futsal Akhir Pekan',
            'match_type' => 'open_play',
            'skill_level' => 'intermediate',
            'needed_slots' => 3,
            'cost_per_slot' => 45000,
        ])->assertStatus(201)->json('data.id');

        // Challenger A joins and gets accepted
        Sanctum::actingAs($this->challengerA);
        $pidA = $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Player A',
            'contact_phone' => '081200000002',
        ])->assertStatus(201)->json('data.id');

        // Challenger B joins and remains pending
        Sanctum::actingAs($this->challengerB);
        $pidB = $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Player B',
            'contact_phone' => '081200000003',
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($this->host);
        $this->patchJson("/api/v1/sparrings/{$postId}/participants/{$pidA}", [
            'status' => 'ACCEPTED',
        ])->assertStatus(200);

        // Cancel the parent booking via Booking API -> must cascade cancel sparring + participants
        $this->postJson("/api/v1/bookings/{$booking->id}/cancel", [
            'reason' => 'Tim mendadak berhalangan hadir',
        ])->assertStatus(200);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => Booking::STATUS_CANCELLED,
        ]);

        $this->assertDatabaseHas('sparring_posts', [
            'id' => $postId,
            'status' => SparringPost::STATUS_CANCELLED,
        ]);

        $this->assertDatabaseHas('sparring_participants', [
            'id' => $pidA,
            'status' => SparringParticipant::STATUS_CANCELLED,
        ]);

        $this->assertDatabaseHas('sparring_participants', [
            'id' => $pidB,
            'status' => SparringParticipant::STATUS_CANCELLED,
        ]);

        $this->assertEquals(
            2,
            NotificationLog::where('type', 'sparring_cancelled')
                ->whereIn('user_id', [$this->challengerA->id, $this->challengerB->id])
                ->count()
        );
    }

    public function test_host_can_reject_participant_and_close_sparring_manually(): void
    {
        $booking = $this->createBooking($this->host, Booking::STATUS_CONFIRMED, 48);

        Sanctum::actingAs($this->host);
        $postId = $this->postJson("/api/v1/bookings/{$booking->id}/sparring", [
            'title' => 'Open Match Reject & Close Test',
            'match_type' => 'open_play',
            'skill_level' => 'advanced',
            'needed_slots' => 2,
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($this->challengerA);
        $pidA = $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Pemain Ditolak',
            'contact_phone' => '081200000002',
        ])->assertStatus(201)->json('data.id');

        // Non-host cannot close sparring (403)
        $this->patchJson("/api/v1/sparrings/{$postId}/close")
            ->assertStatus(403);

        // Host rejects Challenger A
        Sanctum::actingAs($this->host);
        $this->patchJson("/api/v1/sparrings/{$postId}/participants/{$pidA}", [
            'status' => 'REJECTED',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SparringParticipant::STATUS_REJECTED)
            ->assertJsonPath('sparring.filled_slots', 0)
            ->assertJsonPath('sparring.status', SparringPost::STATUS_OPEN);

        $this->assertDatabaseHas('notifications_log', [
            'user_id' => $this->challengerA->id,
            'type' => 'sparring_join_rejected',
        ]);

        // Host closes sparring manually
        $this->patchJson("/api/v1/sparrings/{$postId}/close")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SparringPost::STATUS_CLOSED);

        // Challenger B cannot join after CLOSED (409)
        Sanctum::actingAs($this->challengerB);
        $this->postJson("/api/v1/sparrings/{$postId}/join", [
            'participant_name' => 'Pemain Baru',
            'contact_phone' => '081200000003',
        ])->assertStatus(409)->assertJsonPath('code', 'SPARRING_NOT_OPEN');
    }

    public function test_web_ui_flow_and_postman_export_include_sparring_endpoints(): void
    {
        $booking = $this->createBooking($this->host, Booking::STATUS_CONFIRMED, 48);

        // Host sees Buka Sparring button on /my-bookings
        $this->actingAs($this->host)
            ->get(route('my.bookings'))
            ->assertStatus(200)
            ->assertSee('Buka Sparring');

        // Host creates sparring via Web route
        $createResponse = $this->actingAs($this->host)
            ->post(route('sparrings.store', $booking->id), [
                'title' => 'Web Sparring Futsal Seru',
                'match_type' => 'sparring_team',
                'skill_level' => 'intermediate',
                'needed_slots' => 1,
                'cost_per_slot' => 75000,
                'description' => 'Dibuat dari halaman Booking Saya.',
            ]);

        $post = SparringPost::where('booking_id', $booking->id)->firstOrFail();
        $createResponse->assertRedirect(route('sparrings.show', $post->id));

        // Public catalog /sparrings & detail /sparrings/{id} render cleanly
        $this->get(route('sparrings.index'))
            ->assertStatus(200)
            ->assertSee('Web Sparring Futsal Seru')
            ->assertSee('Cari Lawan / Sparring');

        $this->get(route('sparrings.show', $post->id))
            ->assertStatus(200)
            ->assertSee('Web Sparring Futsal Seru');

        // Challenger submits join via Web route
        $this->actingAs($this->challengerA)
            ->post(route('sparrings.join', $post->id), [
                'participant_name' => 'Tim Web Challenger',
                'contact_phone' => '081200000002',
                'message' => 'Siap gabung!',
            ])
            ->assertRedirect(route('sparrings.show', $post->id));

        $participant = SparringParticipant::where('sparring_post_id', $post->id)->firstOrFail();

        // Host sees participant in management panel & accepts via Web route
        $this->actingAs($this->host)
            ->get(route('sparrings.show', $post->id))
            ->assertStatus(200)
            ->assertSee('Kelola Pendaftar Masuk')
            ->assertSee('Tim Web Challenger');

        $this->actingAs($this->host)
            ->patch(route('sparrings.participants.decide', [$post->id, $participant->id]), [
                'status' => 'ACCEPTED',
            ])
            ->assertRedirect();

        $this->assertEquals(SparringPost::STATUS_FULL, $post->fresh()->status);

        // Verify Postman generator includes Sparring group
        $postmanJson = $this->get(route('docs.postman'))
            ->assertStatus(200)
            ->json();

        $groupNames = array_column($postmanJson['item'], 'name');
        $this->assertContains('7. Sparring / Open Match', $groupNames);
    }
}
