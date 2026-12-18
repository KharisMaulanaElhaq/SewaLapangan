# PRD (Product Requirements Document): Fitur Event & Turnamen — SportVenue

| Atribut | Detail |
| :--- | :--- |
| **Nama Fitur** | SportVenue Event & Tournament Management (`Event Module`) |
| **Versi Dokumen** | `v1.1.0` (Additive Feature — Pasca-UTS / Milestone M4+, termasuk Admin Approval & Kebijakan Refund) |
| **Proyek Induk** | SportVenue — Platform Web Service Booking Lapangan Olahraga (Laravel 12, MySQL 8, Sanctum, Midtrans Snap, Tailwind + Alpine.js) |
| **Referensi UX/UI** | `https://jwara.id/#tournament` & `https://jwara.id/tournaments/putra-non-reguler?tab=info` |
| **Prinsip Utama** | **100% Additive & Non-Breaking** — Zero regression terhadap 42 existing PHPUnit tests dan integrasi penuh dengan sistem Anti Double-Booking (`schedule_blocks`). |

---

## 1. Ringkasan Eksekutif & Tujuan Produk

SportVenue saat ini telah berfungsi penuh sebagai platform RESTful Web Service dan Web UI untuk reservasi lapangan olahraga dengan perlindungan anti double-booking dan pembayaran DP Midtrans Snap.

Fitur **Event** menambahkan kapabilitas penyelenggaraan **turnamen, pertandingan, sparring resmi, atau perlombaan olahraga** secara langsung di dalam venue/lapangan milik **Pengelola Lapangan**. Fitur ini bukan sekadar papan pengumuman, melainkan siklus turnamen utuh (*end-to-end*) yang mencakup:

1. **Pengajuan, Persetujuan Admin, & Pemblokiran Slot Otomatis:** Pengelola lapangan mengajukan event pada lapangan dan jam tertentu (`PENDING_REVIEW`); setelah **disetujui Admin Platform**, event tayang (`OPEN`) dan sistem secara atomik memblokir jadwal lapangan tersebut sehingga mustahil dibooking oleh penyewa reguler.
2. **Discovery Publik:** Pengunjung (termasuk guest) dapat menjelajahi menu **Event** di samping **Cari Lapangan**, mencari berdasarkan kata kunci, cabang olahraga, biaya (gratis/berbayar), tipe peserta (perorangan/tim), dan status (`Dibuka`, `Sedang Berjalan`, `Selesai`).
3. **Pendaftaran Interaktif (Perorangan & Tim) + Kebijakan Refund Adil:** Pengguna yang sudah login dapat mendaftar sebagai individu maupun mendaftarkan tim lengkap dengan daftar anggota skuad, baik untuk event **Gratis** maupun **Berbayar** (Midtrans Snap), lengkap dengan **kebijakan refund berbasis snapshot** bila peserta batal sebelum batas waktu (atau refund 100% bila event dibatalkan penyelenggara).
4. **Transparansi Progres Turnamen (Gaya Jwara.id):** Halaman detail event memiliki 4 tab terstruktur: **Informasi**, **Peserta**, **Jadwal Pertandingan**, dan **Hasil & Klasemen/Bagan**.

---

## 2. Aturan Emas Non-Breaking (Wajib Dipatuhi AI Agent)

> [!CAUTION]
> **ATURAN MUTLAK UNTUK AI AGENT PELAKSANA:**
> Fitur Event adalah modul **tambahan (additive)**. Kode yang sudah berjalan dan 42 automated tests (`php artisan test`) **TIDAK BOLEH RUSAK ATAU BERUBAH KONTRAKNYA**.

1. **Dilarang Mengubah Migration Lama:** Jangan mengedit file migration yang sudah ada di `database/migrations/`. Semua tabel baru dan kolom tambahan (seperti `event_id` nullable pada `schedule_blocks`) **WAJIB** menggunakan file migration baru.
2. **Dilarang Mengubah Tabel `payments` Booking Lama:** Tabel `payments` eksisting terikat ketat pada `booking_id NOT NULL` dan dipakai oleh `PaymentInitTest`, `PaymentWebhookTest`, serta `PaymentFinancialSummaryTest`. Pembayaran event **WAJIB** menggunakan tabel baru terpisah (`event_payments`) dengan prefix `order_id`: `PAY-EVT-...`.
3. **Isolasi Kode Modul Event:** Buat Controller, Service, Form Request, API Resource, Model, View, dan Test di file terpisah khusus domain `Event` (misal `app/Services/EventService.php`, `resources/views/events/*`, `tests/Feature/Event*Test.php`).
4. **Sentuhan Minimal pada Kode Lama (Hanya 4 Titik Terkendali):**
   - `app/Services/BookingService.php` (Perbaikan bug overlap 3 baris pada cek `ScheduleBlock` di `createBooking()` — lihat Bagian 4.2).
   - `app/Services/MidtransService.php` (1 cabang delegasi jika `order_id` berawalan `PAY-EVT-`, diteruskan ke `EventPaymentService`).
   - `app/Http/Controllers/Api/v1/Pengelola/ManageCourtController.php` (1 guard pada `destroyBlock()` agar block milik event tidak bisa dihapus sembarangan dari menu blokir manual).
   - `resources/views/layouts/app.blade.php`, `resources/views/dashboard/pengelola.blade.php`, & `resources/views/dashboard/admin.blade.php` (Penambahan menu navigasi **Event**, tombol **Kelola Event** di Pengelola, serta panel **Moderasi Event** di Admin tanpa mengubah elemen eksisting).
5. **Syarat Selesai (Definition of Done):** Menjalankan `php artisan test` wajib menghasilkan **42 test lama tetap 100% PASS** + seluruh test baru Event PASS.

---

## 3. Peran Pengguna & Matriks Hak Akses (RBAC)

Untuk menghindari ambiguitas istilah di kode existing SportVenue (`users.role`: `penyewa`, `pengelola`, `admin`):

| Aktor | Role di DB | Hak Akses pada Fitur Event |
| :--- | :--- | :--- |
| **Pengunjung (Guest)** | *(Belum Login)* | Melihat daftar Event (`/events`), mencari & memfilter Event, membuka halaman Detail Event (`/events/{slug}`) beserta tab **Informasi**, **Peserta**, **Jadwal**, dan **Hasil**. **Tidak dapat mendaftar event** (tombol Daftar mengarahkan ke `/login`). |
| **Penyewa / Peserta** | `penyewa` *(Login)* | Semua akses Guest + **Mendaftar Event** (Perorangan atau Tim), membayar biaya pendaftaran (jika berbayar), melihat riwayat event yang diikuti (**Event Saya**), melihat E-Ticket / bukti pendaftaran, membatalkan pendaftaran sebelum batas waktu, serta memantau **status refund** (`PENDING_REFUND` / `REFUNDED`). |
| **Pengelola / Pemilik Lapangan** | `pengelola` *(Login, status `active`)* | Semua akses Peserta + **Membuat draf & mengajukan persetujuan Event** hanya pada venue/lapangan miliknya (`venues.owner_id == auth()->id()`). Setelah disetujui Admin: mengelola peserta, memproses konfirmasi refund (`Mark as Refunded`), menyusun jadwal pertandingan, serta menginput skor & hasil pertandingan. |
| **Admin Platform** | `admin` *(Login)* | **Moderasi & Persetujuan Event (Approval Gate):** Meninjau event berstatus `PENDING_REVIEW`, menyetujui (`Approve` $\rightarrow$ `OPEN` + blokir slot) atau menolak (`Reject` + alasan), serta memantau seluruh event, transaksi event, dan refund. |

> **Catatan Akses Login:** Sesuai kebutuhan tim, **mendaftar event** maupun **membuat/mengelola event** mewajibkan autentikasi (`middleware('auth')` di Web dan `middleware('auth:sanctum')` di REST API). Khusus pembuatan & pengelolaan event mewajibkan `middleware('role:pengelola,admin')` serta verifikasi kepemilikan venue (`owner_id`).

