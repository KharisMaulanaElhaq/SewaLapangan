@extends('layouts.app')

@section('title', 'Kelola Event & Turnamen — Portal Pengelola')

@section('content')
@php
    $venuesJson = $venues->map(fn ($v) => [
        'id' => $v->id,
        'name' => $v->name,
        'courts' => $v->courts->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'sport_type' => $c->sport_type,
        ])->values(),
    ])->values();
@endphp

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-8"
    x-data="{
        showCreateModal: {{ $errors->any() ? 'true' : 'false' }},
        venues: @js($venuesJson),
        selectedVenueId: {{ $venues->first()?->id ?? 'null' }},
        participantType: '{{ old('participant_type', 'team') }}',
        isFree: {{ old('is_free', '1') ? 'true' : 'false' }},
        schedules: [{ court_id: '', start_at: '', end_at: '', session_label: 'Hari 1' }],
        get availableCourts() {
            const v = this.venues.find(item => String(item.id) === String(this.selectedVenueId));
            return v ? v.courts : [];
        },
        addSchedule() {
            this.schedules.push({ court_id: '', start_at: '', end_at: '', session_label: 'Sesi ' + (this.schedules.length + 1) });
        },
        removeSchedule(idx) {
            if (this.schedules.length > 1) this.schedules.splice(idx, 1);
        }
    }">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('pengelola.dashboard') }}" class="text-xs font-bold text-slate-500 hover:text-emerald-700">← Dashboard Pengelola</a>
                <span class="text-slate-300">·</span>
                <span class="rounded-md bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800 uppercase">Event Manager</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black tracking-tight text-ink-900 mt-1">🏆 Kelola Event &amp; Turnamen</h1>
            <p class="text-xs text-slate-500 mt-0.5">Buat turnamen di lapangan Anda. Setelah disetujui Admin, slot otomatis diblokir agar tidak bentrok dengan booking reguler.</p>
        </div>

        <button type="button" @click="showCreateModal = true"
            class="rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-5 py-2.5 text-xs font-extrabold text-white shadow-md hover:from-emerald-700 hover:to-teal-700 transition">
            + Buat Event Baru
        </button>
    </div>

    <!-- Event Metrics -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft-xs">
            <span class="text-[11px] font-bold uppercase text-slate-400">Total Event</span>
            <p class="mt-2 text-2xl font-black font-mono text-ink-900">{{ $totalEvents }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft-xs">
            <span class="text-[11px] font-bold uppercase text-slate-400">Event Aktif (Dibuka / Berjalan)</span>
            <p class="mt-2 text-2xl font-black font-mono text-emerald-700">{{ $activeEvents }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft-xs">
            <span class="text-[11px] font-bold uppercase text-slate-400">Total Peserta Terkonfirmasi</span>
            <p class="mt-2 text-2xl font-black font-mono text-ink-900">{{ $totalParticipants }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft-xs">
            <span class="text-[11px] font-bold uppercase text-slate-400">Pendapatan Event (Settled)</span>
            <p class="mt-2 text-2xl font-black font-mono text-amber-600">Rp {{ number_format($eventRevenue, 0, ',', '.') }}</p>
        </div>
    </div>

    <!-- Events Table -->
    <div class="rounded-3xl border border-slate-200 bg-white shadow-soft-xs overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <h2 class="text-base font-extrabold text-ink-900">Daftar Event Venue Anda</h2>
        </div>

        @if($events->isEmpty())
            <div class="p-12 text-center space-y-3">
                <div class="text-4xl">🏟️</div>
                <p class="text-sm font-bold text-slate-700">Belum ada event dibuat.</p>
                <p class="text-xs text-slate-500">Klik tombol "+ Buat Event Baru" untuk menyelenggarakan turnamen pertama Anda.</p>
            </div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach($events as $ev)
                    @php
                        $sClass = match($ev->status) {
                            'OPEN' => 'bg-emerald-100 text-emerald-800',
                            'PENDING_REVIEW' => 'bg-indigo-100 text-indigo-800',
                            'REJECTED' => 'bg-rose-100 text-rose-800',
                            'ONGOING' => 'bg-amber-100 text-amber-800',
                            'COMPLETED' => 'bg-slate-200 text-slate-700',
                            'CANCELLED' => 'bg-rose-50 text-rose-600',
                            default => 'bg-slate-100 text-slate-600',
                        };
                    @endphp
                    <div class="p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4 hover:bg-slate-50/60 transition">
                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold {{ $sClass }}">{{ $ev->status_label }}</span>
                                <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase text-slate-600">{{ $ev->sport_type }}</span>
                                <span class="text-[11px] font-bold {{ $ev->is_free ? 'text-teal-700' : 'text-amber-700' }}">
                                    {{ $ev->is_free ? 'GRATIS' : 'Rp ' . number_format($ev->registration_fee, 0, ',', '.') }}
                                </span>
                            </div>
                            <h3 class="text-base font-extrabold text-ink-900">{{ $ev->title }}</h3>
                            <p class="text-xs text-slate-500">
                                📍 {{ $ev->venue->name }} · 📅 {{ $ev->start_at->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB ·
                                👥 {{ $ev->confirmed_registrations_count }}/{{ $ev->max_participants }} terkonfirmasi
                            </p>
                            @if($ev->status === 'REJECTED' && $ev->rejection_reason)
                                <p class="text-xs text-rose-600 font-semibold">Alasan Penolakan Admin: {{ $ev->rejection_reason }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <a href="{{ route('pengelola.events.manage', $ev->id) }}"
                                class="rounded-xl bg-ink-900 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 transition">
                                ⚙️ Panel Panitia
                            </a>
                            @if($ev->isPublic())
                                <a href="{{ route('events.show', $ev->slug) }}" target="_blank"
                                    class="rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                                    Lihat Publik ↗
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Create Event Modal -->
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-ink-950/70 backdrop-blur-sm p-4 overflow-y-auto">
        <div class="w-full max-w-3xl rounded-3xl bg-white p-6 sm:p-8 shadow-2xl space-y-6 my-8 max-h-[90vh] overflow-y-auto" @click.outside="showCreateModal = false">
            <div class="flex items-start justify-between border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-lg font-black text-ink-900">🏆 Buat Event / Turnamen Baru</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Jadwal lapangan dicek otomatis agar tidak bentrok dengan booking aktif, lalu diajukan ke Admin Platform.</p>
                </div>
                <button type="button" @click="showCreateModal = false" class="text-slate-400 hover:text-slate-700 font-bold">✕</button>
            </div>

            @if($errors->any())
                <div class="rounded-xl bg-rose-50 border border-rose-200 p-3 text-xs text-rose-700">
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('pengelola.events.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Pilih Venue *</label>
                        <select name="venue_id" x-model="selectedVenueId" required class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs">
                            @foreach($venues as $v)
                                <option value="{{ $v->id }}">{{ $v->name }} ({{ $v->city }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Judul Event / Turnamen *</label>
                        <input type="text" name="title" value="{{ old('title') }}" required placeholder="Contoh: SportVenue Futsal Cup 2026"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Cabang Olahraga *</label>
                        <select name="sport_type" required class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs">
                            @foreach(['futsal', 'badminton', 'basketball', 'tennis', 'mini_soccer', 'volleyball'] as $sp)
                                <option value="{{ $sp }}" {{ old('sport_type') === $sp ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $sp)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Jenis Event *</label>
                        <select name="event_type" required class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs">
                            <option value="tournament">Turnamen</option>
                            <option value="league">Liga</option>
                            <option value="competition">Perlombaan</option>
                            <option value="sparring">Sparring Resmi</option>
                            <option value="coaching_clinic">Coaching Clinic</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Format Kompetisi *</label>
                        <select name="competition_format" required class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs">
                            <option value="knockout">Sistem Gugur (Knockout)</option>
                            <option value="round_robin">Liga / Round Robin (Klasemen)</option>
                            <option value="group_knockout">Fase Grup + Gugur</option>
                            <option value="single_match">Pertandingan Tunggal / Fun Match</option>
                        </select>
                    </div>
                </div>

                <!-- Participant Type & Quota -->
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Tipe Peserta *</label>
                            <select name="participant_type" x-model="participantType" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                <option value="team">Tim / Beregu</option>
                                <option value="individual">Perorangan / Individu</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Kuota Maksimal *</label>
                            <input type="number" name="max_participants" value="{{ old('max_participants', 16) }}" min="2" max="512" required
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Batas Akhir Daftar (WIB) *</label>
                            <input type="datetime-local" name="registration_close_at" value="{{ old('registration_close_at') }}" required
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        </div>
                    </div>

                    <div x-show="participantType === 'team'" class="grid grid-cols-2 gap-4 pt-2 border-t border-slate-200">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Minimal Anggota per Tim</label>
                            <input type="number" name="min_team_members" value="{{ old('min_team_members', 5) }}" min="1" max="30"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Maksimal Anggota per Tim</label>
                            <input type="number" name="max_team_members" value="{{ old('max_team_members', 10) }}" min="1" max="30"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        </div>
                    </div>
                </div>

                <!-- Pricing & Refund Policy -->
                <div class="rounded-2xl border border-amber-200 bg-amber-50/50 p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-extrabold text-amber-950">Biaya Pendaftaran &amp; Kebijakan Refund</label>
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                            <input type="checkbox" name="is_free" value="1" x-model="isFree" class="rounded text-emerald-600">
                            <span>Event Gratis (Rp 0)</span>
                        </label>
                    </div>

                    <div x-show="!isFree" class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-amber-200/80">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Biaya Pendaftaran (Rp)</label>
                            <input type="number" name="registration_fee" value="{{ old('registration_fee', 150000) }}" min="0" step="1000"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Batas Jam Refund (H-Jam)</label>
                            <input type="number" name="cancel_free_hours" value="{{ old('cancel_free_hours', 48) }}" min="0" max="720"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Persentase Refund (%)</label>
                            <input type="number" name="cancel_refund_percent" value="{{ old('cancel_refund_percent', 80) }}" min="0" max="100"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                                <input type="checkbox" name="is_refundable" value="1" checked class="rounded text-emerald-600">
                                <span>Izinkan refund peserta bila batal sebelum batas jam (Catatan: pembatalan event oleh penyelenggara selalu refund 100%)</span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Court Schedules Repeater (Blocks slots automatically on approval!) -->
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50/40 p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <label class="text-xs font-extrabold text-emerald-950">🏟️ Jadwal Pemakaian Lapangan (Anti Double-Booking) *</label>
                            <p class="text-[11px] text-emerald-800">Slot ini dicek terhadap booking aktif &amp; otomatis diblokir setelah Admin menyetujui event.</p>
                        </div>
                        <button type="button" @click="addSchedule()" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-emerald-700">
                            + Tambah Sesi
                        </button>
                    </div>

                    <template x-for="(sched, idx) in schedules" :key="idx">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end bg-white p-3 rounded-xl border border-emerald-200/70">
                            <div class="sm:col-span-3">
                                <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Lapangan</label>
                                <select :name="`court_schedules[${idx}][court_id]`" x-model="sched.court_id" required class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs">
                                    <option value="">-- Pilih --</option>
                                    <template x-for="c in availableCourts" :key="c.id">
                                        <option :value="c.id" x-text="c.name"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Mulai (WIB)</label>
                                <input type="datetime-local" :name="`court_schedules[${idx}][start_at]`" x-model="sched.start_at" required class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Selesai (WIB)</label>
                                <input type="datetime-local" :name="`court_schedules[${idx}][end_at]`" x-model="sched.end_at" required class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Label Sesi</label>
                                <input type="text" :name="`court_schedules[${idx}][session_label]`" x-model="sched.session_label" placeholder="Hari 1" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs">
                            </div>
                            <div class="sm:col-span-1 text-right">
                                <button type="button" @click="removeSchedule(idx)" x-show="schedules.length > 1" class="text-rose-500 font-bold text-xs py-1.5">✕</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Deskripsi Event *</label>
                    <textarea name="description" rows="3" required placeholder="Jelaskan gambaran turnamen, target peserta, fasilitas, dll."
                        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">{{ old('description') }}</textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Informasi Hadiah (Opsional)</label>
                        <textarea name="prize_info" rows="2" placeholder="Juara 1: Rp 3.000.000 + Trofi..."
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">{{ old('prize_info') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Peraturan &amp; Syarat (Opsional)</label>
                        <textarea name="rules" rows="2" placeholder="Wajib bawa KTP, jersey seragam..."
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">{{ old('rules') }}</textarea>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Poster / Banner Event (Opsional, JPG/PNG/WebP max 3MB)</label>
                    <input type="file" name="banner" accept="image/*" class="w-full text-xs text-slate-500">
                </div>

                <div class="flex flex-wrap justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="showCreateModal = false" class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-slate-600">Batal</button>
                    <button type="submit" name="action_status" value="DRAFT" class="rounded-xl border border-slate-300 bg-slate-100 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-200">
                        Simpan Draf
                    </button>
                    <button type="submit" name="action_status" value="PENDING_REVIEW" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-extrabold text-white shadow-sm hover:bg-emerald-700">
                        Simpan &amp; Ajukan Persetujuan Admin →
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
