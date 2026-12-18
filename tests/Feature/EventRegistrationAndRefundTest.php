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

class EventRegistrationAndRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pengelola;

    private User $penyewa1;

    private User $penyewa2;

    private Venue $venue;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->pengelola = User::factory()->create(['role' => 'pengelola', 'status' => 'active']);
        $this->penyewa1 = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);
        $this->penyewa2 = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);

        $this->venue = Venue::create([
            'owner_id' => $this->pengelola->id,
            'name' => 'Champions Arena',
            'slug' => 'champions-arena',
            'address' => 'Jl. Sudirman No. 5',
            'city' => 'Jakarta',
            'phone' => '081234567890',
        ]);

        $this->court = Court::create([
            'venue_id' => $this->venue->id,
            'name' => 'Court A',
            'sport_type' => 'futsal',
            'is_active' => true,
        ]);
    }

    private function createOpenEvent(array $overrides = []): Event
    {
        $start = Carbon::now()->addDays(10);
        $end = $start->copy()->addHours(6);

        $event = Event::create(array_merge([
            'venue_id' => $this->venue->id,
            'created_by' => $this->pengelola->id,
            'title' => 'Turnamen Futsal Uji',
            'slug' => 'turnamen-futsal-uji-'.uniqid(),
            'sport_type' => 'futsal',
            'event_type' => 'tournament',
            'competition_format' => Event::FORMAT_KNOCKOUT,
            'participant_type' => Event::PARTICIPANT_TEAM,
            'min_team_members' => 2,
            'max_team_members' => 5,
            'description' => 'Event uji registrasi dan pembayaran.',
            'is_free' => false,
            'registration_fee' => 200000,
            'is_refundable' => true,
            'cancel_free_hours' => 48,
            'cancel_refund_percent' => 80,
            'max_participants' => 2,
            'registration_open_at' => Carbon::now()->subDay(),
            'registration_close_at' => $start->copy()->subDay(),
            'start_at' => $start,
            'end_at' => $end,
            'status' => Event::STATUS_OPEN,
            'approved_by' => $this->admin->id,
            'approved_at' => Carbon::now(),
        ], $overrides));

        EventCourtSchedule::create([
            'event_id' => $event->id,
            'court_id' => $this->court->id,
            'start_at' => $start,
            'end_at' => $end,
        ]);

        return $event;
    }

    public function test_guest_can_view_events_but_must_login_to_register(): void
    {
        $event = $this->createOpenEvent(['is_free' => true, 'registration_fee' => 0, 'participant_type' => 'individual', 'min_team_members' => 1, 'max_team_members' => 1]);

        $this->get('/events')->assertStatus(200)->assertSee($event->title);
        $this->get("/events/{$event->slug}")->assertStatus(200)->assertSee($event->title);

        // API guest registration -> 401
        $this->postJson("/api/v1/events/{$event->id}/register", [
            'participant_name' => 'Guest User',
        ])->assertStatus(401);

        // Web guest registration -> redirect to /login
        $this->post("/events/{$event->id}/register", [
            'participant_name' => 'Guest User',
            'contact_phone' => '08123456789',
        ])->assertRedirect('/login');
    }

    public function test_free_individual_event_confirms_immediately_and_blocks_duplicate_or_full_quota(): void
    {
        $event = $this->createOpenEvent([
            'is_free' => true,
            'registration_fee' => 0,
            'participant_type' => Event::PARTICIPANT_INDIVIDUAL,
            'min_team_members' => 1,
            'max_team_members' => 1,
            'max_participants' => 2,
        ]);

        $res1 = $this->actingAs($this->penyewa1, 'sanctum')
            ->postJson("/api/v1/events/{$event->id}/register", [
                'participant_name' => 'Atlet Satu',
                'contact_phone' => '081200001111',
            ]);

        $res1->assertStatus(201)->assertJsonPath('data.status', 'CONFIRMED');

        // Duplicate registration by same user -> 409 ALREADY_REGISTERED
        $this->actingAs($this->penyewa1, 'sanctum')
            ->postJson("/api/v1/events/{$event->id}/register", [
                'participant_name' => 'Atlet Satu Lagi',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ALREADY_REGISTERED');

        // Second user fills quota (2/2)
        $this->actingAs($this->penyewa2, 'sanctum')
            ->postJson("/api/v1/events/{$event->id}/register", [
                'participant_name' => 'Atlet Dua',
            ])
            ->assertStatus(201);

        // Third user rejected -> 409 EVENT_QUOTA_FULL
        $user3 = User::factory()->create(['role' => 'penyewa', 'status' => 'active']);
        $this->actingAs($user3, 'sanctum')
            ->postJson("/api/v1/events/{$event->id}/register", [
                'participant_name' => 'Atlet Tiga',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'EVENT_QUOTA_FULL');
    }

    public function test_paid_team_event_payment_webhook_and_snapshot_refund_lifecycle(): void
    {
        $event = $this->createOpenEvent();

        // 1. Fails validation if team members < min_team_members (2)
        $this->actingAs($this->penyewa1, 'sanctum')
            ->postJson("/api/v1/events/{$event->id}/register", [
                'participant_name' => 'Tim Kurang Orang',
                'members' => [
                    ['member_name' => 'Pemain 1'],
                ],
            ])
            ->assertStatus(422);

        // 2. Valid team registration -> PENDING_PAYMENT
        $regRes = $this->actingAs($this->penyewa1, 'sanctum')
            ->postJson("/api/v1/events/{$event->id}/register", [
                'participant_name' => 'Garuda FC',
                'contact_phone' => '081299998888',
                'members' => [
                    ['member_name' => 'Kapten Andi', 'jersey_number' => '10', 'role_in_team' => 'captain'],
                    ['member_name' => 'Budi', 'jersey_number' => '7', 'role_in_team' => 'player'],
                ],
            ]);

        $regRes->assertStatus(201)
            ->assertJsonPath('data.status', 'PENDING_PAYMENT')
            ->assertJsonPath('data.cancel_free_hours_snapshot', 48)
            ->assertJsonPath('data.cancel_refund_percent_snapshot', 80);

        $regId = $regRes->json('data.id');

        // 3. Initiate Midtrans Snap payment (PAY-EVT-...)
        $payRes = $this->actingAs($this->penyewa1, 'sanctum')
            ->postJson("/api/v1/event-registrations/{$regId}/pay");

        $payRes->assertStatus(201);
        $orderId = $payRes->json('data.order_id');
        $this->assertStringStartsWith('PAY-EVT-', $orderId);

        // 4. Invalid webhook signature -> 401
        $this->postJson('/api/v1/payments/webhook/midtrans', [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => '200000.00',
            'signature_key' => 'invalid-signature',
            'transaction_status' => 'settlement',
        ])->assertStatus(401)->assertJsonPath('code', 'INVALID_WEBHOOK_SIGNATURE');

        // 5. Valid webhook signature -> CONFIRMED + idempotent on duplicate
        $serverKey = config('midtrans.server_key');
        $validSig = hash('sha512', $orderId.'200'.'200000.00'.$serverKey);

        $this->postJson('/api/v1/payments/webhook/midtrans', [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => '200000.00',
            'signature_key' => $validSig,
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-evt-001',
        ])->assertStatus(200);

        $this->assertDatabaseHas('event_registrations', [
            'id' => $regId,
            'status' => EventRegistration::STATUS_CONFIRMED,
        ]);

        // Duplicate webhook is idempotent
        $this->postJson('/api/v1/payments/webhook/midtrans', [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => '200000.00',
            'signature_key' => $validSig,
            'transaction_status' => 'settlement',
        ])->assertStatus(200);

        // 6. Participant cancels 10 days before event (>= 48h) -> 80% refund (160,000) & PENDING_REFUND
        $cancelRes = $this->actingAs($this->penyewa1, 'sanctum')
            ->postJson("/api/v1/event-registrations/{$regId}/cancel", [
                'reason' => 'Tim bentrok ujian kampus.',
            ]);

        $cancelRes->assertStatus(200)
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.refund_amount', 160000)
            ->assertJsonPath('data.refund_status', 'PENDING_REFUND');

        // 7. Pengelola marks refund as completed (REFUNDED)
        $refundRes = $this->actingAs($this->pengelola, 'sanctum')
            ->patchJson("/api/v1/manage/event-registrations/{$regId}/refund", [
                'refund_reference' => 'BCA-TRF-882910',
            ]);

        $refundRes->assertStatus(200)
            ->assertJsonPath('data.refund_status', 'REFUNDED')
            ->assertJsonPath('data.refund_reference', 'BCA-TRF-882910');
    }

    public function test_cancelling_paid_event_by_pengelola_issues_100_percent_refund_to_confirmed_participants(): void
    {
        $event = $this->createOpenEvent();

        $reg = EventRegistration::create([
            'registration_code' => 'EVT-PAID-100',
            'event_id' => $event->id,
            'user_id' => $this->penyewa1->id,
            'participant_name' => 'Elang FC',
            'contact_phone' => '081211110000',
            'fee_amount' => 200000,
            'cancel_free_hours_snapshot' => 48,
            'cancel_refund_percent_snapshot' => 80,
            'status' => EventRegistration::STATUS_CONFIRMED,
            'registered_at' => Carbon::now(),
        ]);

        // Organizer cancels the entire event -> participant automatically receives 100% refund (200,000)
        $this->actingAs($this->pengelola, 'sanctum')
            ->patchJson("/api/v1/manage/events/{$event->id}/status", [
                'status' => 'CANCELLED',
                'reason' => 'Renovasi mendadak atap lapangan.',
            ])
            ->assertStatus(200);

        $reg->refresh();
        $this->assertEquals(EventRegistration::STATUS_CANCELLED, $reg->status);
        $this->assertEquals(200000.0, (float) $reg->refund_amount);
        $this->assertEquals(EventRegistration::REFUND_PENDING, $reg->refund_status);
    }
}