---

## 4. Arsitektur Integrasi Anti Double-Booking (KRITIKAL)

Ini adalah keputusan arsitektur paling vital agar fitur Event **100% harmonis** dengan sistem Anti Double-Booking SportVenue.

### 4.1. Strategi Single Source of Truth via `schedule_blocks`

SportVenue sudah memiliki tabel `schedule_blocks (court_id, start_at, end_at, reason)` yang dibaca oleh `BookingService`. Kita memanfaatkan mekanisme ini secara atomik:

1. **Tambahkan kolom opsional ke `schedule_blocks`** via migration baru:
   - `event_id` (`unsignedBigInteger`, `nullable`, foreign key ke `events.id` dengan `cascadeOnDelete()`).
   - `block_type` (`string`, default `'maintenance'`, nilai: `'maintenance' | 'event'`).
2. **Alur Persetujuan Admin & Momen Pemblokiran Slot (`DRAFT` $\rightarrow$ `PENDING_REVIEW` $\rightarrow$ `OPEN`):**
   - Pengelola menentukan satu atau lebih sesi penggunaan lapangan (tabel `event_court_schedules`: `court_id`, `start_at`, `end_at` — mendukung event 1 hari maupun multi-hari dan multi-lapangan).
   - **Tahap 1 — Saat Pengelola Membuat / Mengajukan Event (`submitForReview` $\rightarrow$ `PENDING_REVIEW`):**
     - Sistem langsung mengecek bentrok dengan `booking_slots` dan `schedule_blocks` agar pengelola tidak mengajukan jam yang sudah terisi.
     - Status berubah menjadi `PENDING_REVIEW`. Event **belum tayang di publik** dan **belum memblokir slot** secara permanen (agar pengelola tidak bisa menyalahgunakan pengajuan spam untuk mengunci slot).
   - **Tahap 2 — Saat Admin Menyetujui Event (`approveEvent` $\rightarrow$ `OPEN`):**
     - Di dalam **`DB::transaction`** dengan **`Court::whereIn('id', $courtIds)->lockForUpdate()->get()`**:
       1. Bersihkan booking kedaluwarsa (`BookingService::expireStalePendingBookings()`).
       2. **Validasi Ulang Bentrok `booking_slots`:** Periksa apakah selama menunggu review Admin ada customer yang terlanjur booking (`slot_start < $endAt && slot_end > $startAt` pada booking aktif `PENDING_PAYMENT` / `CONFIRMED`).
          - Jika **ADA BENTROK** $\rightarrow$ Rollback & kembalikan **HTTP `409 Conflict`** dengan kode `EVENT_BOOKING_CONFLICT` beserta detail slot bentrok agar pengelola menyesuaikan jam.
       3. **Validasi Ulang Bentrok `schedule_blocks` lain:** Periksa bentrok dengan maintenance atau event lain (`start_at < $endAt && end_at > $startAt`).
          - Jika **ADA BENTROK** $\rightarrow$ Rollback & kembalikan **HTTP `409 Conflict`** dengan kode `EVENT_SCHEDULE_CONFLICT`!
       4. **Tulis Otomatis ke `schedule_blocks` & Tayangkan Event:** Insert baris ke `schedule_blocks` (`court_id`, `start_at`, `end_at`, `event_id = $event->id`, `block_type = 'event'`, `reason = "Event: {$event->title}"`), simpan `approved_by` & `approved_at`, dan ubah status menjadi `OPEN`!
   - **Tahap 2b — Saat Admin Menolak Event (`rejectEvent` $\rightarrow$ `REJECTED`):**
     - Admin wajib mengisi `rejection_reason`. Tidak ada `schedule_blocks` yang dibuat. Pengelola dapat mengedit ulang event yang ditolak lalu mengajukan review kembali (`PENDING_REVIEW`).
   - *(Catatan: Jika Admin sendiri yang membuat event, event boleh langsung masuk status `OPEN` melalui transaksi atomic lock yang sama.)*
3. **Saat Event Dibatalkan (`CANCELLED`) atau Dihapus:**
   - Hapus otomatis seluruh baris `schedule_blocks` di mana `event_id = $event->id`.
   - Seketika itu juga, lapangan kembali berstatus `available` untuk booking reguler!
   - **Proteksi Refund Peserta:** Jika event berbayar yang dibatalkan penyelenggara/admin sudah memiliki peserta berstatus `CONFIRMED`, seluruh peserta tersebut otomatis diubah statusnya menjadi `CANCELLED` dengan **`refund_amount = fee_amount` (100% Refund)** dan `refund_status = PENDING_REFUND` (lihat Bagian 4.3).
4. **Edit Jadwal Event yang Sudah Disetujui (`OPEN`):**
   - Jika pengelola mengubah jadwal lapangan (`event_court_schedules`) pada event yang sudah `OPEN`, sistem memvalidasi bentrok & menyinkronkan ulang `schedule_blocks` di dalam transaksi (atau mewajibkan re-approval jika jadwal/biaya diubah sebelum ada peserta).
5. **Proteksi Penghapusan Block Manual:**
   - Pada `ManageCourtController::destroyBlock()`, jika `$block->event_id !== null`, tolak dengan `409 Conflict` (`EVENT_BLOCK_PROTECTED`: *"Jadwal ini diblokir otomatis oleh Event aktif. Ubah atau batalkan Event untuk melepas slot."*).

### 4.2. Perbaikan Wajib Bug Overlap pada `BookingService.php`

> [!WARNING]
> **Temuan Audit Kode Eksisting (`app/Services/BookingService.php` baris 249–254):**
> Saat ini `createBooking()` mengecek `ScheduleBlock` menggunakan:
> ```php
> // KODE LAMA (RENTAN LOLOS JIKA EVENT MEMBUNGKUS PENUH SLOT BOOKING!)
> $hasBlock = ScheduleBlock::where('court_id', $court->id)
>     ->where(function ($q) use ($firstSlot, $lastSlot) {
>         $q->whereBetween('start_at', [$firstSlot, $lastSlot])
>             ->orWhereBetween('end_at', [$firstSlot, $lastSlot]);
>     })
>     ->exists();
> ```
> **Masalahnya:** Jika ada Event dari jam **08:00–17:00**, lalu customer mengirim request booking jam **10:00–11:00**, baik `08:00` maupun `17:00` **tidak berada di antara** `10:00–11:00`! Akibatnya booking akan **lolos** menabrak Event!

**Solusi Wajib di `BookingService::createBooking()` (ubah tepat 3 baris agar identik dengan `getAvailability()`):**
```php
// Cek bentrok per slot yang diminta menggunakan formula strict interval overlap
foreach ($slotStartsUtc as $slotStartStr) {
    $sStart = Carbon::parse($slotStartStr);
    $sEnd = $sStart->copy()->addMinutes($slotDuration); // gunakan durasi slot court

    $hasBlock = ScheduleBlock::where('court_id', $court->id)
        ->where('start_at', '<', $sEnd)
        ->where('end_at', '>', $sStart)
        ->exists();

    if ($hasBlock) {
        throw new Exception('Slot terpilih berbenturan dengan jadwal perawatan atau Event/Turnamen venue.');
    }
}
```
Dengan perbaikan mikro ini:
- Event 08:00–17:00 **100% memblokir** slot 10:00–11:00.
- Event 08:00–10:00 **tetap mengizinkan** customer booking jam 10:00–11:00 (tidak false-positive di titik batas 10:00).
- Tampilan halaman ketersediaan lapangan (`venues/{id}`) juga otomatis menampilkan label `Event: [Nama Event]` pada slot yang diblokir karena `getAvailability()` sudah membaca `schedule_blocks`!

### 4.3. Mekanisme Kebijakan Refund Event Berbayar (Snapshot Policy)

