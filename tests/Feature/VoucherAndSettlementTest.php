<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Court;
use App\Models\Payment;
use App\Models\User;
use App\Models\Venue;
use App\Models\Voucher;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Fitur 2 (KHA): Voucher Diskon & Pelunasan Sisa DP (Full Settlement).
 */
class VoucherAndSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $penyewa;

    protected User $otherPenyewa;

    protected User $pengelola;

    protected User $otherPengelola;

    protected Venue $venue;

    protected Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        $this->penyewa = $this->makeUser('penyewa', 'kharis@example.com');
        $this->otherPenyewa = $this->makeUser('penyewa', 'lain@example.com');
        $this->pengelola = $this->makeUser('pengelola', 'owner@example.com');
        $this->otherPengelola = $this->makeUser('pengelola', 'owner2@example.com');

        $this->venue = Venue::create([
            'owner_id' => $this->pengelola->id,
            'name' => 'Arena Promo Futsal',
            'slug' => 'arena-promo-futsal',
            'address' => 'Jl. Diskon No. 1',
            'city' => 'Tegal',
            'phone' => '0812345678',
            'dp_percent' => 30,
            'cancel_free_hours' => 24,
            'cancel_refund_percent' => 100,
        ]);

        // No court_prices configured: BookingService falls back to Rp 100.000 per slot
        $this->court = Court::create([
            'venue_id' => $this->venue->id,
            'name' => 'Lapangan Sintetis 1',
            'sport_type' => 'futsal',
            'is_active' => true,
        ]);
    }

    protected function makeUser(string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst($role).' '.$email,
            'email' => $email,
            'phone' => '08123456789',
            'password' => bcrypt('password123'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    protected function makeVoucher(array $overrides = []): Voucher
    {
        return Voucher::create(array_merge([
            'venue_id' => $this->venue->id,
            'code' => 'HEMAT10',
            'discount_type' => Voucher::TYPE_PERCENTAGE,
            'discount_value' => 10,
            'min_order_amount' => 0,
            'max_discount_amount' => 15000,
            'quota' => 5,
            'used_count' => 0,
            'starts_at' => Carbon::now()->subDay(),
            'expires_at' => Carbon::now()->addMonth(),
            'is_active' => true,
        ], $overrides));
    }

    /**
     * Two consecutive future slots (Rp 200.000 gross).
     */
    protected function slots(int $daysAhead = 3): array
    {
        $start = Carbon::now('Asia/Jakarta')->addDays($daysAhead)->setTime(10, 0);

        return [
            $start->copy()->utc()->toIso8601String(),
            $start->copy()->addHour()->utc()->toIso8601String(),
        ];
    }

    protected function signedWebhook(Payment $payment, string $status = 'settlement'): array
    {
        $statusCode = '200';
        $grossAmount = number_format((float) $payment->amount, 2, '.', '');

        return [
            'order_id' => $payment->order_id,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', $payment->order_id.$statusCode.$grossAmount.config('midtrans.server_key')),
            'transaction_status' => $status,
            'fraud_status' => 'accept',
            'payment_type' => 'qris',
            'transaction_id' => 'trx-'.$payment->id,
        ];
    }

    protected function confirmedBooking(array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'code' => 'BK-LUNAS-'.uniqid(),
            'user_id' => $this->penyewa->id,
            'court_id' => $this->court->id,
            'total_price' => 200000,
            'discount_amount' => 0,
            'dp_amount' => 60000,
            'paid_amount' => 60000,
            'payment_status' => Booking::PAYMENT_DP_PAID,
            'status' => Booking::STATUS_CONFIRMED,
            'expires_at' => Carbon::now()->addMinutes(15),
        ], $overrides));
    }

    /**
     * 1. Valid voucher reduces net total & DP atomically and consumes one quota (201).
     */
    public function test_valid_voucher_reduces_total_and_dp_on_booking(): void
    {
        $voucher = $this->makeVoucher();
        Sanctum::actingAs($this->penyewa);

        $response = $this->postJson('/api/v1/bookings', [
            'court_id' => $this->court->id,
            'slots' => $this->slots(),
            'voucher_code' => 'hemat10',
        ]);

        // 10% of 200.000 = 20.000, capped by max_discount_amount 15.000
        $response->assertStatus(201)
            ->assertJsonPath('data.total_price', 200000)
            ->assertJsonPath('data.discount_amount', 15000)
            ->assertJsonPath('data.net_total', 185000)
            ->assertJsonPath('data.dp_amount', 55500)
            ->assertJsonPath('data.voucher_code', 'HEMAT10')
            ->assertJsonPath('data.payment_status', 'UNPAID');

        $this->assertSame(1, $voucher->fresh()->used_count);
    }

    /**
     * 1b. Validate endpoint simulates a fixed voucher discount before checkout (200).
     */
    public function test_validate_endpoint_simulates_fixed_discount(): void
    {
        $this->makeVoucher(['code' => 'POTONG50', 'discount_type' => Voucher::TYPE_FIXED, 'discount_value' => 50000, 'max_discount_amount' => null]);
        Sanctum::actingAs($this->penyewa);

        $this->postJson('/api/v1/vouchers/validate', [
            'code' => 'POTONG50',
            'court_id' => $this->court->id,
            'slots' => $this->slots(),
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 50000)
            ->assertJsonPath('data.net_total', 150000)
            ->assertJsonPath('data.dp_amount', 45000);

        $this->postJson('/api/v1/vouchers/validate', ['code' => 'TIDAKADA', 'total_price' => 100000])
            ->assertStatus(404)
            ->assertJsonPath('code', 'VOUCHER_NOT_FOUND');

        $this->postJson('/api/v1/vouchers/validate', ['code' => 'POTONG50'])
            ->assertStatus(422);
    }

    /**
     * 2. Exhausted / expired vouchers are rejected and no slot is held.
     */
    public function test_exhausted_or_expired_voucher_is_rejected(): void
    {
        $this->makeVoucher(['code' => 'HABIS', 'quota' => 1, 'used_count' => 1]);
        $this->makeVoucher(['code' => 'LEWAT', 'expires_at' => Carbon::now()->subMinute()]);
        $this->makeVoucher(['code' => 'MINORDER', 'min_order_amount' => 500000]);
        Sanctum::actingAs($this->penyewa);

        $this->postJson('/api/v1/bookings', [
            'court_id' => $this->court->id,
            'slots' => $this->slots(),
            'voucher_code' => 'HABIS',
        ])->assertStatus(409)->assertJsonPath('code', 'VOUCHER_EXHAUSTED');

        $this->postJson('/api/v1/vouchers/validate', ['code' => 'LEWAT', 'total_price' => 200000])
            ->assertStatus(409)->assertJsonPath('code', 'VOUCHER_EXPIRED');

        $this->postJson('/api/v1/bookings', [
            'court_id' => $this->court->id,
            'slots' => $this->slots(),
            'voucher_code' => 'MINORDER',
        ])->assertStatus(422)->assertJsonPath('code', 'VOUCHER_MIN_ORDER_NOT_MET');

        // Transaction rolled back: no booking & no held slot
        $this->assertSame(0, Booking::count());
        $this->assertDatabaseCount('booking_slots', 0);
    }

    /**
     * 2b. An EXPIRED booking returns its voucher quota (decrement used_count).
     */
    public function test_voucher_quota_is_returned_when_booking_expires(): void
    {
        $voucher = $this->makeVoucher(['quota' => 1]);
        Sanctum::actingAs($this->penyewa);

        $this->postJson('/api/v1/bookings', [
            'court_id' => $this->court->id,
            'slots' => $this->slots(),
            'voucher_code' => 'HEMAT10',
        ])->assertStatus(201);

        $this->assertSame(1, $voucher->fresh()->used_count);

        Booking::query()->update(['expires_at' => Carbon::now()->subMinute()]);
        $expired = app(BookingService::class)->expireStalePendingBookings();

        $this->assertSame(1, $expired);
        $this->assertSame(0, $voucher->fresh()->used_count);
    }

    /**
     * 3. Successful Snap token generation for the remaining balance (201).
     */
    public function test_pay_remaining_generates_settlement_snap_token(): void
    {
        $booking = $this->confirmedBooking();
        Sanctum::actingAs($this->penyewa);

        $response = $this->postJson("/api/v1/bookings/{$booking->id}/pay-remaining");

        $response->assertStatus(201)
            ->assertJsonStructure(['status', 'snap_token', 'redirect_url', 'order_id', 'amount', 'data' => ['id', 'type', 'amount', 'status']])
            ->assertJsonPath('amount', 140000)
            ->assertJsonPath('data.type', Payment::TYPE_LUNAS);

        $this->assertStringContainsString('-LUNAS-', $response->json('order_id'));

        // Another tenant cannot settle someone else's booking
        Sanctum::actingAs($this->otherPenyewa);
        $this->postJson("/api/v1/bookings/{$booking->id}/pay-remaining")->assertStatus(403);
    }

    /**
     * 3b. Settlement is refused when DP is unpaid, already fully paid, or booking is not CONFIRMED.
     */
    public function test_pay_remaining_rejected_when_not_allowed(): void
    {
        Sanctum::actingAs($this->penyewa);

        $unpaid = $this->confirmedBooking(['status' => Booking::STATUS_PENDING_PAYMENT, 'paid_amount' => 0, 'payment_status' => Booking::PAYMENT_UNPAID]);
        $fullyPaid = $this->confirmedBooking(['paid_amount' => 200000, 'payment_status' => Booking::PAYMENT_FULLY_PAID]);

        $this->postJson("/api/v1/bookings/{$unpaid->id}/pay-remaining")
            ->assertStatus(409)->assertJsonPath('code', 'SETTLEMENT_NOT_ALLOWED');
        $this->postJson("/api/v1/bookings/{$fullyPaid->id}/pay-remaining")
            ->assertStatus(409)->assertJsonPath('code', 'SETTLEMENT_NOT_ALLOWED');
        $this->postJson('/api/v1/bookings/999999/pay-remaining')->assertStatus(404);
    }

    /**
     * 4. End-to-end: DP webhook -> DP_PAID, LUNAS webhook (SHA-512) -> FULLY_PAID.
     */
    public function test_settlement_webhook_marks_booking_fully_paid(): void
    {
        $this->makeVoucher();
        Sanctum::actingAs($this->penyewa);

        $bookingId = $this->postJson('/api/v1/bookings', [
            'court_id' => $this->court->id,
            'slots' => $this->slots(),
            'voucher_code' => 'HEMAT10',
        ])->assertStatus(201)->json('data.id');

        $dpOrderId = $this->postJson("/api/v1/bookings/{$bookingId}/pay")->assertStatus(201)->json('order_id');
        $dpPayment = Payment::where('order_id', $dpOrderId)->firstOrFail();

        $this->postJson('/api/v1/payments/webhook/midtrans', $this->signedWebhook($dpPayment))->assertOk();

        $booking = Booking::findOrFail($bookingId);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertSame(Booking::PAYMENT_DP_PAID, $booking->payment_status);
        $this->assertEquals(55500, (float) $booking->paid_amount);

        $lunasOrderId = $this->postJson("/api/v1/bookings/{$bookingId}/pay-remaining")
            ->assertStatus(201)
            ->assertJsonPath('amount', 129500)
            ->json('order_id');
        $lunasPayment = Payment::where('order_id', $lunasOrderId)->firstOrFail();

        // Forged signature is rejected with 401
        $forged = $this->signedWebhook($lunasPayment);
        $forged['signature_key'] = str_repeat('a', 128);
        $this->postJson('/api/v1/payments/webhook/midtrans', $forged)->assertStatus(401);

        $this->postJson('/api/v1/payments/webhook/midtrans', $this->signedWebhook($lunasPayment))->assertOk();

        $booking->refresh();
        $this->assertSame(Booking::PAYMENT_FULLY_PAID, $booking->payment_status);
        $this->assertEquals(185000, (float) $booking->paid_amount);
        $this->assertSame(0.0, $booking->remainingAmount());
        $this->assertDatabaseHas('notifications_log', ['user_id' => $this->penyewa->id, 'type' => 'settlement_success']);

        // Already fully paid: further settlement attempts are refused
        $this->postJson("/api/v1/bookings/{$bookingId}/pay-remaining")->assertStatus(409);
    }

    /**
     * 5. Pengelola voucher management: create, ownership guard, toggle, delete rules.
     */
    public function test_pengelola_can_manage_own_vouchers(): void
    {
        Sanctum::actingAs($this->pengelola);

        $created = $this->postJson('/api/v1/manage/vouchers', [
            'venue_id' => $this->venue->id,
            'code' => 'weekend25',
            'discount_type' => 'percentage',
            'discount_value' => 25,
            'max_discount_amount' => 50000,
            'quota' => 10,
            'expires_at' => Carbon::now()->addWeek()->toIso8601String(),
        ])->assertStatus(201)
            ->assertHeader('Location')
            ->assertJsonPath('data.code', 'WEEKEND25');

        $voucherId = $created->json('data.id');

        // Pengelola cannot create a global voucher (admin only) and percentage > 100 is invalid
        $this->postJson('/api/v1/manage/vouchers', [
            'code' => 'GLOBAL1', 'discount_type' => 'fixed', 'discount_value' => 10000, 'quota' => 5,
        ])->assertStatus(422);
        $this->postJson('/api/v1/manage/vouchers', [
            'venue_id' => $this->venue->id, 'code' => 'SALAH', 'discount_type' => 'percentage', 'discount_value' => 150, 'quota' => 5,
        ])->assertStatus(422);

        $this->getJson('/api/v1/manage/vouchers')->assertOk()->assertJsonCount(1, 'data');

        $this->patchJson("/api/v1/manage/vouchers/{$voucherId}", ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);

        // Other pengelola cannot touch it
        Sanctum::actingAs($this->otherPengelola);
        $this->patchJson("/api/v1/manage/vouchers/{$voucherId}", ['is_active' => true])->assertStatus(403);
        $this->deleteJson("/api/v1/manage/vouchers/{$voucherId}")->assertStatus(403);
        $this->getJson('/api/v1/manage/vouchers')->assertOk()->assertJsonCount(0, 'data');

        // Used voucher cannot be deleted (409), unused can (204)
        Sanctum::actingAs($this->pengelola);
        Voucher::whereKey($voucherId)->update(['used_count' => 1]);
        $this->deleteJson("/api/v1/manage/vouchers/{$voucherId}")->assertStatus(409)->assertJsonPath('code', 'VOUCHER_IN_USE');

        Voucher::whereKey($voucherId)->update(['used_count' => 0]);
        $this->deleteJson("/api/v1/manage/vouchers/{$voucherId}")->assertNoContent();
        $this->assertDatabaseMissing('vouchers', ['id' => $voucherId]);

        // Penyewa has no access to management endpoints
        Sanctum::actingAs($this->penyewa);
        $this->getJson('/api/v1/manage/vouchers')->assertStatus(403);
    }

    /**
     * 6. Web UI: Kelola Voucher tab, promo code on checkout form, and "Bayar Pelunasan Sisa" button.
     */
    public function test_web_ui_voucher_management_checkout_and_settlement_button(): void
    {
        $this->actingAs($this->pengelola)
            ->post(route('pengelola.voucher.store'), [
                'venue_id' => $this->venue->id,
                'code' => 'webpromo',
                'discount_type' => 'fixed',
                'discount_value' => 20000,
                'quota' => 3,
            ])->assertRedirect()->assertSessionHas('success');

        $voucher = Voucher::where('code', 'WEBPROMO')->firstOrFail();

        $this->actingAs($this->pengelola)->get(route('pengelola.dashboard'))
            ->assertOk()->assertSee('Kelola Voucher')->assertSee('WEBPROMO');

        // Other pengelola cannot toggle it
        $this->actingAs($this->otherPengelola)
            ->patch(route('pengelola.voucher.toggle', $voucher->id))->assertNotFound();

        $this->actingAs($this->penyewa)->get(route('venues.show', $this->venue->id))
            ->assertOk()->assertSee('Kode Promo')->assertSee('Pakai');

        $response = $this->actingAs($this->penyewa)->post(route('venues.book'), [
            'court_id' => $this->court->id,
            'slots' => $this->slots(),
            'voucher_code' => 'WEBPROMO',
        ]);

        $booking = Booking::firstOrFail();
        $response->assertRedirect(route('booking.checkout', $booking->id));
        $this->assertEquals(20000, (float) $booking->discount_amount);
        $this->assertEquals(54000, (float) $booking->dp_amount);

        $this->actingAs($this->penyewa)->get(route('booking.checkout', $booking->id))
            ->assertOk()->assertSee('Potongan Voucher')->assertSee('WEBPROMO');

        $booking->update(['status' => Booking::STATUS_CONFIRMED, 'paid_amount' => 54000, 'payment_status' => Booking::PAYMENT_DP_PAID]);

        $this->actingAs($this->penyewa)->get(route('booking.checkout', $booking->id))
            ->assertOk()->assertSee('Bayar Pelunasan Sisa via Midtrans');

        $this->actingAs($this->penyewa)->postJson(route('booking.pay-remaining', $booking->id))
            ->assertStatus(201)->assertJsonPath('amount', 126000);
    }
}
