@extends('layouts.app')

@section('title', 'Panel Panitia: ' . $event->title)

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-6" x-data="{ panelTab: 'participants' }">
    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <div class="flex items-center gap-2 text-xs">
                <a href="{{ route('pengelola.events.index') }}" class="font-bold text-slate-500 hover:text-emerald-700">← Kelola Event</a>
                <span class="text-slate-300">·</span>
                <span class="rounded-full bg-ink-900 px-2.5 py-0.5 text-[10px] font-extrabold text-white">{{ $event->status_label }}</span>
            </div>
            <h1 class="text-2xl font-black text-ink-900 mt-1">{{ $event->title }}</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                📍 {{ $event->venue->name }} · {{ strtoupper($event->sport_type) }} · {{ $event->format_label }} ·
                {{ $event->is_free ? 'GRATIS' : 'Rp ' . number_format($event->registration_fee, 0, ',', '.') }}
            </p>
        </div>

        <!-- Lifecycle Action Controls -->
        <div class="flex flex-wrap items-center gap-2">
            @if(in_array($event->status, ['DRAFT', 'REJECTED']))
                <form action="{{ route('pengelola.events.submit_review', $event->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-extrabold text-white hover:bg-indigo-700 transition">
                        📤 Ajukan Persetujuan Admin
                    </button>
                </form>
            @endif

            @if($event->status === 'OPEN')
                <form action="{{ route('pengelola.events.status', $event->id) }}" method="POST">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="ONGOING">
                    <button type="submit" class="rounded-xl bg-amber-500 px-4 py-2 text-xs font-extrabold text-white hover:bg-amber-600 transition">
                        🔥 Mulai Event (Sedang Berjalan)
                    </button>
                </form>
            @endif

            @if(in_array($event->status, ['OPEN', 'REGISTRATION_CLOSED', 'ONGOING']))
                <form action="{{ route('pengelola.events.status', $event->id) }}" method="POST">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="COMPLETED">
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-extrabold text-white hover:bg-emerald-700 transition">
                        🏁 Tandai Selesai
                    </button>
                </form>

                <form action="{{ route('pengelola.events.status', $event->id) }}" method="POST"
                    onsubmit="return confirm('PERHATIAN: Membatalkan event akan otomatis melepas blokir slot lapangan DAN memberikan hak refund 100% kepada seluruh peserta berbayar yang sudah terkonfirmasi. Lanjutkan?')">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="CANCELLED">
                    <button type="submit" class="rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100 transition">
                        ✕ Batalkan Event
                    </button>
                </form>
            @endif

            @if($event->isPublic())
                <a href="{{ route('events.show', $event->slug) }}" target="_blank" class="rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
                    Halaman Publik ↗
                </a>
            @endif
        </div>
    </div>

    <!-- Approval / Rejection Alert Banner -->
    @if($event->status === 'PENDING_REVIEW')
        <div class="rounded-2xl border border-indigo-200 bg-indigo-50 p-4 text-xs text-indigo-900">
            <strong>⏳ Menunggu Persetujuan Admin Platform:</strong> Event ini belum tayang di publik dan belum memblokir slot lapangan hingga disetujui oleh Admin.
        </div>
    @elseif($event->status === 'REJECTED')
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-900">
            <strong>❌ Ditolak oleh Admin:</strong> {{ $event->rejection_reason ?? 'Silakan tinjau kembali detail event.' }}
        </div>
    @endif

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button type="button" @click="panelTab = 'participants'"
            :class="panelTab === 'participants' ? 'bg-ink-900 text-white' : 'bg-white text-slate-600 border border-slate-200'"
            class="rounded-xl px-4 py-2 text-xs font-extrabold transition">
            👥 Peserta &amp; Antrean Refund ({{ $event->registrations->count() }} @if($pendingRefunds->count() > 0) · {{ $pendingRefunds->count() }} Refund @endif)
        </button>
        <button type="button" @click="panelTab = 'matches'"
            :class="panelTab === 'matches' ? 'bg-ink-900 text-white' : 'bg-white text-slate-600 border border-slate-200'"
            class="rounded-xl px-4 py-2 text-xs font-extrabold transition">
            📅 Jadwal &amp; Input Skor ({{ $event->matches->count() }})
        </button>
    </div>

    <!-- TAB 1: PARTICIPANTS & REFUNDS -->
    <div x-show="panelTab === 'participants'" class="space-y-6">
        @if($pendingRefunds->isNotEmpty())
            <div class="rounded-3xl border border-amber-300 bg-amber-50/70 p-6 space-y-4">
                <div>
                    <h3 class="text-sm font-black text-amber-950">💸 Antrean Pengembalian Dana (PENDING_REFUND: {{ $pendingRefunds->count() }})</h3>
                    <p class="text-xs text-amber-800">Tandai sudah direfund setelah Anda mentransfer pengembalian dana ke peserta.</p>
                </div>
                <div class="space-y-3">
                    @foreach($pendingRefunds as $pr)
                        <div class="rounded-2xl bg-white border border-amber-200 p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                            <div class="text-xs">
                                <p class="font-extrabold text-ink-900">{{ $pr->participant_name }} <span class="font-mono text-slate-500">({{ $pr->registration_code }})</span></p>
                                <p class="text-slate-600">Kontak WA: <strong>{{ $pr->contact_phone }}</strong> · Alasan batal: {{ $pr->cancellation_reason }}</p>
                                <p class="text-amber-800 font-black font-mono mt-1">Nominal Refund: Rp {{ number_format($pr->refund_amount, 0, ',', '.') }}</p>
                            </div>
                            <form action="{{ route('pengelola.events.refund', $pr->id) }}" method="POST" class="flex flex-wrap items-center gap-2">
                                @csrf @method('PATCH')
                                <input type="text" name="refund_reference" placeholder="No. Ref Transfer (opsional)"
                                    class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 transition">
                                    ✓ Tandai Sudah Direfund
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="rounded-3xl border border-slate-200 bg-white shadow-soft-xs overflow-hidden">
            <div class="p-5 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-ink-900">Seluruh Pendaftar ({{ $confirmedParticipants->count() }} Terkonfirmasi / {{ $event->max_participants }} Kuota)</h3>
            </div>
            @if($event->registrations->isEmpty())
                <p class="p-8 text-center text-xs text-slate-400 italic">Belum ada peserta yang mendaftar.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-400 border-b border-slate-100">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-5 py-3">Nama Peserta / Tim</th>
                                <th class="px-5 py-3">Kontak WA</th>
                                <th class="px-5 py-3">Biaya</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3">Refund</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($event->registrations as $r)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3.5 font-mono font-bold text-slate-600">{{ $r->registration_code }}</td>
                                    <td class="px-5 py-3.5">
                                        <p class="font-extrabold text-ink-900">{{ $r->participant_name }}</p>
                                        @if($r->members->isNotEmpty())
                                            <p class="text-[11px] text-slate-500">Skuad: {{ $r->members->pluck('member_name')->join(', ') }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 font-mono text-slate-600">{{ $r->contact_phone }}</td>
                                    <td class="px-5 py-3.5 font-mono">{{ (float)$r->fee_amount <= 0 ? 'GRATIS' : 'Rp ' . number_format($r->fee_amount, 0, ',', '.') }}</td>
                                    <td class="px-5 py-3.5 font-bold">{{ $r->status }}</td>
                                    <td class="px-5 py-3.5 text-[11px]">
                                        @if($r->refund_status !== 'NONE')
                                            <span class="font-bold {{ $r->refund_status === 'REFUNDED' ? 'text-emerald-700' : 'text-amber-700' }}">
                                                {{ $r->refund_status }} (Rp {{ number_format($r->refund_amount, 0, ',', '.') }})
                                            </span>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- TAB 2: MATCHES SCHEDULE & SCORE ENTRY -->
    <div x-show="panelTab === 'matches'" x-cloak class="space-y-6">
        <!-- Quick Actions: Auto-generate & Manual Add Match -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-4">
                <h3 class="text-sm font-extrabold text-ink-900">⚡ Auto-Generate Jadwal</h3>
                <p class="text-xs text-slate-500">Buat jadwal pertandingan awal secara otomatis berdasarkan peserta yang sudah berstatus <strong>CONFIRMED</strong> (Format: {{ $event->format_label }}).</p>
                <form action="{{ route('pengelola.events.matches.generate', $event->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-extrabold text-white hover:bg-indigo-700 transition">
                        ⚡ Generate Jadwal Otomatis
                    </button>
                </form>
            </div>

            <div class="lg:col-span-2 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-4">
                <h3 class="text-sm font-extrabold text-ink-900">➕ Tambah Pertandingan Manual</h3>
                <form action="{{ route('pengelola.events.matches.store', $event->id) }}" method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    @csrf
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Nama Babak *</label>
                        <input type="text" name="round_name" required placeholder="Semifinal / Final / Grup A" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Urutan Babak *</label>
                        <input type="number" name="round_order" value="1" min="1" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Lapangan</label>
                        <select name="court_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                            @foreach($event->venue->courts as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Peserta / Tim A</label>
                        <select name="participant_a_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                            <option value="">-- TBD --</option>
                            @foreach($confirmedParticipants as $cp)
                                <option value="{{ $cp->id }}">{{ $cp->participant_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Peserta / Tim B</label>
                        <select name="participant_b_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                            <option value="">-- TBD --</option>
                            @foreach($confirmedParticipants as $cp)
                                <option value="{{ $cp->id }}">{{ $cp->participant_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Jadwal Tanding (WIB)</label>
                        <input type="datetime-local" name="scheduled_at" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    </div>
                    <div class="sm:col-span-3 flex justify-end">
                        <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-extrabold text-white hover:bg-emerald-700 transition">
                            + Simpan Pertandingan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Inline Score Entry List -->
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-4">
            <h3 class="text-sm font-extrabold text-ink-900">🏆 Daftar Pertandingan &amp; Input Skor Real-Time</h3>

            @if($event->matches->isEmpty())
                <p class="py-8 text-center text-xs text-slate-400 italic">Belum ada jadwal pertandingan.</p>
            @else
                <div class="space-y-3">
                    @foreach($event->matches as $m)
                        <form action="{{ route('pengelola.events.matches.update', $m->id) }}" method="POST"
                            class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                            @csrf @method('PATCH')
                            <div class="space-y-1">
                                <span class="rounded-md bg-ink-900 px-2 py-0.5 text-[10px] font-bold text-white">{{ $m->round_name }} · #{{ $m->match_number }}</span>
                                <p class="text-xs font-extrabold text-ink-900 pt-1">
                                    {{ $m->participantA?->participant_name ?? 'TBD' }} <span class="text-slate-400 mx-1">vs</span> {{ $m->participantB?->participant_name ?? 'TBD' }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    🏟️ {{ $m->court?->name ?? '-' }} · 📅 {{ $m->scheduled_at ? $m->scheduled_at->setTimezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB' : 'Jadwal menyusul' }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <input type="number" name="score_a" value="{{ $m->score_a }}" min="0" placeholder="Skor A" class="w-20 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-mono text-center">
                                <span class="font-bold text-slate-400">:</span>
                                <input type="number" name="score_b" value="{{ $m->score_b }}" min="0" placeholder="Skor B" class="w-20 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-mono text-center">
                                <input type="text" name="score_detail" value="{{ $m->score_detail }}" placeholder="Detail set (opsional)" class="w-36 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                                <select name="status" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold">
                                    @foreach(['SCHEDULED', 'LIVE', 'FINISHED', 'WALKOVER', 'POSTPONED'] as $st)
                                        <option value="{{ $st }}" {{ $m->status === $st ? 'selected' : '' }}>{{ $st }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 transition">
                                    Simpan Skor
                                </button>
                            </div>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