Mengadopsi prinsip keadilan yang sama dengan fitur Booking SportVenue, event berbayar wajib memiliki aturan refund yang transparan agar peserta merasa aman dan percaya saat mendaftar:

1. **Pengaturan Kebijakan oleh Pengelola di Master Event:**
   - `is_refundable` (`boolean`, default `true` untuk event berbayar).
   - `cancel_free_hours` (default `48` jam sebelum `event.start_at`): batas waktu minimal pembatalan agar peserta masih berhak mendapat refund.
   - `cancel_refund_percent` (default `80`%, rentang `0–100`%): persentase pengembalian dari biaya pendaftaran (`registration_fee`).
2. **Mekanisme Snapshot saat Mendaftar:**
   - Saat user mendaftar ke event, sistem menyalin nilai `cancel_free_hours` dan `cancel_refund_percent` ke kolom `cancel_free_hours_snapshot` dan `cancel_refund_percent_snapshot` pada `event_registrations`. Jika pengelola mengubah aturan setelah peserta mendaftar, hak refund peserta lama **tidak berubah**.
3. **Aturan Kalkulasi Refund Otomatis:**
   - **Kasus A — Pembatalan oleh Peserta (Event belum dimulai, status `OPEN` / `REGISTRATION_CLOSED`):**
     - Jika status pendaftaran masih `PENDING_PAYMENT` $\rightarrow$ status menjadi `CANCELLED`, kuota langsung dilepas, `refund_amount = 0`, `refund_status = NONE`.
     - Jika status sudah `CONFIRMED` dan event **Berbayar**:
       - Bila dibatalkan **$\ge$ `cancel_free_hours_snapshot` jam sebelum `event.start_at`** (dan `is_refundable == true`):
         $$\text{refund\_amount} = \text{round}\left(\text{fee\_amount} \times \frac{\text{cancel\_refund\_percent\_snapshot}}{100},\ 2\right)$$
         Status pendaftaran $\rightarrow$ `CANCELLED`, `refund_status` $\rightarrow$ `PENDING_REFUND`, dan **kuota event langsung terbuka kembali** untuk pendaftar lain.
       - Bila dibatalkan mendadak (**$<$ `cancel_free_hours_snapshot` jam sebelum `event.start_at`**) atau `is_refundable == false`:
         `refund_amount = 0`, `refund_status = NONE` *(UI wajib menampilkan dialog konfirmasi peringatan bahwa dana hangus sebelum peserta menekan konfirmasi batal)*.
   - **Kasus B — Pembatalan Event oleh Pengelola / Admin (`event.status` $\rightarrow$ `CANCELLED`):**
     - **Perlindungan 100% Peserta:** Semua pendaftar berbayar berstatus `CONFIRMED` otomatis diubah menjadi `CANCELLED` dengan **`refund_amount = fee_amount` (100% penuh)** dan `refund_status = PENDING_REFUND`, serta dicatat notifikasinya ke `notifications_log`.
   - **Kasus C — Event Sudah Berjalan (`ONGOING`) atau Selesai (`COMPLETED`):**
     - Peserta **tidak diperbolehkan membatalkan** pendaftaran (`409 CANCEL_NOT_PERMITTED`).
4. **Pelacakan Pencairan Refund (Transparansi Peserta & Panitia):**
   - Di Panel Panitia Pengelola, peserta yang batal dengan `refund_status = PENDING_REFUND` tampil jelas dengan nominal `refund_amount`.
   - Setelah pengelola mentransfer pengembalian dana (via transfer bank/e-wallet atau dashboard Midtrans), pengelola mengklik **"Tandai Sudah Direfund (`Mark as Refunded`)"** + catatan referensi transfer $\rightarrow$ `refund_status` berubah menjadi `REFUNDED`, `refunded_at` tercatat, dan peserta langsung melihat pembaruan status tersebut di halaman **Event Saya**.

---

## 5. Rancangan Basis Data (Skema Tabel Baru)

Seluruh tabel baru dibuat dalam migration terpisah (contoh: `2026_12_15_000001_create_event_system_tables.php`).

### 5.1. Relasi Entitas (ERD Ringkas)

```mermaid
erDiagram
    venues ||--o{ events : hosts
    users ||--o{ events : creates
    events ||--o{ event_court_schedules : uses_courts
    courts ||--o{ event_court_schedules : assigned_to
    events ||--o{ schedule_blocks : blocks_automatically
    events ||--o{ event_registrations : has_participants
    users ||--o{ event_registrations : registers
    event_registrations ||--o{ event_registration_members : has_squad
    event_registrations ||--o{ event_payments : pays_via
    events ||--o{ event_matches : schedules
    courts ||--o{ event_matches : played_on
    event_registrations ||--o{ event_matches : participant_a
    event_registrations ||--o{ event_matches : participant_b
```

### 5.2. Spesifikasi Tabel

#### 1. `events` (Master Event / Turnamen)
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT PK` | Primary key |
| `venue_id` | `BIGINT FK -> venues.id` | Lokasi venue tempat event diselenggarakan |
| `created_by` | `BIGINT FK -> users.id` | Pengelola/Admin pembuat event |
| `title` | `VARCHAR(255)` | Nama event (cth: *"SportVenue Futsal Cup 2026"*) |
| `slug` | `VARCHAR(255) UNIQUE` | URL ramah SEO (`/events/sportvenue-futsal-cup-2026`) |
| `sport_type` | `VARCHAR(50) INDEX` | `futsal`, `badminton`, `basketball`, `tennis`, `mini_soccer`, `volleyball`, dll. |
| `event_type` | `VARCHAR(50)` | `tournament`, `league`, `competition`, `sparring`, `coaching_clinic` |
| `competition_format` | `VARCHAR(50)` | `knockout` (Sistem Gugur), `round_robin` (Liga/Klasemen), `group_knockout`, `single_match` |
| `participant_type` | `VARCHAR(20) INDEX` | `individual` (Perorangan) atau `team` (Tim) |
| `min_team_members` | `INT DEFAULT 1` | Jika `team`, misal min 5 pemain |
| `max_team_members` | `INT DEFAULT 1` | Jika `team`, misal max 10 pemain |
| `description` | `TEXT` | Deskripsi lengkap event |
| `rules` | `TEXT NULL` | Peraturan pertandingan & persyaratan peserta |
| `prize_info` | `TEXT NULL` | Informasi hadiah (cth: *"Juara 1: Rp 5.000.000 + Trofi"*) |
| `banner_url` | `VARCHAR(255) NULL` | Poster/banner event (upload gambar) |
| `is_free` | `BOOLEAN DEFAULT true INDEX` | `true` = Gratis, `false` = Berbayar |
| `registration_fee` | `DECIMAL(12,2) DEFAULT 0` | Biaya pendaftaran per peserta/tim (0 jika gratis) |
| `is_refundable` | `BOOLEAN DEFAULT true` | Apakah event berbayar mendukung refund jika peserta batal sebelum batas waktu |
| `cancel_free_hours` | `INT UNSIGNED DEFAULT 48` | Batas jam sebelum `start_at` agar peserta berhak refund (cth: 48 jam) |
| `cancel_refund_percent` | `INT UNSIGNED DEFAULT 80` | Persentase refund dari `registration_fee` (0–100%) |
| `max_participants` | `INT UNSIGNED` | Kuota maksimal peserta/tim (cth: 16 tim / 32 atlet) |
| `registration_open_at` | `DATETIME NULL` | Waktu mulai pendaftaran dibuka |
| `registration_close_at` | `DATETIME` | Batas akhir pendaftaran |
| `start_at` | `DATETIME INDEX` | Waktu mulai pelaksanaan event (UTC) |
| `end_at` | `DATETIME INDEX` | Waktu selesai pelaksanaan event (UTC) |
| `status` | `VARCHAR(30) INDEX` | `DRAFT`, `PENDING_REVIEW`, `REJECTED`, `OPEN`, `REGISTRATION_CLOSED`, `ONGOING`, `COMPLETED`, `CANCELLED` |
| `approved_by` | `BIGINT FK -> users.id (nullable)` | Admin yang menyetujui/menolak event |
| `approved_at` | `DATETIME NULL` | Waktu persetujuan Admin |
| `rejection_reason` | `TEXT NULL` | Alasan penolakan dari Admin jika status `REJECTED` |
| `timestamps` | `TIMESTAMP` | `created_at`, `updated_at` |

> **Catatan Status UI:**
> - **Internal (Pengelola & Admin):** `DRAFT` (belum diajukan), `PENDING_REVIEW` (menunggu persetujuan Admin), `REJECTED` (ditolak Admin, bisa direvisi & diajukan ulang), `CANCELLED` (dibatalkan). Status ini **TIDAK tampil** di katalog publik `/events`.
> - **Publik (`/events`):** Hanya menampilkan **Dibuka (`OPEN`)**, **Sedang Berjalan (`ONGOING` / `REGISTRATION_CLOSED`)**, dan **Selesai (`COMPLETED`)**.

#### 2. `event_court_schedules` (Pemetaan Lapangan & Jam yang Dipakai Event)
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT PK` | Primary key |
| `event_id` | `BIGINT FK -> events.id (cascade)` | Relasi ke event |
| `court_id` | `BIGINT FK -> courts.id (cascade)` | Lapangan spesifik yang dipakai |
| `start_at` | `DATETIME` | Awal pemakaian lapangan (UTC) |
| `end_at` | `DATETIME` | Akhir pemakaian lapangan (UTC) |
| `session_label` | `VARCHAR(100) NULL` | Label opsional (cth: *"Hari 1 - Babak Penyisihan"*) |
| `timestamps` | `TIMESTAMP` | `created_at`, `updated_at` |

