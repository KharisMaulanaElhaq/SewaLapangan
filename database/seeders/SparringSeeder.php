<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Court;
use App\Models\SparringParticipant;
use App\Models\SparringPost;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SparringSeeder extends Seeder
{
    /**
     * Seed sample Sparring / Open Match data tied to CONFIRMED future bookings.
     */
    public function run(): void
    {
        $host = User::where('email', 'arif.penyewa@gmail.com')->first()
            ?? User::where('role', 'penyewa')->where('status', 'active')->first();

        if (! $host) {
            return;
        }

        $challenger = User::firstOrCreate(
            ['email' => 'lutfi.challenger@gmail.com'],
            [
                'name' => 'Lutfi Laeli (Challenger)',
                'phone' => '081223344556',
                'password' => Hash::make('password123'),
                'role' => 'penyewa',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $court = Court::with('venue')->where('sport_type', 'futsal')->first() ?? Court::with('venue')->first();
        if (! $court) {
            return;
        }

        $futureBooking = Booking::where('user_id', $host->id)
            ->where('status', Booking::STATUS_CONFIRMED)
            ->whereHas('bookingSlots', fn ($q) => $q->where('slot_start', '>', Carbon::now()))
            ->first();

        if (! $futureBooking) {
            $matchDate = Carbon::now('Asia/Jakarta')->addDays(3)->toDateString();
            $slotStartUtc = Carbon::parse("{$matchDate} 20:00:00", 'Asia/Jakarta')->utc();
            $slotEndUtc = Carbon::parse("{$matchDate} 21:00:00", 'Asia/Jakarta')->utc();

            $futureBooking = Booking::firstOrCreate(
                ['code' => 'BK-'.date('Ymd').'-SPAR1'],
                [
                    'user_id' => $host->id,
                    'court_id' => $court->id,
                    'total_price' => 180000,
                    'dp_amount' => 54000,
                    'status' => Booking::STATUS_CONFIRMED,
                    'expires_at' => Carbon::now()->addMinutes(15),
                    'cancel_free_hours_snapshot' => 24,
                    'cancel_refund_percent_snapshot' => 100,
                    'notes' => 'Booking untuk sparring rutin malam minggu',
                ]
            );

            BookingSlot::firstOrCreate(
                ['court_id' => $court->id, 'slot_start' => $slotStartUtc],
                [
                    'booking_id' => $futureBooking->id,
                    'slot_end' => $slotEndUtc,
                    'price' => 180000,
                ]
            );
        }

        $post = SparringPost::firstOrCreate(
            ['booking_id' => $futureBooking->id],
            [
                'host_user_id' => $host->id,
                'title' => 'Sparring Futsal Santai 5v5 (Cari 1 Tim Lawan)',
                'match_type' => SparringPost::TYPE_SPARRING_TEAM,
                'skill_level' => SparringPost::SKILL_INTERMEDIATE,
                'needed_slots' => 1,
                'filled_slots' => 0,
                'cost_per_slot' => 90000,
                'description' => 'Cari 1 tim lawan futsal fun game. Patungan sewa lapangan 50:50, main sportif.',
                'status' => SparringPost::STATUS_OPEN,
            ]
        );

        SparringParticipant::firstOrCreate(
            [
                'sparring_post_id' => $post->id,
                'user_id' => $challenger->id,
            ],
            [
                'participant_name' => 'Tim Garuda FC',
                'contact_phone' => '081223344556',
                'message' => 'Halo, tim kami siap sparring 5v5 jam tersebut. Bawa jersey biru.',
                'status' => SparringParticipant::STATUS_PENDING,
            ]
        );
    }
}
