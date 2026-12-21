<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Court;
use App\Models\CourtPrice;
use App\Models\Payment;
use App\Models\ScheduleBlock;
use App\Models\SparringParticipant;
use App\Models\SparringPost;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueReview;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class DocsController extends Controller
{
    /**
     * Prepare smart, conflict-free demo data that does not collide with existing DB records.
     */
    private function prepareSmartDemoData(): array
    {
        $rand = rand(1000, 9999);
        $serverKey = (string) config('midtrans.server_key', 'SB-Mid-server-demo-key-1234567890');

        $data = [
            'penyewa_token' => '',
            'pengelola_token' => '',
            'admin_token' => '',
            'penyewa_email' => 'arif.penyewa@gmail.com',
            'pengelola_email' => 'pengelola@sportvenue.com',
            'admin_email' => 'admin@harkat.ac.id',
            'unique_register_email' => "dimas.saputra.{$rand}@sportvenue.com",
            'unique_register_phone' => '0812'.rand(10000000, 99999999),
            'unique_pengelola_email' => "mitra.arena.{$rand}@sportvenue.com",
            'unique_venue_name' => "Emerald Sport Center Kemang {$rand}",
            'unique_court_name' => "Lapangan Futsal Interlock VIP {$rand}",
            'venue_id' => 1,
            'court_id' => 1,
            'booking_id' => 1,
            'pending_user_id' => 3,
            'price_id' => 1,
            'block_id' => 1,
            'available_slot_1' => gmdate('Y-m-d\T07:00:00\Z', strtotime('+5 days')),
            'available_slot_2' => gmdate('Y-m-d\T08:00:00\Z', strtotime('+5 days')),
            'conflict_slot_1' => gmdate('Y-m-d\T12:00:00\Z', strtotime('+2 days')),
            'block_start_at' => date('Y-m-d 10:00:00', strtotime('+14 days')),
            'block_end_at' => date('Y-m-d 12:00:00', strtotime('+14 days')),
            'order_id' => 'PAY-BK-SEED-DP',
            'gross_amount' => '54000.00',
            'server_key' => $serverKey,
            'webhook_signature' => hash('sha512', 'PAY-BK-SEED-DP'.'200'.'54000.00'.$serverKey),
            'voucher_code' => 'HEMAT10',
            'voucher_id' => 1,
            'unique_voucher_code' => "PROMO{$rand}",
            'voucher_slot_1' => gmdate('Y-m-d\T09:00:00\Z', strtotime('+6 days')),
            'confirmed_booking_id' => 1,
            'sparring_id' => 1,
            'participant_id' => 1,
            'challenger_token' => '',
            'completed_booking_id' => 1,
            'review_id' => 1,
        ];

        try {
            if (! Schema::hasTable('users')) {
                return $data;
            }

            // 1. Ensure unique registration emails that do not exist in DB yet
            while (User::where('email', $data['unique_register_email'])->exists()) {
                $r = rand(10000, 99999);
                $data['unique_register_email'] = "dimas.saputra.{$r}@sportvenue.com";
            }
            while (User::where('email', $data['unique_pengelola_email'])->exists()) {
                $r = rand(10000, 99999);
                $data['unique_pengelola_email'] = "mitra.arena.{$r}@sportvenue.com";
            }

            // 2. Pre-generate active Sanctum Bearer tokens so endpoints work out-of-the-box without 401
            $penyewa = User::where('email', 'arif.penyewa@gmail.com')->first()
                ?? User::where('role', 'penyewa')->where('status', 'active')->first();
            if ($penyewa) {
                $data['penyewa_email'] = $penyewa->email;
                $data['penyewa_token'] = $penyewa->createToken('postman-auto-penyewa')->plainTextToken;
            }

            $venueWithCourt = Venue::whereHas('courts')->with('owner')->first() ?? Venue::with('owner')->first();
            $pengelola = User::where('email', 'pengelola@sportvenue.com')->first()
                ?? ($venueWithCourt?->owner)
                ?? User::where('role', 'pengelola')->where('status', 'active')->first();
            if ($pengelola) {
                $data['pengelola_email'] = $pengelola->email;
                $data['pengelola_token'] = $pengelola->createToken('postman-auto-pengelola')->plainTextToken;
            }

            $admin = User::where('email', 'admin@harkat.ac.id')->first()
                ?? User::where('role', 'admin')->where('status', 'active')->first();
            if ($admin) {
                $data['admin_email'] = $admin->email;
                $data['admin_token'] = $admin->createToken('postman-auto-admin')->plainTextToken;
            }

            $pendingUser = User::where('role', 'pengelola')->where('status', 'pending')->latest('id')->first();
            if ($pendingUser) {
                $data['pending_user_id'] = $pendingUser->id;
            }

            // 3. Venue & Court owned by active pengelola
            $venue = $pengelola
                ? (Venue::where('owner_id', $pengelola->id)->whereHas('courts')->first()
                    ?? Venue::where('owner_id', $pengelola->id)->first()
                    ?? Venue::first())
                : Venue::first();
            if ($venue) {
                $data['venue_id'] = $venue->id;
                $court = Court::where('venue_id', $venue->id)->where('is_active', true)->first()
                    ?? Court::where('is_active', true)->first();
                if ($court) {
                    $data['court_id'] = $court->id;
                }
            }

            // Ensure unique venue name & court name
            while (Venue::where('name', $data['unique_venue_name'])->exists()) {
                $data['unique_venue_name'] = 'Emerald Sport Center Kemang '.rand(1000, 9999);
            }
            while (Court::where('name', $data['unique_court_name'])->exists()) {
                $data['unique_court_name'] = 'Lapangan Futsal Interlock VIP '.rand(1000, 9999);
            }

            // 4. Find a 100% free future 2-hour slot for Create Booking (not in booking_slots or schedule_blocks)
            for ($dayOffset = 4; $dayOffset <= 60; $dayOffset++) {
                $candidateDate = Carbon::now('UTC')->addDays($dayOffset)->format('Y-m-d');
                $slot1Utc = Carbon::parse("{$candidateDate} 07:00:00", 'UTC');
                $slot2Utc = Carbon::parse("{$candidateDate} 08:00:00", 'UTC');
                $slotEndUtc = Carbon::parse("{$candidateDate} 09:00:00", 'UTC');

                $hasBookedSlot = BookingSlot::where('court_id', $data['court_id'])
                    ->whereIn('slot_start', [$slot1Utc->toDateTimeString(), $slot2Utc->toDateTimeString()])
                    ->whereHas('booking', fn ($q) => $q->whereIn('status', [
                        Booking::STATUS_PENDING_PAYMENT,
                        Booking::STATUS_CONFIRMED,
                    ]))
                    ->exists();

                $hasBlock = ScheduleBlock::where('court_id', $data['court_id'])
                    ->where('start_at', '<', $slotEndUtc->toDateTimeString())
                    ->where('end_at', '>', $slot1Utc->toDateTimeString())
                    ->exists();

                if (! $hasBookedSlot && ! $hasBlock) {
                    $data['available_slot_1'] = $slot1Utc->format('Y-m-d\TH:i:s\Z');
                    $data['available_slot_2'] = $slot2Utc->format('Y-m-d\TH:i:s\Z');
                    break;
                }
            }

            // 5. Find a guaranteed booked slot for testing 409 Conflict
            $existingActiveSlot = BookingSlot::where('court_id', $data['court_id'])
                ->whereHas('booking', fn ($q) => $q->whereIn('status', [
                    Booking::STATUS_PENDING_PAYMENT,
                    Booking::STATUS_CONFIRMED,
                ]))
                ->latest('slot_start')
                ->first();
            if ($existingActiveSlot) {
                $data['conflict_slot_1'] = Carbon::parse($existingActiveSlot->slot_start, 'UTC')->format('Y-m-d\TH:i:s\Z');
            }

            // 6. Find a conflict-free future maintenance block window
            for ($blockOffset = 15; $blockOffset <= 75; $blockOffset++) {
                $bDate = Carbon::now('UTC')->addDays($blockOffset)->format('Y-m-d');
                $bStart = "{$bDate} 10:00:00";
                $bEnd = "{$bDate} 12:00:00";

                $overlapSlot = BookingSlot::where('court_id', $data['court_id'])
                    ->where('slot_start', '<', $bEnd)
                    ->where('slot_end', '>', $bStart)
                    ->exists();
                $overlapBlock = ScheduleBlock::where('court_id', $data['court_id'])
                    ->where('start_at', '<', $bEnd)
                    ->where('end_at', '>', $bStart)
                    ->exists();

                if (! $overlapSlot && ! $overlapBlock) {
                    $data['block_start_at'] = $bStart;
                    $data['block_end_at'] = $bEnd;
                    break;
                }
            }

            // 7. Find existing Booking & Payment for Pay / Webhook / Cancel defaults
            $pendingBooking = Booking::where('status', Booking::STATUS_PENDING_PAYMENT)->latest()->first();
            $anyBooking = $pendingBooking ?? Booking::latest()->first();
            if ($anyBooking) {
                $data['booking_id'] = $anyBooking->id;
            }

            $latestPayment = Payment::latest()->first();
            if ($latestPayment) {
                $data['order_id'] = $latestPayment->order_id;
                $data['gross_amount'] = number_format((float) $latestPayment->amount, 2, '.', '');
                $data['webhook_signature'] = hash('sha512', $data['order_id'].'200'.$data['gross_amount'].$serverKey);
            }

            $demoVoucher = Voucher::where('is_active', true)
                ->where(fn ($q) => $q->whereNull('venue_id')->orWhere('venue_id', $data['venue_id']))
                ->orderBy('id')
                ->first();
            if ($demoVoucher) {
                $data['voucher_code'] = $demoVoucher->code;
                $data['voucher_id'] = $demoVoucher->id;
            }

            $latestPrice = CourtPrice::where('court_id', $data['court_id'])->latest('id')->first();
            if ($latestPrice) {
                $data['price_id'] = $latestPrice->id;
            }

            $latestBlock = ScheduleBlock::where('court_id', $data['court_id'])->latest('id')->first();
            if ($latestBlock) {
                $data['block_id'] = $latestBlock->id;
            }

            // 8. Sparring / Open Match smart demo defaults
            if (Schema::hasTable('sparring_posts')) {
                $confirmedBooking = Booking::where('status', Booking::STATUS_CONFIRMED)
                    ->whereDoesntHave('sparringPost')
                    ->latest('id')
                    ->first()
                    ?? Booking::where('status', Booking::STATUS_CONFIRMED)->latest('id')->first();
                if ($confirmedBooking) {
                    $data['confirmed_booking_id'] = $confirmedBooking->id;
                }

                $openSparring = SparringPost::where('status', SparringPost::STATUS_OPEN)->latest('id')->first()
                    ?? SparringPost::latest('id')->first();
                if ($openSparring) {
                    $data['sparring_id'] = $openSparring->id;
                    $pendingParticipant = SparringParticipant::where('sparring_post_id', $openSparring->id)
                        ->latest('id')
                        ->first();
                    if ($pendingParticipant) {
                        $data['participant_id'] = $pendingParticipant->id;
                    }
                }

                $challenger = User::where('role', 'penyewa')
                    ->where('status', 'active')
                    ->when($penyewa, fn ($q) => $q->where('id', '!=', $penyewa->id))
                    ->first();
                if ($challenger) {
                    $data['challenger_token'] = $challenger->createToken('postman-auto-challenger')->plainTextToken;
                }
            }

            // 8. Verified Venue Review demo data (Fitur 1 - TYO)
            if (Schema::hasTable('venue_reviews')) {
                $reviewableBooking = Booking::when($penyewa, fn ($q) => $q->where('user_id', $penyewa->id))
                    ->where('status', Booking::STATUS_COMPLETED)
                    ->doesntHave('review')
                    ->latest('id')
                    ->first()
                    ?? Booking::where('status', Booking::STATUS_COMPLETED)->latest('id')->first();
                if ($reviewableBooking) {
                    $data['completed_booking_id'] = $reviewableBooking->id;
                }

                $latestReview = VenueReview::latest('id')->first();
                if ($latestReview) {
                    $data['review_id'] = $latestReview->id;
                }
            }
        } catch (Throwable) {
            // Fallback to safe defaults when DB is unseeded in isolated tests
        }

        return $data;
    }

    /**
     * Show interactive API documentation.
     */
    public function index(): View
    {
        $demo = $this->prepareSmartDemoData();

        return view('docs.api', compact('demo'));
    }

    /**
     * Download or view OpenAPI v1 Specification (YAML).
     */
    public function openapi(): Response
    {
        $path = base_path('docs/openapi.yaml');
        if (! file_exists($path)) {
            abort(404, 'Spesifikasi OpenAPI tidak ditemukan.');
        }

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'text/yaml; charset=utf-8',
            'Content-Disposition' => 'inline; filename="openapi-booking-lapangan-v1.yaml"',
        ]);
    }

    /**
     * Build standard-compliant Postman v2.1 URL object with raw, protocol, host, port, path, and query.
     */
    private function buildPostmanUrl(string $urlStr): array
    {
        $parsed = parse_url($urlStr);
        $scheme = $parsed['scheme'] ?? 'http';
        $hostStr = $parsed['host'] ?? '127.0.0.1';
        $host = explode('.', $hostStr);
        $rawPath = $parsed['path'] ?? '';
        $path = array_values(array_filter(explode('/', $rawPath), fn ($p) => $p !== ''));

        $urlObject = [
            'raw' => $urlStr,
            'protocol' => $scheme,
            'host' => $host,
            'path' => $path,
        ];

        if (isset($parsed['port'])) {
            $urlObject['port'] = (string) $parsed['port'];
        }

        if (isset($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
            $queryItems = [];
            foreach ($queryParams as $k => $v) {
                $queryItems[] = [
                    'key' => (string) $k,
                    'value' => (string) $v,
                ];
            }
            $urlObject['query'] = $queryItems;
        }

        return $urlObject;
    }

    /**
     * Export downloadable Postman Collection JSON with auto-generated non-conflicting insert payloads.
     */
    public function postman(): JsonResponse
    {
        $baseUrl = url('/api/v1');
        $demo = $this->prepareSmartDemoData();

        $collection = [
            'info' => [
                'name' => 'Web Service Booking Lapangan Olahraga API v1',
                'description' => 'Dokumentasi REST API Web Service Booking Lapangan Olahraga - Kelompok 3 (Universitas Harkat Negeri 2026). Seluruh endpoint insert telah dikonfigurasi menggunakan data baru yang belum ada di sistem beserta Pre-request & Test Script otomatis.',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'variable' => [
                ['key' => 'baseUrl', 'value' => $baseUrl, 'type' => 'string'],
                ['key' => 'TOKEN', 'value' => $demo['penyewa_token'], 'type' => 'string'],
                ['key' => 'TOKEN_PENGELOLA', 'value' => $demo['pengelola_token'], 'type' => 'string'],
                ['key' => 'TOKEN_ADMIN', 'value' => $demo['admin_token'], 'type' => 'string'],
                ['key' => 'UNIQUE_REGISTER_EMAIL', 'value' => $demo['unique_register_email'], 'type' => 'string'],
                ['key' => 'UNIQUE_REGISTER_PHONE', 'value' => $demo['unique_register_phone'], 'type' => 'string'],
                ['key' => 'UNIQUE_PENGELOLA_EMAIL', 'value' => $demo['unique_pengelola_email'], 'type' => 'string'],
                ['key' => 'UNIQUE_VENUE_NAME', 'value' => $demo['unique_venue_name'], 'type' => 'string'],
                ['key' => 'UNIQUE_COURT_NAME', 'value' => $demo['unique_court_name'], 'type' => 'string'],
                ['key' => 'VENUE_ID', 'value' => (string) $demo['venue_id'], 'type' => 'string'],
                ['key' => 'COURT_ID', 'value' => (string) $demo['court_id'], 'type' => 'string'],
                ['key' => 'BOOKING_ID', 'value' => (string) $demo['booking_id'], 'type' => 'string'],
                ['key' => 'PENDING_USER_ID', 'value' => (string) $demo['pending_user_id'], 'type' => 'string'],
                ['key' => 'NEW_VENUE_ID', 'value' => (string) $demo['venue_id'], 'type' => 'string'],
                ['key' => 'NEW_COURT_ID', 'value' => (string) $demo['court_id'], 'type' => 'string'],
                ['key' => 'NEW_PRICE_ID', 'value' => (string) $demo['price_id'], 'type' => 'string'],
                ['key' => 'NEW_BLOCK_ID', 'value' => (string) $demo['block_id'], 'type' => 'string'],
                ['key' => 'AVAILABLE_SLOT_1', 'value' => $demo['available_slot_1'], 'type' => 'string'],
                ['key' => 'AVAILABLE_SLOT_2', 'value' => $demo['available_slot_2'], 'type' => 'string'],
                ['key' => 'CONFLICT_SLOT_1', 'value' => $demo['conflict_slot_1'], 'type' => 'string'],
                ['key' => 'BLOCK_START_AT', 'value' => $demo['block_start_at'], 'type' => 'string'],
                ['key' => 'BLOCK_END_AT', 'value' => $demo['block_end_at'], 'type' => 'string'],
                ['key' => 'ORDER_ID', 'value' => $demo['order_id'], 'type' => 'string'],
                ['key' => 'GROSS_AMOUNT', 'value' => $demo['gross_amount'], 'type' => 'string'],
                ['key' => 'MIDTRANS_SERVER_KEY', 'value' => $demo['server_key'], 'type' => 'string'],
                ['key' => 'WEBHOOK_SIGNATURE', 'value' => $demo['webhook_signature'], 'type' => 'string'],
                ['key' => 'VOUCHER_CODE', 'value' => $demo['voucher_code'], 'type' => 'string'],
                ['key' => 'NEW_VOUCHER_ID', 'value' => (string) $demo['voucher_id'], 'type' => 'string'],
                ['key' => 'UNIQUE_VOUCHER_CODE', 'value' => $demo['unique_voucher_code'], 'type' => 'string'],
                ['key' => 'VOUCHER_SLOT_1', 'value' => $demo['voucher_slot_1'], 'type' => 'string'],
                ['key' => 'CONFIRMED_BOOKING_ID', 'value' => (string) $demo['confirmed_booking_id'], 'type' => 'string'],
                ['key' => 'SPARRING_ID', 'value' => (string) $demo['sparring_id'], 'type' => 'string'],
                ['key' => 'PARTICIPANT_ID', 'value' => (string) $demo['participant_id'], 'type' => 'string'],
                ['key' => 'TOKEN_CHALLENGER', 'value' => $demo['challenger_token'], 'type' => 'string'],
                ['key' => 'COMPLETED_BOOKING_ID', 'value' => (string) $demo['completed_booking_id'], 'type' => 'string'],
                ['key' => 'REVIEW_ID', 'value' => (string) $demo['review_id'], 'type' => 'string'],
            ],
            'item' => [
                [
                    'name' => '1. Authentication',
                    'item' => [
                        [
                            'name' => 'Register Penyewa Baru (Auto-Unique Data)',
                            'event' => [
                                [
                                    'listen' => 'prerequest',
                                    'script' => [
                                        'exec' => [
                                            'var rand = Math.floor(10000 + Math.random() * 90000);',
                                            'pm.collectionVariables.set("UNIQUE_REGISTER_EMAIL", "dimas.saputra." + rand + "@sportvenue.com");',
                                            'pm.collectionVariables.set("UNIQUE_REGISTER_PHONE", "0812" + Math.floor(10000000 + Math.random() * 89999999));',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.token) {',
                                            '    pm.collectionVariables.set("TOKEN", jsonData.data.token);',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/register"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'name' => 'Dimas Saputra',
                                        'email' => '{{UNIQUE_REGISTER_EMAIL}}',
                                        'phone' => '{{UNIQUE_REGISTER_PHONE}}',
                                        'password' => 'password123',
                                        'password_confirmation' => 'password123',
                                        'role' => 'penyewa',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Register Calon Pengelola Baru (Pending Approval)',
                            'event' => [
                                [
                                    'listen' => 'prerequest',
                                    'script' => [
                                        'exec' => [
                                            'var rand = Math.floor(10000 + Math.random() * 90000);',
                                            'pm.collectionVariables.set("UNIQUE_PENGELOLA_EMAIL", "mitra.arena." + rand + "@sportvenue.com");',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.user && jsonData.data.user.id) {',
                                            '    pm.collectionVariables.set("PENDING_USER_ID", String(jsonData.data.user.id));',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/register"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'name' => 'Mitra Arena Nusantara',
                                        'email' => '{{UNIQUE_PENGELOLA_EMAIL}}',
                                        'phone' => '081377889900',
                                        'password' => 'password123',
                                        'password_confirmation' => 'password123',
                                        'role' => 'pengelola',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Login (Penyewa)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.token) {',
                                            '    pm.collectionVariables.set("TOKEN", jsonData.data.token);',
                                            '    console.log("Token Penyewa tersimpan di variable {{TOKEN}}");',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/login"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'email' => $demo['penyewa_email'],
                                        'password' => 'password123',
                                        'device_name' => 'postman',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Login (Pengelola)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.token) {',
                                            '    pm.collectionVariables.set("TOKEN_PENGELOLA", jsonData.data.token);',
                                            '    console.log("Token Pengelola tersimpan di variable {{TOKEN_PENGELOLA}}");',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/login"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'email' => $demo['pengelola_email'],
                                        'password' => 'password123',
                                        'device_name' => 'postman',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Login (Admin)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.token) {',
                                            '    pm.collectionVariables.set("TOKEN_ADMIN", jsonData.data.token);',
                                            '    console.log("Token Admin tersimpan di variable {{TOKEN_ADMIN}}");',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/login"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'email' => $demo['admin_email'],
                                        'password' => 'password123',
                                        'device_name' => 'postman',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Get Profile (Me)',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/me"),
                            ],
                        ],
                        [
                            'name' => 'Update Profile',
                            'request' => [
                                'method' => 'PUT',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/me"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'name' => 'Moh. Arif Prasetyo (Penyewa)',
                                        'phone' => '081987654321',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Logout',
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/logout"),
                            ],
                        ],
                        [
                            'name' => 'List Active Sessions',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/sessions"),
                            ],
                        ],
                        [
                            'name' => 'Revoke Device Session',
                            'request' => [
                                'method' => 'DELETE',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/sessions/1"),
                            ],
                        ],
                        [
                            'name' => 'Logout All Devices',
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/auth/logout-all"),
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '1b. In-App Notifications',
                    'item' => [
                        [
                            'name' => 'List Notifications',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/notifications?unread_only=0"),
                            ],
                        ],
                        [
                            'name' => 'Mark Notification As Read',
                            'request' => [
                                'method' => 'PATCH',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/notifications/1/read"),
                            ],
                        ],
                        [
                            'name' => 'Mark All Notifications As Read',
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/notifications/read-all"),
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '2. Public Discovery & Availability',
                    'item' => [
                        [
                            'name' => 'Search Venues',
                            'request' => [
                                'method' => 'GET',
                                'header' => [['key' => 'Accept', 'value' => 'application/json']],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/venues?city=Jakarta&sport=futsal"),
                            ],
                        ],
                        [
                            'name' => 'Get Venue Detail',
                            'request' => [
                                'method' => 'GET',
                                'header' => [['key' => 'Accept', 'value' => 'application/json']],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/venues/{$demo['venue_id']}"),
                            ],
                        ],
                        [
                            'name' => 'Get Court Slot Availability',
                            'request' => [
                                'method' => 'GET',
                                'header' => [['key' => 'Accept', 'value' => 'application/json']],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/courts/{$demo['court_id']}/availability?date=".date('Y-m-d', strtotime('+2 days'))),
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '3. Bookings',
                    'item' => [
                        [
                            'name' => 'Get My Bookings',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/bookings"),
                            ],
                        ],
                        [
                            'name' => 'Get Booking Detail by ID',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/bookings/{{BOOKING_ID}}"),
                            ],
                        ],
                        [
                            'name' => 'Create Booking (Atomic Lock & Hold 15 Mins)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (pm.response.code === 201 && jsonData && jsonData.data) {',
                                            '    pm.collectionVariables.set("BOOKING_ID", String(jsonData.data.id));',
                                            '    var bookedSlot = pm.collectionVariables.get("AVAILABLE_SLOT_1");',
                                            '    if (bookedSlot) {',
                                            '        pm.collectionVariables.set("CONFLICT_SLOT_1", bookedSlot);',
                                            '        var nextDay1 = new Date(new Date(bookedSlot).getTime() + 86400000);',
                                            '        var nextDay2 = new Date(nextDay1.getTime() + 3600000);',
                                            '        pm.collectionVariables.set("AVAILABLE_SLOT_1", nextDay1.toISOString().replace(".000Z", "Z"));',
                                            '        pm.collectionVariables.set("AVAILABLE_SLOT_2", nextDay2.toISOString().replace(".000Z", "Z"));',
                                            '    }',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/bookings"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'court_id' => (int) $demo['court_id'],
                                        'slots' => [
                                            '{{AVAILABLE_SLOT_1}}',
                                            '{{AVAILABLE_SLOT_2}}',
                                        ],
                                        'notes' => 'Sparring futsal persahabatan antar angkatan',
                                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Test Double Booking Conflict (409 Conflict)',
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/bookings"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'court_id' => (int) $demo['court_id'],
                                        'slots' => [
                                            '{{CONFLICT_SLOT_1}}',
                                        ],
                                        'notes' => 'Uji coba penolakan bentrok jadwal (Double Booking 409 Conflict)',
                                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Get Snap Payment Token (Midtrans Pay)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.order_id) {',
                                            '    var orderId = jsonData.order_id;',
                                            '    var amountNum = Number(jsonData.amount || (jsonData.data && jsonData.data.amount) || 54000);',
                                            '    var grossAmount = amountNum.toFixed(2);',
                                            '    var serverKey = pm.collectionVariables.get("MIDTRANS_SERVER_KEY") || "SB-Mid-server-demo-key-1234567890";',
                                            '    var sig = CryptoJS.SHA512(orderId + "200" + grossAmount + serverKey).toString(CryptoJS.enc.Hex);',
                                            '    pm.collectionVariables.set("ORDER_ID", orderId);',
                                            '    pm.collectionVariables.set("GROSS_AMOUNT", grossAmount);',
                                            '    pm.collectionVariables.set("WEBHOOK_SIGNATURE", sig);',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/bookings/{{BOOKING_ID}}/pay"),
                            ],
                        ],
                        [
                            'name' => 'Cancel Booking (Snapshot Policy Refund)',
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/bookings/{{BOOKING_ID}}/cancel"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode(['reason' => 'Perubahan jadwal latihan tim'], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '4. Pengelola Venue Management',
                    'item' => [
                        [
                            'name' => 'List Owner Venues',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/venues"),
                            ],
                        ],
                        [
                            'name' => 'Create Venue (Auto-Unique Venue)',
                            'event' => [
                                [
                                    'listen' => 'prerequest',
                                    'script' => [
                                        'exec' => [
                                            'var rand = Math.floor(1000 + Math.random() * 9000);',
                                            'pm.collectionVariables.set("UNIQUE_VENUE_NAME", "Emerald Sport Center Kemang " + rand);',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.id) {',
                                            '    pm.collectionVariables.set("NEW_VENUE_ID", String(jsonData.data.id));',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/venues"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'name' => '{{UNIQUE_VENUE_NAME}}',
                                        'city' => 'Jakarta Selatan',
                                        'address' => 'Jl. Kemang Raya No. 45, Bangka',
                                        'phone' => '081299998888',
                                        'dp_percent' => 30,
                                        'cancel_free_hours' => 24,
                                        'cancel_refund_percent' => 100,
                                        'description' => 'Fasilitas olahraga modern dengan lapangan futsal vinyl pro & badminton karpet BWF.',
                                        'image_url' => '/storage/venues/venue-champions.jpg',
                                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Update Venue',
                            'request' => [
                                'method' => 'PUT',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/venues/{{NEW_VENUE_ID}}"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'name' => 'Champions Sport Arena Jakarta',
                                        'city' => 'Jakarta Selatan',
                                        'address' => 'Jl. TB Simatupang No. 88, Cilandak',
                                        'phone' => '021-7890123',
                                        'dp_percent' => 30,
                                        'cancel_free_hours' => 24,
                                        'cancel_refund_percent' => 100,
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Create Court (Auto-Unique Court)',
                            'event' => [
                                [
                                    'listen' => 'prerequest',
                                    'script' => [
                                        'exec' => [
                                            'var rand = Math.floor(100 + Math.random() * 900);',
                                            'pm.collectionVariables.set("UNIQUE_COURT_NAME", "Lapangan Futsal Interlock VIP " + rand);',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.id) {',
                                            '    pm.collectionVariables.set("NEW_COURT_ID", String(jsonData.data.id));',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/courts"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'venue_id' => (int) $demo['venue_id'],
                                        'name' => '{{UNIQUE_COURT_NAME}}',
                                        'sport_type' => 'futsal',
                                        'image_url' => '/storage/courts/futsal-pro.jpg',
                                        'is_active' => true,
                                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Add Tier Price Rule',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.id) {',
                                            '    pm.collectionVariables.set("NEW_PRICE_ID", String(jsonData.data.id));',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/prices"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'court_id' => (int) $demo['court_id'],
                                        'day_type' => 'weekend',
                                        'start_time' => '17:00',
                                        'end_time' => '23:00',
                                        'price' => 195000,
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Block Court Schedule (Maintenance)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.id) {',
                                            '    pm.collectionVariables.set("NEW_BLOCK_ID", String(jsonData.data.id));',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/blocks"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'court_id' => (int) $demo['court_id'],
                                        'start_at' => '{{BLOCK_START_AT}}',
                                        'end_at' => '{{BLOCK_END_AT}}',
                                        'reason' => 'Perawatan berkala lantai vinyl & pengecekan lampu arena',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Update Booking Operational Status (COMPLETED / NO_SHOW)',
                            'request' => [
                                'method' => 'PATCH',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/bookings/1/status"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode(['status' => 'COMPLETED'], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Delete Schedule Block',
                            'request' => [
                                'method' => 'DELETE',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/blocks/{{NEW_BLOCK_ID}}"),
                            ],
                        ],
                        [
                            'name' => 'Delete Court Price Rule',
                            'request' => [
                                'method' => 'DELETE',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/prices/{{NEW_PRICE_ID}}"),
                            ],
                        ],
                        [
                            'name' => 'Delete Court',
                            'request' => [
                                'method' => 'DELETE',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/courts/{{NEW_COURT_ID}}"),
                            ],
                        ],
                        [
                            'name' => 'Delete Venue (Soft Guard)',
                            'request' => [
                                'method' => 'DELETE',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_PENGELOLA}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/manage/venues/{{NEW_VENUE_ID}}"),
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '5. Payments & Webhooks',
                    'item' => [
                        [
                            'name' => 'Midtrans Webhook (Valid SHA-512 Signature)',
                            'event' => [
                                [
                                    'listen' => 'prerequest',
                                    'script' => [
                                        'exec' => [
                                            'var orderId = pm.collectionVariables.get("ORDER_ID") || "PAY-BK-SEED-DP";',
                                            'var grossAmount = pm.collectionVariables.get("GROSS_AMOUNT") || "54000.00";',
                                            'var serverKey = pm.collectionVariables.get("MIDTRANS_SERVER_KEY") || "SB-Mid-server-demo-key-1234567890";',
                                            'var sig = CryptoJS.SHA512(orderId + "200" + grossAmount + serverKey).toString(CryptoJS.enc.Hex);',
                                            'pm.collectionVariables.set("WEBHOOK_SIGNATURE", sig);',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/payments/webhook/midtrans"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'order_id' => '{{ORDER_ID}}',
                                        'status_code' => '200',
                                        'gross_amount' => '{{GROSS_AMOUNT}}',
                                        'transaction_status' => 'settlement',
                                        'payment_type' => 'qris',
                                        'signature_key' => '{{WEBHOOK_SIGNATURE}}',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Test Invalid Webhook Signature (401 Unauthorized)',
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/payments/webhook/midtrans"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'order_id' => '{{ORDER_ID}}',
                                        'status_code' => '200',
                                        'gross_amount' => '{{GROSS_AMOUNT}}',
                                        'transaction_status' => 'settlement',
                                        'payment_type' => 'qris',
                                        'signature_key' => 'invalid_signature_hash_for_security_test_000000000',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Simulate Sandbox Payment (Direct Helper)',
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/payments/simulate"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'order_id' => '{{ORDER_ID}}',
                                        'transaction_status' => 'settlement',
                                        'payment_type' => 'qris',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '6. Admin Platform',
                    'item' => [
                        [
                            'name' => 'List Users',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_ADMIN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/admin/users?role=pengelola"),
                            ],
                        ],
                        [
                            'name' => 'Verify Pengelola',
                            'request' => [
                                'method' => 'PATCH',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_ADMIN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/admin/users/{{PENDING_USER_ID}}/verify"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode(['status' => 'active'], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Transactions Summary',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_ADMIN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/admin/transactions"),
                            ],
                        ],
                        [
                            'name' => 'Webhook Logs',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_ADMIN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/admin/webhook-logs"),
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '7. Sparring / Open Match',
                    'item' => [
                        [
                            'name' => 'List Open Sparrings (Public Filter)',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/sparrings?sport_type=futsal&skill_level=intermediate"),
                            ],
                        ],
                        [
                            'name' => 'Get Sparring Detail',
                            'request' => [
                                'method' => 'GET',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/sparrings/{{SPARRING_ID}}"),
                            ],
                        ],
                        [
                            'name' => 'Create Sparring Post (Host from CONFIRMED Booking)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.id) {',
                                            '    pm.collectionVariables.set("SPARRING_ID", String(jsonData.data.id));',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/bookings/{{CONFIRMED_BOOKING_ID}}/sparring"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'title' => 'Sparring Futsal Santai 5v5',
                                        'match_type' => 'sparring_team',
                                        'skill_level' => 'intermediate',
                                        'needed_slots' => 1,
                                        'cost_per_slot' => 90000,
                                        'description' => 'Cari 1 tim lawan fun game, patungan 50:50.',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Join Sparring Match (Other Penyewa)',
                            'event' => [
                                [
                                    'listen' => 'test',
                                    'script' => [
                                        'exec' => [
                                            'var jsonData = pm.response.json();',
                                            'if (jsonData && jsonData.data && jsonData.data.id) {',
                                            '    pm.collectionVariables.set("PARTICIPANT_ID", String(jsonData.data.id));',
                                            '}',
                                        ],
                                        'type' => 'text/javascript',
                                    ],
                                ],
                            ],
                            'request' => [
                                'method' => 'POST',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_CHALLENGER}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/sparrings/{{SPARRING_ID}}/join"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode([
                                        'participant_name' => 'Tim Garuda Futsal',
                                        'contact_phone' => '081234567899',
                                        'message' => 'Siap tanding 5v5, bawa jersey warna biru.',
                                    ], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Accept / Reject Sparring Participant (Host Atomic)',
                            'request' => [
                                'method' => 'PATCH',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Content-Type', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/sparrings/{{SPARRING_ID}}/participants/{{PARTICIPANT_ID}}"),
                                'body' => [
                                    'mode' => 'raw',
                                    'raw' => json_encode(['status' => 'ACCEPTED'], JSON_PRETTY_PRINT),
                                    'options' => ['raw' => ['language' => 'json']],
                                ],
                            ],
                        ],
                        [
                            'name' => 'Close Sparring Manually (Host)',
                            'request' => [
                                'method' => 'PATCH',
                                'header' => [
                                    ['key' => 'Accept', 'value' => 'application/json'],
                                    ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN}}'],
                                ],
                                'url' => $this->buildPostmanUrl("{$baseUrl}/sparrings/{{SPARRING_ID}}/close"),
                            ],
                        ],
                    ],
                ],
                $this->voucherAndSettlementPostmanGroup($baseUrl, $demo),
                $this->venueReviewPostmanGroup($baseUrl),
            ],
        ];

        return response()->json($collection, 200, [
            'Content-Disposition' => 'attachment; filename="booking-lapangan-api-v1.postman_collection.json"',
        ]);
    }

    /**
     * Postman group for Fitur 2 (v1.2): Voucher Diskon & Pelunasan Sisa DP.
     */
    private function voucherAndSettlementPostmanGroup(string $baseUrl, array $demo): array
    {
        $json = fn (string $token) => [
            ['key' => 'Accept', 'value' => 'application/json'],
            ['key' => 'Content-Type', 'value' => 'application/json'],
            ['key' => 'Authorization', 'value' => "Bearer {{{$token}}}"],
        ];
        $raw = fn (array $body) => [
            'mode' => 'raw',
            'raw' => json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'options' => ['raw' => ['language' => 'json']],
        ];
        $signWebhookScript = [
            'var jsonData = pm.response.json();',
            'if (jsonData && jsonData.order_id) {',
            '    var grossAmount = Number(jsonData.amount).toFixed(2);',
            '    var serverKey = pm.collectionVariables.get("MIDTRANS_SERVER_KEY") || "SB-Mid-server-demo-key-1234567890";',
            '    pm.collectionVariables.set("ORDER_ID", jsonData.order_id);',
            '    pm.collectionVariables.set("GROSS_AMOUNT", grossAmount);',
            '    pm.collectionVariables.set("WEBHOOK_SIGNATURE", CryptoJS.SHA512(jsonData.order_id + "200" + grossAmount + serverKey).toString(CryptoJS.enc.Hex));',
            '}',
        ];

        return [
            'name' => '8. Voucher Diskon & Pelunasan Sisa DP (v1.2)',
            'item' => [
                [
                    'name' => 'Validasi Kode Voucher (Simulasi Potongan)',
                    'request' => [
                        'method' => 'POST',
                        'header' => $json('TOKEN'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/vouchers/validate"),
                        'body' => $raw([
                            'code' => '{{VOUCHER_CODE}}',
                            'court_id' => (int) $demo['court_id'],
                            'slots' => ['{{VOUCHER_SLOT_1}}'],
                        ]),
                    ],
                ],
                [
                    'name' => 'Create Booking dengan Voucher (201)',
                    'event' => [
                        [
                            'listen' => 'prerequest',
                            'script' => [
                                'exec' => [
                                    'var d = new Date(Date.now() + (6 + Math.floor(Math.random() * 20)) * 86400000);',
                                    'd.setUTCHours(2 + Math.floor(Math.random() * 12), 0, 0, 0);',
                                    'pm.collectionVariables.set("VOUCHER_SLOT_1", d.toISOString().replace(".000Z", "Z"));',
                                ],
                                'type' => 'text/javascript',
                            ],
                        ],
                        [
                            'listen' => 'test',
                            'script' => [
                                'exec' => [
                                    'var jsonData = pm.response.json();',
                                    'if (jsonData && jsonData.data && jsonData.data.id) {',
                                    '    pm.collectionVariables.set("BOOKING_ID", jsonData.data.id);',
                                    '}',
                                ],
                                'type' => 'text/javascript',
                            ],
                        ],
                    ],
                    'request' => [
                        'method' => 'POST',
                        'header' => $json('TOKEN'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/bookings"),
                        'body' => $raw([
                            'court_id' => (int) $demo['court_id'],
                            'slots' => ['{{VOUCHER_SLOT_1}}'],
                            'voucher_code' => '{{VOUCHER_CODE}}',
                            'notes' => 'Booking dengan kode promo',
                        ]),
                    ],
                ],
                [
                    'name' => 'Bayar Pelunasan Sisa DP (Snap Token LUNAS)',
                    'event' => [
                        [
                            'listen' => 'test',
                            'script' => ['exec' => $signWebhookScript, 'type' => 'text/javascript'],
                        ],
                    ],
                    'request' => [
                        'method' => 'POST',
                        'header' => $json('TOKEN'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/bookings/{{BOOKING_ID}}/pay-remaining"),
                    ],
                ],
                [
                    'name' => 'Webhook Pelunasan (SHA-512 -> FULLY_PAID)',
                    'request' => [
                        'method' => 'POST',
                        'header' => [
                            ['key' => 'Accept', 'value' => 'application/json'],
                            ['key' => 'Content-Type', 'value' => 'application/json'],
                        ],
                        'url' => $this->buildPostmanUrl("{$baseUrl}/payments/webhook/midtrans"),
                        'body' => $raw([
                            'order_id' => '{{ORDER_ID}}',
                            'status_code' => '200',
                            'gross_amount' => '{{GROSS_AMOUNT}}',
                            'signature_key' => '{{WEBHOOK_SIGNATURE}}',
                            'transaction_status' => 'settlement',
                            'fraud_status' => 'accept',
                            'payment_type' => 'qris',
                            'transaction_id' => 'trx-lunas-demo',
                        ]),
                    ],
                ],
                [
                    'name' => 'List Voucher (Pengelola)',
                    'request' => [
                        'method' => 'GET',
                        'header' => $json('TOKEN_PENGELOLA'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/manage/vouchers"),
                    ],
                ],
                [
                    'name' => 'Create Voucher (Pengelola, Auto-Unique Code)',
                    'event' => [
                        [
                            'listen' => 'prerequest',
                            'script' => [
                                'exec' => ['pm.collectionVariables.set("UNIQUE_VOUCHER_CODE", "PROMO" + Math.floor(10000 + Math.random() * 90000));'],
                                'type' => 'text/javascript',
                            ],
                        ],
                        [
                            'listen' => 'test',
                            'script' => [
                                'exec' => [
                                    'var jsonData = pm.response.json();',
                                    'if (jsonData && jsonData.data && jsonData.data.id) {',
                                    '    pm.collectionVariables.set("NEW_VOUCHER_ID", jsonData.data.id);',
                                    '}',
                                ],
                                'type' => 'text/javascript',
                            ],
                        ],
                    ],
                    'request' => [
                        'method' => 'POST',
                        'header' => $json('TOKEN_PENGELOLA'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/manage/vouchers"),
                        'body' => $raw([
                            'venue_id' => (int) $demo['venue_id'],
                            'code' => '{{UNIQUE_VOUCHER_CODE}}',
                            'discount_type' => 'percentage',
                            'discount_value' => 15,
                            'max_discount_amount' => 30000,
                            'min_order_amount' => 100000,
                            'quota' => 25,
                            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime('+30 days')),
                        ]),
                    ],
                ],
                [
                    'name' => 'Nonaktifkan Voucher (PATCH)',
                    'request' => [
                        'method' => 'PATCH',
                        'header' => $json('TOKEN_PENGELOLA'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/manage/vouchers/{{NEW_VOUCHER_ID}}"),
                        'body' => $raw(['is_active' => false]),
                    ],
                ],
                [
                    'name' => 'Hapus Voucher Belum Terpakai (204)',
                    'request' => [
                        'method' => 'DELETE',
                        'header' => $json('TOKEN_PENGELOLA'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/manage/vouchers/{{NEW_VOUCHER_ID}}"),
                    ],
                ],
            ],
        ];
    }

    /**
     * Postman group for Fitur 1 (v1.2): Sistem Rating, Verified Review Venue & Balasan Pengelola.
     */
    private function venueReviewPostmanGroup(string $baseUrl): array
    {
        $json = fn (string $token) => [
            ['key' => 'Accept', 'value' => 'application/json'],
            ['key' => 'Content-Type', 'value' => 'application/json'],
            ['key' => 'Authorization', 'value' => "Bearer {{{$token}}}"],
        ];
        $raw = fn (array $body) => [
            'mode' => 'raw',
            'raw' => json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'options' => ['raw' => ['language' => 'json']],
        ];

        return [
            'name' => '9. Rating & Verified Review Venue (v1.2)',
            'item' => [
                [
                    'name' => 'Get Venue Reviews & Star Distribution (Public)',
                    'request' => [
                        'method' => 'GET',
                        'header' => [['key' => 'Accept', 'value' => 'application/json']],
                        'url' => $this->buildPostmanUrl("{$baseUrl}/venues/{{VENUE_ID}}/reviews"),
                    ],
                ],
                [
                    'name' => 'Filter Venues by Min Rating & Sort Highest Rating',
                    'request' => [
                        'method' => 'GET',
                        'header' => [['key' => 'Accept', 'value' => 'application/json']],
                        'url' => $this->buildPostmanUrl("{$baseUrl}/venues?min_rating=4&sort=-avg_rating"),
                    ],
                ],
                [
                    'name' => 'Submit Verified Review on COMPLETED Booking (Penyewa 201)',
                    'event' => [
                        [
                            'listen' => 'test',
                            'script' => [
                                'exec' => [
                                    'var jsonData = pm.response.json();',
                                    'if (jsonData && jsonData.data && jsonData.data.id) {',
                                    '    pm.collectionVariables.set("REVIEW_ID", String(jsonData.data.id));',
                                    '}',
                                ],
                                'type' => 'text/javascript',
                            ],
                        ],
                    ],
                    'request' => [
                        'method' => 'POST',
                        'header' => $json('TOKEN'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/bookings/{{COMPLETED_BOOKING_ID}}/review"),
                        'body' => $raw([
                            'rating' => 5,
                            'comment' => 'Lapangan sangat bersih, pencahayaan LED terang, dan pelayanan pengelola responsif.',
                        ]),
                    ],
                ],
                [
                    'name' => 'Reply to Customer Review (Pengelola 200)',
                    'request' => [
                        'method' => 'PATCH',
                        'header' => $json('TOKEN_PENGELOLA'),
                        'url' => $this->buildPostmanUrl("{$baseUrl}/manage/reviews/{{REVIEW_ID}}/reply"),
                        'body' => $raw([
                            'owner_reply' => 'Terima kasih atas ulasan positifnya! Kami tunggu kedatangan tim Anda kembali.',
                        ]),
                    ],
                ],
                [
                    'name' => 'Moderate & Delete Spam Review (Admin 204)',
                    'request' => [
                        'method' => 'DELETE',
                        'header' => [
                            ['key' => 'Accept', 'value' => 'application/json'],
                            ['key' => 'Authorization', 'value' => 'Bearer {{TOKEN_ADMIN}}'],
                        ],
                        'url' => $this->buildPostmanUrl("{$baseUrl}/admin/reviews/{{REVIEW_ID}}"),
                    ],
                ],
            ],
        ];
    }
}
