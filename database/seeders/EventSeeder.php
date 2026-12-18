<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\EventCourtSchedule;
use App\Models\EventMatch;
use App\Models\EventRegistration;
use App\Models\EventRegistrationMember;
use App\Models\ScheduleBlock;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', 'admin')->first();
        $pengelola = User::where('role', 'pengelola')->first();
        $penyewa = User::where('role', 'penyewa')->first();
        $venue = Venue::with('courts')->first();

        if (! $admin || ! $pengelola || ! $penyewa || ! $venue || $venue->courts->isEmpty()) {
            return;
        }

        $court1 = $venue->courts->first();
        $court2 = $venue->courts->skip(1)->first() ?? $court1;

        // 1. OPEN Event (Team, Paid, Refundable 80% H-48h)
        $openStart = Carbon::now('Asia/Jakarta')->addDays(14)->setTime(9, 0)->utc();
        $openEnd = Carbon::now('Asia/Jakarta')->addDays(14)->setTime(17, 0)->utc();

        $eventOpen = Event::firstOrCreate(
            ['slug' => 'sportvenue-futsal-cup-2026'],
            [
                'venue_id' => $venue->id,
                'created_by' => $pengelola->id,
                'title' => 'SportVenue Futsal Cup 2026',
                'sport_type' => $court1->sport_type ?: 'futsal',
                'event_type' => 'tournament',
                'competition_format' => Event::FORMAT_KNOCKOUT,
                'participant_type' => Event::PARTICIPANT_TEAM,
                'min_team_members' => 5,
                'max_team_members' => 10,
                'description' => "Turnamen futsal antar komunitas terbesar tahun ini di {$venue->name}.\nMenggunakan format sistem gugur berstandar resmi dengan wasit berlisensi.",
                'rules' => "1. Setiap tim wajib mendaftarkan 5–10 pemain.\n2. Wajib hadir 30 menit sebelum jadwal tanding.\n3. Menggunakan sepatu futsal sol karet (non-marking).",
                'prize_info' => "Juara 1: Rp 5.000.000 + Trofi\nJuara 2: Rp 2.500.000 + Medali\nTop Skor: Rp 500.000",
                'is_free' => false,
                'registration_fee' => 250000,
                'is_refundable' => true,
                'cancel_free_hours' => 48,
                'cancel_refund_percent' => 80,
                'max_participants' => 16,
                'registration_open_at' => Carbon::now()->subDays(3),
                'registration_close_at' => Carbon::now()->addDays(12),
                'start_at' => $openStart,
                'end_at' => $openEnd,
                'status' => Event::STATUS_OPEN,
                'approved_by' => $admin->id,
                'approved_at' => Carbon::now()->subDays(2),
            ]
        );

        if ($eventOpen->courtSchedules()->count() === 0) {
            EventCourtSchedule::create([
                'event_id' => $eventOpen->id,
                'court_id' => $court1->id,
                'start_at' => $openStart,
                'end_at' => $openEnd,
                'session_label' => 'Hari Pertandingan Utama',
            ]);
            ScheduleBlock::firstOrCreate(
                ['event_id' => $eventOpen->id, 'court_id' => $court1->id],
                [
                    'start_at' => $openStart,
                    'end_at' => $openEnd,
                    'reason' => "Event: {$eventOpen->title}",
                    'block_type' => 'event',
                ]
            );
        }

        // 2. ONGOING Event (Individual, Free, with participants + live/finished matches)
        $ongoingStart = Carbon::now('Asia/Jakarta')->addDays(20)->setTime(8, 0)->utc();
        $ongoingEnd = Carbon::now('Asia/Jakarta')->addDays(20)->setTime(15, 0)->utc();

        $eventOngoing = Event::firstOrCreate(
            ['slug' => 'badminton-singles-open-series'],
            [
                'venue_id' => $venue->id,
                'created_by' => $pengelola->id,
                'title' => 'Badminton Singles Open Series',
                'sport_type' => 'badminton',
                'event_type' => 'league',
                'competition_format' => Event::FORMAT_ROUND_ROBIN,
                'participant_type' => Event::PARTICIPANT_INDIVIDUAL,
                'min_team_members' => 1,
                'max_team_members' => 1,
                'description' => 'Kompetisi bulu tangkis tunggal putra/putri gratis untuk seluruh anggota komunitas SportVenue.',
                'rules' => 'Sistem skor rally point 21, best of 3 games.',
                'prize_info' => 'Juara 1–3 mendapatkan voucher sewa lapangan gratis 5 jam + sertifikat.',
                'is_free' => true,
                'registration_fee' => 0,
                'is_refundable' => false,
                'cancel_free_hours' => 24,
                'cancel_refund_percent' => 0,
                'max_participants' => 16,
                'registration_open_at' => Carbon::now()->subDays(10),
                'registration_close_at' => Carbon::now()->subDays(1),
                'start_at' => $ongoingStart,
                'end_at' => $ongoingEnd,
                'status' => Event::STATUS_ONGOING,
                'approved_by' => $admin->id,
                'approved_at' => Carbon::now()->subDays(9),
            ]
        );

        if ($eventOngoing->courtSchedules()->count() === 0) {
            EventCourtSchedule::create([
                'event_id' => $eventOngoing->id,
                'court_id' => $court2->id,
                'start_at' => $ongoingStart,
                'end_at' => $ongoingEnd,
                'session_label' => 'Fase Liga',
            ]);
            ScheduleBlock::firstOrCreate(
                ['event_id' => $eventOngoing->id, 'court_id' => $court2->id],
                [
                    'start_at' => $ongoingStart,
                    'end_at' => $ongoingEnd,
                    'reason' => "Event: {$eventOngoing->title}",
                    'block_type' => 'event',
                ]
            );
        }

        if ($eventOngoing->registrations()->count() === 0) {
            $p1 = EventRegistration::create([
                'registration_code' => 'EVT-SEED-001',
                'event_id' => $eventOngoing->id,
                'user_id' => $penyewa->id,
                'participant_name' => 'Raka Pratama',
                'contact_phone' => '081211112222',
                'fee_amount' => 0,
                'status' => EventRegistration::STATUS_CONFIRMED,
                'registered_at' => Carbon::now()->subDays(5),
            ]);
            $p2 = EventRegistration::create([
                'registration_code' => 'EVT-SEED-002',
                'event_id' => $eventOngoing->id,
                'user_id' => $pengelola->id,
                'participant_name' => 'Bagas Wijaya',
                'contact_phone' => '081233334444',
                'fee_amount' => 0,
                'status' => EventRegistration::STATUS_CONFIRMED,
                'registered_at' => Carbon::now()->subDays(4),
            ]);
            $p3 = EventRegistration::create([
                'registration_code' => 'EVT-SEED-003',
                'event_id' => $eventOngoing->id,
                'user_id' => $admin->id,
                'participant_name' => 'Dimas Saputra',
                'contact_phone' => '081255556666',
                'fee_amount' => 0,
                'status' => EventRegistration::STATUS_CONFIRMED,
                'registered_at' => Carbon::now()->subDays(3),
            ]);

            EventMatch::create([
                'event_id' => $eventOngoing->id,
                'court_id' => $court2->id,
                'round_name' => 'Fase Liga',
                'round_order' => 1,
                'match_number' => 1,
                'participant_a_id' => $p1->id,
                'participant_b_id' => $p2->id,
                'scheduled_at' => $ongoingStart->copy()->addMinutes(30),
                'score_a' => 2,
                'score_b' => 1,
                'score_detail' => '21-18, 19-21, 21-15',
                'winner_id' => $p1->id,
                'status' => EventMatch::STATUS_FINISHED,
            ]);

            EventMatch::create([
                'event_id' => $eventOngoing->id,
                'court_id' => $court2->id,
                'round_name' => 'Fase Liga',
                'round_order' => 1,
                'match_number' => 2,
                'participant_a_id' => $p2->id,
                'participant_b_id' => $p3->id,
                'scheduled_at' => $ongoingStart->copy()->addMinutes(90),
                'status' => EventMatch::STATUS_LIVE,
                'score_a' => 1,
                'score_b' => 0,
                'score_detail' => '21-16',
            ]);
        }

        // 3. COMPLETED Event (with Champion)
        $compStart = Carbon::now('Asia/Jakarta')->subDays(7)->setTime(9, 0)->utc();
        $compEnd = Carbon::now('Asia/Jakarta')->subDays(7)->setTime(16, 0)->utc();

        $eventCompleted = Event::firstOrCreate(
            ['slug' => 'mini-soccer-community-invitational'],
            [
                'venue_id' => $venue->id,
                'created_by' => $pengelola->id,
                'title' => 'Mini Soccer Community Invitational',
                'sport_type' => 'mini_soccer',
                'event_type' => 'tournament',
                'competition_format' => Event::FORMAT_KNOCKOUT,
                'participant_type' => Event::PARTICIPANT_TEAM,
                'min_team_members' => 7,
                'max_team_members' => 12,
                'description' => 'Turnamen eksibisi mini soccer komunitas yang telah sukses digelar.',
                'prize_info' => 'Juara 1: Trofi Bergilir + Rp 3.000.000',
                'is_free' => false,
                'registration_fee' => 300000,
                'is_refundable' => true,
                'cancel_free_hours' => 48,
                'cancel_refund_percent' => 80,
                'max_participants' => 8,
                'registration_open_at' => Carbon::now()->subDays(20),
                'registration_close_at' => Carbon::now()->subDays(9),
                'start_at' => $compStart,
                'end_at' => $compEnd,
                'status' => Event::STATUS_COMPLETED,
                'approved_by' => $admin->id,
                'approved_at' => Carbon::now()->subDays(19),
            ]
        );

        if ($eventCompleted->registrations()->count() === 0) {
            $t1 = EventRegistration::create([
                'registration_code' => 'EVT-DONE-001',
                'event_id' => $eventCompleted->id,
                'user_id' => $penyewa->id,
                'participant_name' => 'Garuda United FC',
                'contact_phone' => '081299990001',
                'fee_amount' => 300000,
                'status' => EventRegistration::STATUS_CONFIRMED,
                'registered_at' => Carbon::now()->subDays(15),
            ]);
            EventRegistrationMember::create(['registration_id' => $t1->id, 'member_name' => 'Arif Pratama', 'jersey_number' => '10', 'role_in_team' => 'captain']);

            $t2 = EventRegistration::create([
                'registration_code' => 'EVT-DONE-002',
                'event_id' => $eventCompleted->id,
                'user_id' => $pengelola->id,
                'participant_name' => 'Nusantara Strikers',
                'contact_phone' => '081299990002',
                'fee_amount' => 300000,
                'status' => EventRegistration::STATUS_CONFIRMED,
                'registered_at' => Carbon::now()->subDays(14),
            ]);
            EventRegistrationMember::create(['registration_id' => $t2->id, 'member_name' => 'Budi Santoso', 'jersey_number' => '9', 'role_in_team' => 'captain']);

            EventMatch::create([
                'event_id' => $eventCompleted->id,
                'court_id' => $court1->id,
                'round_name' => 'Final',
                'round_order' => 2,
                'match_number' => 1,
                'participant_a_id' => $t1->id,
                'participant_b_id' => $t2->id,
                'scheduled_at' => $compStart->copy()->addHours(5),
                'score_a' => 3,
                'score_b' => 1,
                'winner_id' => $t1->id,
                'status' => EventMatch::STATUS_FINISHED,
            ]);
        }

        // 4. PENDING_REVIEW Event (for Admin Moderation Demo)
        $pendStart = Carbon::now('Asia/Jakarta')->addDays(25)->setTime(10, 0)->utc();
        $pendEnd = Carbon::now('Asia/Jakarta')->addDays(25)->setTime(16, 0)->utc();

        $eventPending = Event::firstOrCreate(
            ['slug' => 'campus-basketball-3x3-challenge'],
            [
                'venue_id' => $venue->id,
                'created_by' => $pengelola->id,
                'title' => 'Campus Basketball 3x3 Challenge',
                'sport_type' => 'basketball',
                'event_type' => 'competition',
                'competition_format' => Event::FORMAT_GROUP_KNOCKOUT,
                'participant_type' => Event::PARTICIPANT_TEAM,
                'min_team_members' => 3,
                'max_team_members' => 4,
                'description' => 'Kompetisi basket 3x3 mahasiswa & umum dengan sistem grup menuju knockout.',
                'prize_info' => 'Total hadiah Rp 4.000.000',
                'is_free' => false,
                'registration_fee' => 150000,
                'is_refundable' => true,
                'cancel_free_hours' => 48,
                'cancel_refund_percent' => 80,
                'max_participants' => 12,
                'registration_open_at' => Carbon::now(),
                'registration_close_at' => Carbon::now()->addDays(22),
                'start_at' => $pendStart,
                'end_at' => $pendEnd,
                'status' => Event::STATUS_PENDING_REVIEW,
            ]
        );

        if ($eventPending->courtSchedules()->count() === 0) {
            EventCourtSchedule::create([
                'event_id' => $eventPending->id,
                'court_id' => $court1->id,
                'start_at' => $pendStart,
                'end_at' => $pendEnd,
                'session_label' => 'Turnamen 3x3',
            ]);
        }
    }
}