*(Setiap baris pada tabel ini saat status event aktif `OPEN`/`REGISTRATION_CLOSED`/`ONGOING` akan memiliki tepat 1 baris pasangan pada `schedule_blocks` dengan `event_id = event.id`.)*

#### 3. Perubahan Additive pada `schedule_blocks` (Migration Baru)
```php
Schema::table('schedule_blocks', function (Blueprint $table) {
    $table->foreignId('event_id')->nullable()->after('court_id')->constrained('events')->cascadeOnDelete();
    $table->string('block_type', 30)->default('maintenance')->after('reason')->index();
});
```

#### 4. `event_registrations` (Pendaftaran Peserta — Perorangan maupun Tim)
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT PK` | Primary key |
| `registration_code` | `VARCHAR(50) UNIQUE` | Kode unik e-ticket (cth: `EVT-202612-A8F2`) |
| `event_id` | `BIGINT FK -> events.id (cascade)` | Event yang diikuti |
| `user_id` | `BIGINT FK -> users.id (cascade)` | Akun pendaftar (Peserta individu atau Kapten Tim) |
| `participant_name` | `VARCHAR(255)` | Nama atlet (jika perorangan) atau **Nama Tim** (jika tim) |
| `contact_phone` | `VARCHAR(30)` | Nomor WA aktif peserta / kapten tim |
| `team_logo_url` | `VARCHAR(255) NULL` | Logo tim opsional |
| `group_name` | `VARCHAR(30) NULL` | Label grup opsional (cth: `"Grup A"`, `"Grup B"`) untuk klasemen |
| `notes` | `TEXT NULL` | Catatan pendaftar |
| `fee_amount` | `DECIMAL(12,2) DEFAULT 0` | Snapshot biaya pendaftaran saat mendaftar |
| `cancel_free_hours_snapshot` | `INT UNSIGNED DEFAULT 48` | Snapshot batas jam refund saat mendaftar |
| `cancel_refund_percent_snapshot` | `INT UNSIGNED DEFAULT 80` | Snapshot persentase refund saat mendaftar |
| `status` | `VARCHAR(30) INDEX` | `PENDING_PAYMENT`, `CONFIRMED`, `CANCELLED`, `EXPIRED`, `DISQUALIFIED` |
| `expires_at` | `DATETIME NULL` | Batas waktu bayar untuk event berbayar (hold kuota 30 menit) |
| `cancelled_at` | `DATETIME NULL` | Waktu pembatalan pendaftaran |
| `cancellation_reason` | `VARCHAR(255) NULL` | Alasan pembatalan oleh peserta / penyelenggara |
| `refund_amount` | `DECIMAL(12,2) DEFAULT 0` | Nominal dana yang wajib dikembalikan |
| `refund_status` | `VARCHAR(30) DEFAULT 'NONE' INDEX` | `NONE`, `PENDING_REFUND`, `REFUNDED` |
| `refunded_at` | `DATETIME NULL` | Waktu pengelola menandai refund telah ditransfer |
| `refund_reference` | `VARCHAR(150) NULL` | Catatan / nomor referensi bukti transfer refund |
| `registered_at` | `DATETIME` | Waktu pendaftaran |
| `timestamps` | `TIMESTAMP` | `created_at`, `updated_at` |
| **Proteksi Daftar Ganda** | Validasi transaksional `lockForUpdate` untuk status aktif (`PENDING_PAYMENT` / `CONFIRMED`) | Mencegah user mendaftar ganda bersamaan, namun tetap mengizinkan daftar ulang jika pendaftaran sebelumnya `CANCELLED`/`EXPIRED` |

#### 5. `event_registration_members` (Daftar Anggota Skuad — Khusus Event Tipe `team`)
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT PK` | Primary key |
| `registration_id` | `BIGINT FK -> event_registrations.id (cascade)` | Relasi ke pendaftaran tim |
| `member_name` | `VARCHAR(255)` | Nama lengkap anggota/pemain |
| `member_phone` | `VARCHAR(30) NULL` | No HP/WA opsional |
| `jersey_number` | `VARCHAR(10) NULL` | Nomor punggung opsional |
| `role_in_team` | `VARCHAR(30) DEFAULT 'player'` | `captain`, `player`, `official` |
| `timestamps` | `TIMESTAMP` | `created_at`, `updated_at` |

#### 6. `event_payments` (Pembayaran Tiket Event Berbayar — Terisolasi dari `payments` Booking)
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT PK` | Primary key |
| `registration_id` | `BIGINT FK -> event_registrations.id (cascade)` | Relasi ke pendaftaran event |
| `order_id` | `VARCHAR(100) UNIQUE` | Format wajib: `PAY-EVT-{registration_code}-{timestamp}` |
| `amount` | `DECIMAL(12,2)` | Nominal pembayaran |
| `status` | `VARCHAR(30) INDEX` | `pending`, `settlement`, `expire`, `cancel`, `refund` |
| `payment_type` | `VARCHAR(50) NULL` | `qris`, `bank_transfer`, `gopay`, dll. |
| `gateway_ref` | `VARCHAR(100) NULL` | `transaction_id` dari Midtrans |
| `snap_token` | `VARCHAR(255) NULL` | Token Snap Midtrans |
| `snap_redirect_url` | `TEXT NULL` | URL halaman bayar Midtrans |
| `paid_at` | `DATETIME NULL` | Waktu lunas |
| `raw_payload` | `JSON NULL` | Payload mentah webhook |
| `timestamps` | `TIMESTAMP` | `created_at`, `updated_at` |

#### 7. `event_matches` (Jadwal Pertandingan & Input Hasil / Skor)
| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT PK` | Primary key |
| `event_id` | `BIGINT FK -> events.id (cascade)` | Relasi ke event |
| `court_id` | `BIGINT FK -> courts.id (nullable)` | Lapangan tempat match digelar |
| `round_name` | `VARCHAR(100)` | Babak (cth: `"Grup A - Match 1"`, `"Perempat Final"`, `"Semifinal"`, `"Final"`) |
| `round_order` | `INT DEFAULT 1` | Urutan babak untuk tampilan progres/bracket |
| `match_number` | `INT DEFAULT 1` | Nomor urut pertandingan |
| `participant_a_id` | `BIGINT FK -> event_registrations.id (nullable)` | Peserta/Tim A (nullable untuk slot TBD di babak lanjutan) |
| `participant_b_id` | `BIGINT FK -> event_registrations.id (nullable)` | Peserta/Tim B (nullable untuk slot TBD) |
| `scheduled_at` | `DATETIME NULL` | Jadwal mulai tanding (UTC, tampil dalam WIB) |
| `score_a` | `INT NULL` | Skor peserta/tim A |
| `score_b` | `INT NULL` | Skor peserta/tim B |
| `score_detail` | `VARCHAR(100) NULL` | Detail set opsional (cth: Badminton/Voli: `"21-18, 19-21, 21-15"`) |
| `winner_id` | `BIGINT FK -> event_registrations.id (nullable)` | Pemenang pertandingan (null jika seri / belum selesai) |
| `status` | `VARCHAR(30) DEFAULT 'SCHEDULED'` | `SCHEDULED`, `LIVE`, `FINISHED`, `WALKOVER`, `POSTPONED` |
| `notes` | `VARCHAR(255) NULL` | Catatan wasit/panitia |
| `timestamps` | `TIMESTAMP` | `created_at`, `updated_at` |

