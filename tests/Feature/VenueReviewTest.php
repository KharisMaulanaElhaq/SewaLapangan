<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Court;
use App\Models\NotificationLog;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueReview;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VenueReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pengelola;

    private User $otherPengelola;

    private User $penyewa;

    private User $otherPenyewa;

    private Venue $venue;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin Moderator',
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->pengelola = User::factory()->create([
            'name' => 'Pengelola Arena Utama',
            'role' => 'pengelola',
            'status' => 'active',
        ]);

        $this->otherPengelola = User::factory()->create([
            'name' => 'Pengelola Arena Lain',
            'role' => 'pengelola',
            'status' => 'active',
        ]);

        $this->penyewa = User::factory()->create([
            'name' => 'Moh. Arif Prasetyo',
            'phone' => '081234560001',
            'role' => 'penyewa',
            'status' => 'active',
        ]);

        $this->otherPenyewa = User::factory()->create([
            'name' => 'Penyewa Kedua',
            'phone' => '081234560002',
            'role' => 'penyewa',
            'status' => 'active',
        ]);

        $this->venue = Venue::create([
            'owner_id' => $this->pengelola->id,
            'name' => 'Champions Sport Arena',
            'slug' => 'champions-sport-arena-reviews',
            'address' => 'Jl. Sudirman No. 10',
            'city' => 'Jakarta Selatan',
            'phone' => '021-889900',
            'dp_percent' => 30,
            'cancel_free_hours' => 24,
            'cancel_refund_percent' => 100,
        ]);

        $this->court = Court::create([
            'venue_id' => $this->venue->id,
            'name' => 'Lapangan Futsal Vinyl 1',
            'sport_type' => 'futsal',
            'is_active' => true,
        ]);
    }

    private function makeBooking(User $user, string $status = Booking::STATUS_COMPLETED, ?Court $court = null): Booking
    {
        $targetCourt = $court ?? $this->court;

        return Booking::create([
            'code' => 'BK-REV-'.strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 6)),
            'user_id' => $user->id,
            'court_id' => $targetCourt->id,
            'total_price' => 150000,
            'dp_amount' => 45000,
            'paid_amount' => $status === Booking::STATUS_COMPLETED ? 150000 : 45000,
            'payment_status' => $status === Booking::STATUS_COMPLETED
                ? Booking::PAYMENT_FULLY_PAID
                : Booking::PAYMENT_DP_PAID,
            'status' => $status,
            'expires_at' => Carbon::now()->subHour(),
            'cancel_free_hours_snapshot' => 24,
            'cancel_refund_percent_snapshot' => 100,
        ]);
    }

    public function test_penyewa_can_submit_verified_review_for_completed_booking_and_notifies_owner(): void
    {
        $booking = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED);

        Sanctum::actingAs($this->penyewa);

        $response = $this->postJson("/api/v1/bookings/{$booking->id}/review", [
            'rating' => 5,
            'comment' => 'Rumput sintetis rata, lampu malam sangat terang, dan fasilitas bersih.',
        ]);

        $response->assertStatus(201)
            ->assertHeader('Location', "/api/v1/venues/{$this->venue->id}/reviews")
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.booking_id', $booking->id)
            ->assertJsonPath('data.venue_id', $this->venue->id)
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.is_verified_booking', true);

        $this->assertDatabaseHas('venue_reviews', [
            'booking_id' => $booking->id,
            'user_id' => $this->penyewa->id,
            'venue_id' => $this->venue->id,
            'rating' => 5,
        ]);

        $this->assertTrue(
            NotificationLog::where('user_id', $this->pengelola->id)
                ->where('type', 'venue_review_received')
                ->exists()
        );

        // Booking detail API embeds the submitted review
        $bookingShow = $this->getJson("/api/v1/bookings/{$booking->id}");
        $bookingShow->assertOk()
            ->assertJsonPath('data.review.rating', 5);
    }

    public function test_rejects_review_on_non_completed_booking_and_forbids_non_owner(): void
    {
        $confirmedBooking = $this->makeBooking($this->penyewa, Booking::STATUS_CONFIRMED);
        $cancelledBooking = $this->makeBooking($this->penyewa, Booking::STATUS_CANCELLED);
        $completedBooking = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED);

        Sanctum::actingAs($this->penyewa);

        $this->postJson("/api/v1/bookings/{$confirmedBooking->id}/review", [
            'rating' => 4,
            'comment' => 'Jadwal masih terkonfirmasi belum selesai main.',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'REVIEW_NOT_ELIGIBLE');

        $this->postJson("/api/v1/bookings/{$cancelledBooking->id}/review", [
            'rating' => 2,
            'comment' => 'Booking dibatalkan tidak boleh mengulas.',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'REVIEW_NOT_ELIGIBLE');

        // Another user cannot review someone else's completed booking
        Sanctum::actingAs($this->otherPenyewa);

        $this->postJson("/api/v1/bookings/{$completedBooking->id}/review", [
            'rating' => 5,
            'comment' => 'Mencoba mengulas booking milik orang lain.',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN_ACCESS');
    }

    public function test_rejects_duplicate_review_on_same_booking(): void
    {
        $booking = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED);

        Sanctum::actingAs($this->penyewa);

        $this->postJson("/api/v1/bookings/{$booking->id}/review", [
            'rating' => 5,
            'comment' => 'Ulasan pertama berhasil disimpan.',
        ])->assertStatus(201);

        $this->postJson("/api/v1/bookings/{$booking->id}/review", [
            'rating' => 3,
            'comment' => 'Percobaan ulasan kedua pada booking yang sama.',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'ALREADY_REVIEWED');

        $this->assertEquals(1, VenueReview::where('booking_id', $booking->id)->count());
    }

    public function test_public_can_list_reviews_with_summary_and_filter_sort_venues_by_rating(): void
    {
        $b1 = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED);
        $b2 = $this->makeBooking($this->otherPenyewa, Booking::STATUS_COMPLETED);

        VenueReview::create([
            'booking_id' => $b1->id,
            'user_id' => $this->penyewa->id,
            'venue_id' => $this->venue->id,
            'court_id' => $this->court->id,
            'rating' => 5,
            'comment' => 'Sangat memuaskan bintang lima.',
            'is_visible' => true,
        ]);

        VenueReview::create([
            'booking_id' => $b2->id,
            'user_id' => $this->otherPenyewa->id,
            'venue_id' => $this->venue->id,
            'court_id' => $this->court->id,
            'rating' => 4,
            'comment' => 'Bagus dan nyaman untuk sparring.',
            'is_visible' => true,
        ]);

        // Second venue with rating 2.0
        $lowVenue = Venue::create([
            'owner_id' => $this->otherPengelola->id,
            'name' => 'Arena Rating Rendah',
            'slug' => 'arena-rating-rendah',
            'address' => 'Jl. Melati No. 5',
            'city' => 'Bandung',
            'phone' => '022-112233',
            'dp_percent' => 30,
            'cancel_free_hours' => 24,
            'cancel_refund_percent' => 100,
        ]);
        $lowCourt = Court::create([
            'venue_id' => $lowVenue->id,
            'name' => 'Lapangan B1',
            'sport_type' => 'futsal',
            'is_active' => true,
        ]);
        $bLow = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED, $lowCourt);
        VenueReview::create([
            'booking_id' => $bLow->id,
            'user_id' => $this->penyewa->id,
            'venue_id' => $lowVenue->id,
            'court_id' => $lowCourt->id,
            'rating' => 2,
            'comment' => 'Lantai agak licin perlu perbaikan.',
            'is_visible' => true,
        ]);

        $reviewsResp = $this->getJson("/api/v1/venues/{$this->venue->id}/reviews");
        $reviewsResp->assertOk()
            ->assertJsonPath('summary.avg_rating', 4.5)
            ->assertJsonPath('summary.reviews_count', 2)
            ->assertJsonPath('summary.distribution.5', 1)
            ->assertJsonPath('summary.distribution.4', 1)
            ->assertJsonPath('summary.distribution.1', 0);

        $filteredVenues = $this->getJson('/api/v1/venues?min_rating=4&sort=-avg_rating');
        $filteredVenues->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->venue->id)
            ->assertJsonPath('data.0.avg_rating', 4.5)
            ->assertJsonPath('data.0.reviews_count', 2);

        $sortedVenues = $this->getJson('/api/v1/venues?sort=-avg_rating');
        $sortedVenues->assertOk()
            ->assertJsonPath('data.0.id', $this->venue->id)
            ->assertJsonPath('data.1.id', $lowVenue->id);

        $this->getJson('/api/v1/venues?min_rating=9')->assertStatus(422);
    }

    public function test_pengelola_can_reply_to_own_venue_review_and_rejects_other_pengelola(): void
    {
        $booking = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED);
        $review = VenueReview::create([
            'booking_id' => $booking->id,
            'user_id' => $this->penyewa->id,
            'venue_id' => $this->venue->id,
            'court_id' => $this->court->id,
            'rating' => 5,
            'comment' => 'Pelayanan luar biasa ramah.',
            'is_visible' => true,
        ]);

        // Unrelated pengelola must get 403
        Sanctum::actingAs($this->otherPengelola);
        $this->patchJson("/api/v1/manage/reviews/{$review->id}/reply", [
            'owner_reply' => 'Mencoba membalas venue orang lain.',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN_ACCESS');

        // Actual venue owner succeeds
        Sanctum::actingAs($this->pengelola);
        $replyResp = $this->patchJson("/api/v1/manage/reviews/{$review->id}/reply", [
            'owner_reply' => 'Terima kasih Kak Arif, ditunggu kunjungan berikutnya!',
        ]);

        $replyResp->assertOk()
            ->assertJsonPath('data.owner_reply', 'Terima kasih Kak Arif, ditunggu kunjungan berikutnya!');

        $this->assertNotNull($review->fresh()->replied_at);

        $this->assertTrue(
            NotificationLog::where('user_id', $this->penyewa->id)
                ->where('type', 'venue_review_replied')
                ->exists()
        );
    }

    public function test_admin_can_delete_abusive_review_and_non_admin_is_forbidden(): void
    {
        $booking = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED);
        $review = VenueReview::create([
            'booking_id' => $booking->id,
            'user_id' => $this->penyewa->id,
            'venue_id' => $this->venue->id,
            'court_id' => $this->court->id,
            'rating' => 1,
            'comment' => 'Komentar spam promosi link ilegal.',
            'is_visible' => true,
        ]);

        Sanctum::actingAs($this->pengelola);
        $this->deleteJson("/api/v1/admin/reviews/{$review->id}")->assertStatus(403);

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/admin/reviews/{$review->id}")->assertStatus(204);

        $this->assertDatabaseMissing('venue_reviews', ['id' => $review->id]);
    }

    public function test_web_ui_review_flow_and_postman_docs_include_review_group(): void
    {
        $booking = $this->makeBooking($this->penyewa, Booking::STATUS_COMPLETED);

        $this->actingAs($this->penyewa)
            ->post(route('reviews.store', $booking->id), [
                'rating' => 5,
                'comment' => 'Pengalaman bermain via web sangat memuaskan!',
            ])
            ->assertRedirect();

        $review = VenueReview::where('booking_id', $booking->id)->firstOrFail();

        $this->actingAs($this->pengelola)
            ->patch(route('reviews.reply', $review->id), [
                'owner_reply' => 'Terima kasih atas ulasannya melalui website SportVenue!',
            ])
            ->assertRedirect();

        $this->get(route('home', ['min_rating' => 4, 'sort' => '-avg_rating']))
            ->assertOk()
            ->assertSee('Champions Sport Arena')
            ->assertSee('5.0');

        $this->get(route('venues.show', $this->venue->id))
            ->assertOk()
            ->assertSee('Rating & Ulasan Penyewa', false)
            ->assertSee('Pengalaman bermain via web sangat memuaskan!')
            ->assertSee('Terima kasih atas ulasannya melalui website SportVenue!');

        $postman = $this->get(route('docs.postman'))->assertOk()->json();
        $groupNames = array_column($postman['item'], 'name');
        $this->assertContains('9. Rating & Verified Review Venue (v1.2)', $groupNames);
    }
}
