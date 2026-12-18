<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\Event;
use App\Models\ScheduleBlock;
use App\Models\User;
use App\Models\Venue;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventApprovalAndConflictGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pengelola;

    private User $penyewa;

    private Venue $venue;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->pengelola = User::factory()->create(['role' => 'pengelola', 'status' => 'active']);
        $this->penyewa = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        $this->venue = Venue::create([
            'owner_id' => $this->pengelola->id,
            'name' => 'Arena Garuda Sport',
            'slug' => 'arena-garuda-sport',
            'address' => 'Jl. Merdeka No. 10',
            'city' => 'Jakarta',
            'phone' => '081234567890',
            'dp_percent' => 30,
            'cancel_free_hours' => 24,
            'cancel_refund_percent' => 100,
        ]);

        $this->court = Court::create([
            'venue_id' => $this->venue->id,
            'name' => 'Lapangan Futsal 1',
            'sport_type' => 'futsal',
            'is_active' => true,
        ]);
    }

    public function test_pengelola_cannot_publish_event_directly_without_admin_approval(): void
    {
        $start = Carbon::now('Asia/Jakarta')->addDays(10)->setTime(8, 0)->utc();
        $end = Carbon::now('Asia/Jakarta')->addDays(10)->setTime(17, 0)->utc();

        $response = $this->actingAs($this->pengelola, 'sanctum')
            ->postJson('/api/v1/manage/events', [
                'venue_id' => $this->venue->id,
                'title' => 'Turnamen Bypass',
                'sport_type' => 'futsal',
                'participant_type' => 'team',
                'min_team_members' => 5,
                'max_team_members' => 10,
                'description' => 'Mencoba langsung tayang tanpa approval admin.',
                'is_free' => true,
                'max_participants' => 8,
                'registration_close_at' => $start->copy()->subDay()->toIso8601String(),
                'status' => 'OPEN',
                'court_schedules' => [
                    [
                        'court_id' => $this->court->id,
                        'start_at' => $start->toIso8601String(),
                        'end_at' => $end->toIso8601String(),
                    ],
                ],
            ]);

        $response->assertStatus(403)
            ->assertJsonPath('code', 'ADMIN_APPROVAL_REQUIRED');
    }

    public function test_admin_approval_publishes_event_blocks_slot_and_prevents_mid_event_booking(): void
    {
        $eventDate = Carbon::now('Asia/Jakarta')->addDays(10);
        $startUtc = $eventDate->copy()->setTime(8, 0)->utc();
        $endUtc = $eventDate->copy()->setTime(17, 0)->utc();

        // 1. Pengelola submits event for review (PENDING_REVIEW)
        $createRes = $this->actingAs($this->pengelola, 'sanctum')
            ->postJson('/api/v1/manage/events', [
                'venue_id' => $this->venue->id,
                'title' => 'Cup Futsal Seharian',
                'sport_type' => 'futsal',
                'participant_type' => 'team',
                'min_team_members' => 5,
                'max_team_members' => 10,
                'description' => 'Turnamen futsal 08:00-17:00 WIB.',
                'is_free' => true,
                'max_participants' => 16,
                'registration_close_at' => $startUtc->copy()->subDay()->toIso8601String(),
                'status' => 'PENDING_REVIEW',
                'court_schedules' => [
                    [
                        'court_id' => $this->court->id,
                        'start_at' => $startUtc->toIso8601String(),
                        'end_at' => $endUtc->toIso8601String(),
                    ],
                ],
            ]);

        $createRes->assertStatus(201)->assertJsonPath('data.status', 'PENDING_REVIEW');
        $eventId = $createRes->json('data.id');

        // Not visible in public catalog yet & no schedule_blocks created yet
        $this->getJson('/api/v1/events')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('schedule_blocks', 0);

        // 2. Admin approves event -> status OPEN & schedule_blocks auto-created
        $approveRes = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/admin/events/{$eventId}/approve");

        $approveRes->assertStatus(200)->assertJsonPath('data.status', 'OPEN');
        $this->assertDatabaseHas('schedule_blocks', [
            'court_id' => $this->court->id,
            'event_id' => $eventId,
            'block_type' => 'event',
        ]);

        // Visible in public catalog now
        $this->getJson('/api/v1/events')->assertStatus(200)->assertJsonCount(1, 'data');

        // 3. CRITICAL ANTI DOUBLE-BOOKING TEST:
        // Customer tries to book 10:00-11:00 WIB (strictly enclosed inside 08:00-17:00 event!)
        $midSlotUtc = $eventDate->copy()->setTime(10, 0)->utc()->toIso8601String();
        $bookRes = $this->actingAs($this->penyewa, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'court_id' => $this->court->id,
                'slots' => [$midSlotUtc],
            ]);

        $bookRes->assertStatus(409);

        // 4. Customer CAN book back-to-back slot right after event ends (17:00-18:00 WIB)
        $afterSlotUtc = $eventDate->copy()->setTime(17, 0)->utc()->toIso8601String();
        $afterRes = $this->actingAs($this->penyewa, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'court_id' => $this->court->id,
                'slots' => [$afterSlotUtc],
            ]);

        $afterRes->assertStatus(201);

        // 5. Protected block: pengelola cannot delete event's schedule_block manually
        $block = ScheduleBlock::where('event_id', $eventId)->firstOrFail();
        $delBlockRes = $this->actingAs($this->pengelola, 'sanctum')
            ->deleteJson("/api/v1/manage/blocks/{$block->id}");

        $delBlockRes->assertStatus(409)->assertJsonPath('code', 'EVENT_BLOCK_PROTECTED');

        // 6. Cancelling event automatically releases schedule_blocks so 10:00-11:00 can be booked again!
        $this->actingAs($this->pengelola, 'sanctum')
            ->patchJson("/api/v1/manage/events/{$eventId}/status", ['status' => 'CANCELLED'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'CANCELLED');

        $this->assertDatabaseMissing('schedule_blocks', ['event_id' => $eventId]);

        $rebookRes = $this->actingAs($this->penyewa, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'court_id' => $this->court->id,
                'slots' => [$midSlotUtc],
            ]);

        $rebookRes->assertStatus(201);
    }

    public function test_event_creation_and_approval_reject_conflict_with_active_booking(): void
    {
        $targetDate = Carbon::now('Asia/Jakarta')->addDays(12);
        $bookedSlotUtc = $targetDate->copy()->setTime(11, 0)->utc()->toIso8601String();

        // Customer books 11:00-12:00 first
        app(BookingService::class)->createBooking($this->penyewa, $this->court, [$bookedSlotUtc]);

        // Pengelola tries to create event 09:00-15:00 on the same court -> 409 EVENT_BOOKING_CONFLICT
        $res = $this->actingAs($this->pengelola, 'sanctum')
            ->postJson('/api/v1/manage/events', [
                'venue_id' => $this->venue->id,
                'title' => 'Event Bentrok Booking',
                'sport_type' => 'futsal',
                'participant_type' => 'individual',
                'description' => 'Harus ditolak karena bentrok booking.',
                'is_free' => true,
                'max_participants' => 8,
                'registration_close_at' => $targetDate->copy()->subDay()->utc()->toIso8601String(),
                'status' => 'PENDING_REVIEW',
                'court_schedules' => [
                    [
                        'court_id' => $this->court->id,
                        'start_at' => $targetDate->copy()->setTime(9, 0)->utc()->toIso8601String(),
                        'end_at' => $targetDate->copy()->setTime(15, 0)->utc()->toIso8601String(),
                    ],
                ],
            ]);

        $res->assertStatus(409)->assertJsonPath('code', 'EVENT_BOOKING_CONFLICT');
    }

    public function test_admin_can_reject_event_with_reason_without_blocking_slots(): void
    {
        $targetDate = Carbon::now('Asia/Jakarta')->addDays(15);
        $createRes = $this->actingAs($this->pengelola, 'sanctum')
            ->postJson('/api/v1/manage/events', [
                'venue_id' => $this->venue->id,
                'title' => 'Event Tidak Lengkap',
                'sport_type' => 'futsal',
                'participant_type' => 'individual',
                'description' => 'Deskripsi singkat.',
                'is_free' => true,
                'max_participants' => 8,
                'registration_close_at' => $targetDate->copy()->subDay()->utc()->toIso8601String(),
                'status' => 'PENDING_REVIEW',
                'court_schedules' => [
                    [
                        'court_id' => $this->court->id,
                        'start_at' => $targetDate->copy()->setTime(9, 0)->utc()->toIso8601String(),
                        'end_at' => $targetDate->copy()->setTime(12, 0)->utc()->toIso8601String(),
                    ],
                ],
            ]);

        $eventId = $createRes->json('data.id');

        $rejectRes = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/admin/events/{$eventId}/reject", [
                'rejection_reason' => 'Aturan turnamen belum jelas dan hadiah tidak dicantumkan.',
            ]);

        $rejectRes->assertStatus(200)
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.rejection_reason', 'Aturan turnamen belum jelas dan hadiah tidak dicantumkan.');

        $this->assertDatabaseCount('schedule_blocks', 0);
    }
}