---

## 6. Alur Pengguna & Spesifikasi Tampilan (UI/UX)

Desain UI wajib konsisten dengan *Design System* SportVenue saat ini (`Plus Jakarta Sans`, warna utama `emerald-600` & `ink-900` dark luxury glass, sudut `rounded-2xl`, responsif mobile & desktop dengan Tailwind CSS + Alpine.js).

### 6.1. Navigasi Utama (`resources/views/layouts/app.blade.php`)
- **Navbar Desktop:** Tambahkan menu **`Event`** tepat di samping **`Cari Lapangan`**:
  `SportVenue` | `Cari Lapangan` | **`Event`** | *(Booking Saya / Event Saya / Dashboard Pengelola)* | `API Dokumentasi`
- **Mobile Drawer Menu:** Tambahkan item **`Event`** pada urutan yang sama di bawah `Cari Lapangan`.
- **Untuk User Login (`penyewa`):** Tambahkan sub-menu **`Event Saya`** (di dropdown profil atau tab pada halaman Booking Saya) agar peserta mudah melihat daftar event yang sedang diikuti, status bayar, dan e-ticket peserta.

### 6.2. Halaman Katalog Event Publik (`/events` — Inspirasi `jwara.id/#tournament`)
1. **Hero Banner Ringkas (Dark Luxury Senada Halaman Home):**
   - Judul: *"Temukan Event & Turnamen Olahraga Terdekat."*
   - **Bar Pencarian & Filter Multi-Kriteria:**
     - Input pencarian bebas (`q`: nama event, venue, atau kota)
     - Filter **Status Pills**: `Semua` | `Dibuka` (`OPEN`) | `Sedang Berjalan` (`ONGOING`) | `Selesai` (`COMPLETED`)
     - Dropdown **Cabang Olahraga** (`Semua Olahraga`, `Futsal`, `Badminton`, `Basket`, `Tenis`, `Mini Soccer`, `Voli`, dll.)
     - Dropdown **Tipe Peserta** (`Semua`, `Perorangan`, `Tim`)
     - Dropdown **Biaya** (`Semua`, `Gratis`, `Berbayar`)
2. **Grid Kartu Event (`3 kolom` desktop, `1 kolom` mobile):**
   - Poster / Banner Event (dengan fallback gradient olahraga yang elegan).
   - **Badge Status di pojok gambar:**
     - Hijau Emerald (`Pendaftaran Dibuka`)
     - Amber/Merah Berdenyut (`● Sedang Berjalan`)
     - Abu-abu Slate (`Selesai`)
   - **Badge Biaya:** `GRATIS` (hijau) atau `Rp 150.000 / Tim` (emas/dark).
   - **Info Inti:** Kategori olahraga + Tipe (`Tim` / `Perorangan`), Nama Event, Lokasi Venue & Kota, Tanggal Pelaksanaan.
   - **Progress Bar Kuota:** `12 / 16 Tim Terdaftar` (atau `PENUH` jika kuota habis).
   - **Tombol Aksi:** **`Lihat Selengkapnya →`** menuju `/events/{slug}`.

### 6.3. Halaman Detail Event (`/events/{slug}?tab=info` — Inspirasi `jwara.id`)
Bagian atas menampilkan **Event Header Card** (Poster, Badge Status, Cabang Olahraga, Venue & Alamat, Tanggal, Biaya, Kuota tersisa, dan tombol utama **"Daftar Sekarang"** / **"Login untuk Mendaftar"** / **"Sudah Terdaftar"**).

Di bawah Header terdapat **4 Tab Navigasi Interaktif** (menggunakan query string `?tab=info|participants|schedule|results` agar URL bisa dibagikan langsung seperti Jwara.id):

1. **Tab 1: Informasi (`?tab=info`)**
   - Deskripsi lengkap event & ringkasan hadiah (*Prize Pool*).
   - Detail teknis: Format kompetisi (Sistem Gugur / Liga / Grup+Gugur), Tipe peserta (Perorangan atau Tim + syarat min/max pemain), Batas waktu pendaftaran.
   - **Jadwal Pemakaian Lapangan:** Menampilkan lapangan apa saja yang dipakai dan pada jam berapa saja (transparan dengan slot venue).
   - **Kebijakan Pembatalan & Refund (untuk Event Berbayar):** Menampilkan kotak informasi jelas, misal: *"Pembatalan minimal 48 jam sebelum event dimulai berhak mendapatkan refund 80% dari biaya pendaftaran. Pembatalan event oleh penyelenggara berhak refund 100%."*
   - Peraturan & Ketentuan Event.
2. **Tab 2: Peserta (`?tab=participants`)**
   - Ringkasan jumlah peserta terkonfirmasi (`12 / 16 Tim`).
   - Daftar seluruh Tim atau Peserta Perorangan berstatus `CONFIRMED`.
   - Untuk event bertipe **Tim**, setiap kartu tim dapat diklik (*expandable* via Alpine.js) untuk melihat **daftar anggota skuad** (nama pemain, kapten, nomor punggung).
3. **Tab 3: Jadwal (`?tab=schedule`)**
   - Daftar pertandingan dikelompokkan berdasarkan **Babak (`round_name`)** atau **Tanggal**.
   - Setiap kartu pertandingan menampilkan: Tanggal & Jam WIB, Nama Lapangan (`Court`), Nama Peserta/Tim A **VS** Peserta/Tim B, serta badge status (`Akan Datang`, `LIVE`, `Selesai`).
4. **Tab 4: Hasil & Progres (`?tab=results`)**
   - Menampilkan seluruh hasil skor pertandingan yang berstatus `FINISHED` / `LIVE` (termasuk detail skor set jika ada, dan highlight pemenang).
   - **Progres Visual Turnamen:**
     - Jika format `round_robin` / `group_knockout`: Menampilkan **Tabel Klasemen Otomatis** (Peringkat, Nama Tim/Peserta, Main/MP, Menang/W, Seri/D, Kalah/L, Selisih Skor/GD, Poin/Pts) yang dihitung otomatis dari `event_matches` berstatus `FINISHED`.
     - Jika format `knockout` / `group_knockout`: Menampilkan **Progres Babak / Bracket Card** terurut per babak (Penyisihan $\rightarrow$ Perempat Final $\rightarrow$ Semifinal $\rightarrow$ Final) + Banner **Juara** apabila pertandingan Final sudah selesai.

### 6.4. Alur Pendaftaran Event (Modal / Halaman Checkout)
1. **Guest klik "Daftar Sekarang"** $\rightarrow$ Redirect ke `/login` dengan intended URL kembali ke `/events/{slug}` setelah login.
2. **User Login klik "Daftar Sekarang":**
   - Jika `participant_type == 'individual'`: Form ringkas (Nama Peserta pre-filled dari `auth()->user()->name`, No HP/WA pre-filled, Catatan opsional).
   - Jika `participant_type == 'team'`: Form Tim (Nama Tim, No WA Kapten, Upload Logo Tim opsional, dan **Dynamic Repeater Anggota Skuad** dengan tombol `+ Tambah Anggota` yang divalidasi `min_team_members` s.d. `max_team_members`).
3. **Submit Pendaftaran:**
   - **Jika Event Gratis (`is_free == true`):** Status langsung `CONFIRMED`, muncul notifikasi sukses + kode E-Ticket Peserta (`EVT-...`), dan nama langsung muncul di Tab Peserta!
   - **Jika Event Berbayar (`is_free == false`):** Status `PENDING_PAYMENT` (kuota di-hold 30 menit), diarahkan ke halaman **Checkout Event** (`/event-registrations/{id}/checkout`) dengan tombol **Bayar via Midtrans Snap** (+ tombol Simulasi Bayar Sandbox di lingkungan dev/demo). Begitu webhook `settlement` masuk, status otomatis `CONFIRMED`!

### 6.5. Tampilan Sisi Pemilik / Pengelola Lapangan (`/dashboard/pengelola/events`)
Agar tidak membebani/merusak halaman `dashboard/pengelola.blade.php` yang sudah padat:
- Tambahkan 1 tombol mencolok di header Portal Pengelola: **`🏆 Kelola Event & Turnamen`** menuju `/dashboard/pengelola/events`.
- **Halaman Manajemen Event Pengelola (`/dashboard/pengelola/events`):**
  1. **Ringkasan Metrik Event:** Total Event, Event Aktif (`OPEN`/`ONGOING`), Total Peserta Terdaftar, Total Pendapatan Registrasi Event (Settled).
  2. **Daftar Event Milik Pengelola:** Tabel/card daftar event beserta status badge, jumlah pendaftar, dan tombol aksi cepat: **Kelola Event**, **Edit**, **Publikasikan / Ubah Status**, **Batalkan**.
  3. **Form Buat / Edit Event:**
     - Pilih Venue (hanya venue milik pengelola sendiri).
     - Judul, Cabang Olahraga, Tipe Event, Format Kompetisi, Upload Banner.
     - **Pengaturan Peserta:** Pilih `Perorangan` atau `Tim` (jika `Tim`, muncul input `Min Anggota` & `Max Anggota`), serta `Kuota Maksimal`.
     - **Pengaturan Biaya & Kebijakan Refund:** Toggle `Gratis` / `Berbayar` (jika `Berbayar`, muncul input `Biaya Pendaftaran Rp`, toggle `Bisa Refund`, `Batas Jam Batal Gratis Refund`, dan `Persentase Refund %`).
     - **Pemilihan Lapangan & Jam Pemakaian (Dynamic Repeater):** Pilih Lapangan (`Court`), Tanggal, Jam Mulai, Jam Selesai (bisa tambah lebih dari 1 sesi/hari/lapangan). Di sampingnya ditampilkan peringatan jelas: *"Event akan diajukan ke Admin untuk diverifikasi. Setelah disetujui, sistem otomatis memblokir slot lapangan ini dari penyewa reguler."*
     - Tombol aksi: **Simpan sebagai Draf (`DRAFT`)** atau **Simpan & Ajukan Persetujuan Admin (`PENDING_REVIEW`)**.
  4. **Halaman Panel Panitia per Event (`/dashboard/pengelola/events/{id}`):**
     - **Banner Status Persetujuan Admin:** Menampilkan badge `Menunggu Persetujuan Admin`, atau alert merah berisi `rejection_reason` jika ditolak Admin (dengan tombol **Revisi & Ajukan Ulang**).
     - **Kontrol Siklus Hidup Event:** Tombol transisi status yang aman (`DRAFT` / `REJECTED` $\rightarrow$ `PENDING_REVIEW`; setelah disetujui Admin `OPEN` $\rightarrow$ `REGISTRATION_CLOSED` $\rightarrow$ `ONGOING` $\rightarrow$ `COMPLETED`, atau `CANCELLED` dengan peringatan refund 100% jika ada peserta berbayar).
     - **Tab Manajemen Peserta & Refund:** Lihat seluruh pendaftar, status pembayaran, detail anggota skuad, filter peserta dengan **`PENDING_REFUND`**, serta tombol **"Tandai Sudah Direfund (`Mark as Refunded`)"** (+ input referensi transfer).
     - **Tab Manajemen Jadwal & Input Skor:**
       - Tambah pertandingan manual (pilih Babak, Peserta A, Peserta B, Lapangan, Tanggal & Jam).
       - Tombol bantuan **Auto-Generate Jadwal** (membuat pasangan pertandingan awal dari peserta `CONFIRMED` untuk sistem gugur atau round-robin).
       - Form inline **Update Skor & Status Match** (`SCHEDULED` $\rightarrow$ `LIVE` $\rightarrow$ `FINISHED`, isi `score_a`, `score_b`, `score_detail`, pilih `winner_id`) $\rightarrow$ langsung ter-update di halaman publik!

### 6.6. Tampilan Sisi Admin Platform (`/dashboard/admin` — Moderasi Event)
Tanpa mengubah panel verifikasi akun pengelola yang sudah berjalan:
- Tambahkan bagian/tab **"🛡️ Antrean Persetujuan Event (`Pending Review`)"** dengan badge jumlah antrean.
- Setiap kartu pengajuan event menampilkan: Nama Event, Nama Venue & Pengelola, Cabang Olahraga, Tipe Peserta, Biaya & Kebijakan Refund, Jadwal Lapangan yang diajukan, dan status pengecekan bentrok slot (*Aman / Bentrok*).
- Dua tombol aksi tegas:
  1. **`✅ Setujui & Tayangkan (Approve)`** $\rightarrow$ validasi bentrok atomik + blokir slot di `schedule_blocks` + status `OPEN`.
  2. **`❌ Tolak Pengajuan (Reject)`** $\rightarrow$ membuka modal wajib isi alasan penolakan (`rejection_reason`) $\rightarrow$ status `REJECTED`.

---

## 7. Spesifikasi Kontrak RESTful API (`/api/v1/...`)

Seluruh endpoint mematuhi standar RFC 9110, amplop JSON seragam SportVenue (`{ status, message, data, links, meta }`), dan didokumentasikan di `docs/openapi.yaml`.

### 7.1. Endpoint Publik (Guest & Authenticated)
| Method | URI | Deskripsi | Status Sukses | Error Umum |
| :--- | :--- | :--- | :---: | :--- |
| `GET` | `/api/v1/events` | Katalog event dengan filter (`q`, `status`, `sport`, `participant_type`, `is_free`, `city`, `sort`, `per_page <= 100`) & paginasi | `200` | `422` |
| `GET` | `/api/v1/events/{idOrSlug}` | Detail lengkap event (Info, jadwal lapangan, ringkasan kuota) | `200` | `404` |
| `GET` | `/api/v1/events/{idOrSlug}/participants` | Daftar peserta/tim `CONFIRMED` beserta anggota skuad | `200` | `404` |
| `GET` | `/api/v1/events/{idOrSlug}/matches` | Daftar jadwal pertandingan & hasil skor (filter `round`, `status`) | `200` | `404` |
| `GET` | `/api/v1/events/{idOrSlug}/standings` | Klasemen otomatis / progres bracket hasil turnamen | `200` | `404` |

### 7.2. Endpoint Peserta Terautentikasi (`middleware: auth:sanctum`)
| Method | URI | Deskripsi | Status Sukses | Error Umum |
| :--- | :--- | :--- | :---: | :--- |
| `GET` | `/api/v1/my-events` | Daftar pendaftaran event milik user yang login | `200` | `401` |
| `POST` | `/api/v1/events/{id}/register` | Daftar event (Perorangan/Tim) dengan *atomic quota lock* | `201` + `Location` | `401, 404, 409, 422` |
| `POST` | `/api/v1/event-registrations/{id}/pay` | Inisiasi pembayaran Midtrans Snap untuk event berbayar | `201` | `401, 403, 409` |
| `POST` | `/api/v1/event-registrations/{id}/cancel` | Membatalkan pendaftaran sendiri + kalkulasi otomatis `refund_amount` & pelepasan kuota | `200` | `401, 403, 409` |

### 7.3. Endpoint Pengelola Venue (`middleware: auth:sanctum, role:pengelola,admin`)
| Method | URI | Deskripsi | Status Sukses | Error Umum |
| :--- | :--- | :--- | :---: | :--- |
| `GET` | `/api/v1/manage/events` | Daftar event pada venue milik pengelola | `200` | `401, 403` |
| `POST` | `/api/v1/manage/events` | Buat event baru (default `DRAFT` atau langsung `PENDING_REVIEW` + cek bentrok awal) | `201` + `Location` | `401, 403, 409, 422` |
| `PUT` | `/api/v1/manage/events/{id}` | Edit detail & jadwal lapangan event (cek bentrok / re-sync `schedule_blocks` jika sudah `OPEN`) | `200` | `401, 403, 404, 409, 422` |
| `POST` | `/api/v1/manage/events/{id}/submit-review` | Pengelola mengajukan event (`DRAFT`/`REJECTED` $\rightarrow$ `PENDING_REVIEW`) ke Admin | `200` | `401, 403, 409` |
| `PATCH` | `/api/v1/manage/events/{id}/status` | Ubah status event operasional (`REGISTRATION_CLOSED`, `ONGOING`, `COMPLETED`, `CANCELLED` + auto 100% refund) | `200` | `401, 403, 409, 422` |
| `DELETE` | `/api/v1/manage/events/{id}` | Hapus event (hanya jika `DRAFT`/`REJECTED` atau belum ada peserta `CONFIRMED`, lepas block) | `200` / `204` | `401, 403, 409` |
| `PATCH` | `/api/v1/manage/event-registrations/{id}/refund` | Pengelola menandai refund peserta telah ditransfer (`PENDING_REFUND` $\rightarrow$ `REFUNDED` + `refund_reference`) | `200` | `401, 403, 409, 422` |
| `POST` | `/api/v1/manage/events/{id}/matches` | Buat jadwal pertandingan baru | `201` | `401, 403, 422` |
| `POST` | `/api/v1/manage/events/{id}/matches/generate` | Auto-generate jadwal awal dari peserta `CONFIRMED` | `201` | `401, 403, 409` |
| `PATCH` | `/api/v1/manage/event-matches/{matchId}` | Update jadwal, status (`LIVE`/`FINISHED`), skor A/B, & pemenang | `200` | `401, 403, 422` |
| `DELETE` | `/api/v1/manage/event-matches/{matchId}` | Hapus pertandingan | `204` | `401, 403` |

### 7.4. Endpoint Moderasi Admin Platform (`middleware: auth:sanctum, role:admin`)
| Method | URI | Deskripsi | Status Sukses | Error Umum |
| :--- | :--- | :--- | :---: | :--- |
| `GET` | `/api/v1/admin/events` | Daftar seluruh event lintas venue (filter `status=PENDING_REVIEW` untuk antrean moderasi) | `200` | `401, 403` |
| `PATCH` | `/api/v1/admin/events/{id}/approve` | Menyetujui event (`PENDING_REVIEW` $\rightarrow$ `OPEN`) + validasi ulang & blokir slot atomik di `schedule_blocks` | `200` | `401, 403, 409` |
| `PATCH` | `/api/v1/admin/events/{id}/reject` | Menolak event (`PENDING_REVIEW` $\rightarrow$ `REJECTED`) wajib menyertakan `rejection_reason` | `200` | `401, 403, 409, 422` |

### 7.5. Integrasi Webhook Midtrans (Zero Breaking Change)
- Endpoint eksisting `POST /api/v1/payments/webhook/{provider?}` dan `POST /api/v1/payments/simulate` tetap digunakan.
- Di awal `MidtransService::handleWebhook(array $payload)`:
  - Cek `if (str_starts_with((string) ($payload['order_id'] ?? ''), 'PAY-EVT-'))`: delegasikan ke `EventPaymentService::handleWebhook($payload)` (yang tetap memvalidasi signature SHA-512, mencatat ke `webhook_logs`, idempoten, dan mengubah `event_registrations.status` menjadi `CONFIRMED`).
  - Semua `order_id` booking lainnya tetap diproses persis seperti sebelumnya tanpa perubahan!

---

## 8. Aturan Bisnis & Error Code Semantik

| Skenario Pelanggaran | HTTP Status | Error Code | Penanganan |
| :--- | :---: | :--- | :--- |
| Pengelola membuat event pada jam yang sudah ada booking aktif | `409 Conflict` | `EVENT_BOOKING_CONFLICT` | Tolak pembuatan event; tampilkan slot yang bentrok |
| Pengelola membuat event menabrak maintenance / event lain | `409 Conflict` | `EVENT_SCHEDULE_CONFLICT` | Tolak pembuatan event |
| Customer mencoba booking slot yang dipakai Event | `409 Conflict` | `SLOT_ALREADY_LOCKED` / `409` | Ditolak otomatis oleh `BookingService` via `schedule_blocks` |
| User mendaftar event yang kuotanya sudah penuh (termasuk race condition) | `409 Conflict` | `EVENT_QUOTA_FULL` | Dilindungi `Event::lockForUpdate()` di dalam `DB::transaction` |
| User mendaftar dua kali pada event yang sama | `409 Conflict` | `ALREADY_REGISTERED` | Ditolak otomatis |
| User mendaftar saat status event bukan `OPEN` atau melewati `registration_close_at` | `409 Conflict` | `REGISTRATION_CLOSED` | Ditolak otomatis |
| Event bertipe `team` tetapi jumlah anggota `< min_team_members` atau `> max_team_members` | `422 Unprocessable Content` | `VALIDATION_ERROR` | Ditolak oleh Form Request |
| Pengelola mencoba membuat event di venue milik pengelola lain | `403 Forbidden` | `FORBIDDEN` | Verifikasi `$venue->owner_id === $user->id` |
| Pengelola mencoba mempublikasikan (`OPEN`) event secara langsung tanpa persetujuan Admin | `403 Forbidden` | `ADMIN_APPROVAL_REQUIRED` | Pengelola hanya boleh mengubah ke `PENDING_REVIEW`; hanya Admin yang bisa `approve` ke `OPEN` |
| Peserta mencoba membatalkan pendaftaran saat event sudah `ONGOING` atau `COMPLETED` | `409 Conflict` | `CANCEL_NOT_PERMITTED` | Tolak pembatalan karena event sudah berlangsung/selesai |
| Mencoba hapus manual `schedule_blocks` yang terikat pada Event | `409 Conflict` | `EVENT_BLOCK_PROTECTED` | Wajib lewat pembatalan/edit Event |

---

## 9. Rencana Implementasi Bertahap (Panduan Eksekusi untuk AI Agent)

Agar implementasi rapi, minim bug, dan setiap tahap bisa diverifikasi:

### Fase 1: Database, Model, & Perbaikan Guard Anti Double-Booking
1. Buat migration `create_event_system_tables` (6 tabel baru + kolom nullable `event_id` & `block_type` pada `schedule_blocks`).
2. Buat Models (`Event`, `EventCourtSchedule`, `EventRegistration`, `EventRegistrationMember`, `EventPayment`, `EventMatch`) beserta relasi & konstanta status.
3. Perbarui pengecekan `ScheduleBlock` di `app/Services/BookingService.php` (`createBooking()`) agar menggunakan strict interval overlap (`start_at < $sEnd && end_at > $sStart`).
4. Tambahkan guard `event_id !== null` pada `ManageCourtController::destroyBlock()`.
5. Jalankan `php artisan test` $\rightarrow$ pastikan 42 test lama tetap **100% PASS**.

### Fase 2: Service Layer & Logika Bisnis Inti
1. Buat `app/Services/EventService.php`:
   - `createEvent()`, `updateEvent()`, `submitForReview()`, `approveEvent()` (validasi ulang & insert atomik ke `schedule_blocks`), `rejectEvent()`, `updateStatus()`, `cancelEvent()` (lepas `schedule_blocks` + auto 100% refund peserta berbayar `CONFIRMED`).
   - `registerParticipant()` dengan `lockForUpdate()` anti-overbooking kuota, snapshot kebijakan refund, & validasi Perorangan vs Tim.
   - `cancelRegistration()` (hitung `refund_amount` otomatis berdasarkan snapshot + lepas kuota) & `markRefunded()`.
   - `expireStaleRegistrations()` untuk otomatis melepas kuota pendaftaran berbayar yang melewati `expires_at`.
   - `createMatch()`, `generateMatches()`, `updateMatchResult()`, `getStandings()`.
2. Buat `app/Services/EventPaymentService.php` untuk integrasi Midtrans Snap (prefix `PAY-EVT-`), verifikasi SHA-512, dan idempotensi webhook.
3. Tambahkan 1 baris delegasi `PAY-EVT-` di `MidtransService::handleWebhook()` & `PaymentWebhookController::simulate()`.

### Fase 3: RESTful API Layer & OpenAPI
1. Buat Form Requests (`StoreEventRequest`, `UpdateEventRequest`, `RejectEventRequest`, `RegisterEventRequest`, `MarkEventRefundedRequest`, `StoreEventMatchRequest`, `UpdateEventMatchRequest`).
2. Buat API Resources (`EventResource`, `EventRegistrationResource`, `EventMatchResource`).
3. Buat Controllers (`Api\v1\EventController`, `Api\v1\Pengelola\ManageEventController`, `Api\v1\Admin\AdminEventController`).
4. Daftarkan rute di `routes/api.php` (hanya append route baru, tidak mengubah route lama).
5. Tambahkan dokumentasi endpoint baru di `docs/openapi.yaml` (pastikan validasi OpenAPI tetap 0 error).

### Fase 4: Antarmuka Web (Blade + Tailwind + Alpine.js)
1. Tambahkan menu **Event** di sebelah **Cari Lapangan** pada `resources/views/layouts/app.blade.php` (desktop + mobile) dan menu **Event Saya** untuk user login.
2. Buat `Web\EventController` dan views:
   - `resources/views/events/index.blade.php` (Katalog + Search & Filter Status/Kategori/Biaya/Tipe — hanya tampilkan event yang sudah disetujui Admin)
   - `resources/views/events/show.blade.php` (Detail gaya Jwara.id: 4 Tab `?tab=info|participants|schedule|results` + Info Kebijakan Refund + Modal/Form Pendaftaran Perorangan & Tim)
   - `resources/views/events/my-events.blade.php` (Riwayat Event Peserta, E-Ticket, Tombol Batal + Info Status Refund)
   - `resources/views/events/checkout.blade.php` (Checkout Midtrans Snap untuk Event Berbayar)
3. Tambahkan tombol **Kelola Event** pada `resources/views/dashboard/pengelola.blade.php` + buat `Web\ManageEventController` & views:
   - `resources/views/dashboard/pengelola-events.blade.php` (Daftar + Form Buat/Edit Event + Status Approval/Penolakan)
   - `resources/views/dashboard/pengelola-event-manage.blade.php` (Panel Panitia: Status, Peserta & Konfirmasi Refund, Jadwal & Input Skor)
4. Tambahkan panel **Moderasi Event (`Pending Review`)** pada `resources/views/dashboard/admin.blade.php` + aksi Approve / Reject di `Web\DashboardController` (atau `Web\AdminEventController`).

### Fase 5: Seeder Demo & Automated Feature Tests (Wajib 100% Hijau)
1. Buat `EventSeeder` terpisah (opsional dipanggil di `DatabaseSeeder`) yang menyediakan contoh nyata:
   - 1 Event **Tim Berbayar** status `OPEN` (sudah disetujui Admin, kuota 16 tim, min 5 max 10 pemain, refund 80% H-48 jam).
   - 1 Event **Perorangan Gratis** status `ONGOING` lengkap dengan peserta terdaftar, jadwal pertandingan, dan beberapa skor hasil yang sudah masuk.
   - 1 Event status `COMPLETED` lengkap dengan hasil akhir dan klasemen/juara.
   - 1 Event status `PENDING_REVIEW` agar alur approval Admin langsung bisa diuji/didemokan.
2. Buat PHPUnit Feature Tests baru:
   - `tests/Feature/EventApprovalAndConflictGuardTest.php`:
     - Pengelola mengajukan event $\rightarrow$ status `PENDING_REVIEW` (belum muncul di `/api/v1/events` publik dan belum memblokir slot).
     - Pengelola tidak bisa bypass langsung ke `OPEN` (`403 ADMIN_APPROVAL_REQUIRED`).
     - Admin **Approve** $\rightarrow$ status menjadi `OPEN`, otomatis membuat `schedule_blocks`, dan **memblokir `BookingService::createBooking()`** (termasuk booking 1 jam di tengah event 8 jam!).
     - Admin **Reject** $\rightarrow$ status `REJECTED` + tersimpan `rejection_reason`, tidak ada slot yang terblokir.
     - Approve gagal (`409 EVENT_BOOKING_CONFLICT`) jika selama menunggu review ternyata ada customer yang booking jam tersebut.
     - Membatalkan event otomatis melepas `schedule_blocks` sehingga lapangan bisa dibooking lagi, dan block milik event tidak bisa dihapus manual lewat endpoint delete block.
   - `tests/Feature/EventRegistrationAndRefundTest.php`:
     - Guest bisa lihat daftar & detail event, tetapi **wajib login (`401`/redirect)** untuk mendaftar.
     - Pendaftaran **Perorangan Gratis** langsung `CONFIRMED`.
     - Pendaftaran **Tim Berbayar** memvalidasi jumlah anggota, berstatus `PENDING_PAYMENT`, menghasilkan `snap_token` (`PAY-EVT-...`), dan menjadi `CONFIRMED` via webhook valid (idempoten & tolak signature palsu `401`).
     - **Uji Refund Peserta:** Batal $\ge$ `cancel_free_hours_snapshot` menghasilkan `refund_amount` sesuai persentase & `refund_status = PENDING_REFUND` + kuota kembali terbuka; batal mendadak menghasilkan `refund_amount = 0`; pengelola menandai `Mark as Refunded` mengubah status ke `REFUNDED`.
     - **Uji Refund Pembatalan Event oleh Pengelola:** Semua peserta berbayar `CONFIRMED` otomatis menerima **100% refund (`PENDING_REFUND`)**.
     - Uji konkurensi kuota penuh (`409 EVENT_QUOTA_FULL`) & anti daftar ganda (`409 ALREADY_REGISTERED`).
   - `tests/Feature/EventMatchAndStandingsTest.php`:
     - Pengelola menyusun jadwal, input skor, dan endpoint standings menghitung klasemen/pemenang secara akurat.
     - Pengelola tidak bisa mengelola event milik pengelola lain (`403`).
3. Jalankan `php artisan test` penuh: verifikasi **seluruh 42 test lama + seluruh test baru Event lulus 100%**.
