@extends('layouts.app')

@section('title', $event->title . ' — Event SportVenue')

@section('content')
@php
    $remainingQuota = max(0, $event->max_participants - $event->active_registrations_count);
    $canRegister = $event->status === 'OPEN'
        && $remainingQuota > 0
        && now()->lte($event->registration_close_at)
        && !$userRegistration;

    $statusBadge = match($event->status) {
        'OPEN' => ['bg-emerald-500/20 text-emerald-300 border-emerald-400/30', 'Pendaftaran Dibuka'],
        'ONGOING' => ['bg-rose-500/20 text-rose-300 border-rose-400/30', '● Sedang Berjalan'],
        'REGISTRATION_CLOSED' => ['bg-amber-500/20 text-amber-300 border-amber-400/30', 'Pendaftaran Ditutup'],
        'COMPLETED' => ['bg-slate-500/20 text-slate-300 border-slate-400/30', 'Selesai'],
        default => ['bg-slate-500/20 text-slate-300 border-slate-400/30', $event->status_label],
    };
@endphp

<div x-data="{
    registerModal: {{ $errors->any() ? 'true' : 'false' }},
    members: [
        @for($i = 0; $i < max(1, $event->min_team_members); $i++)
            { member_name: '{{ $i === 0 && Auth::check() ? addslashes(Auth::user()->name) : '' }}', member_phone: '{{ $i === 0 && Auth::check() ? addslashes(Auth::user()->phone ?? '') : '' }}', jersey_number: '{{ $i + 1 }}', role_in_team: '{{ $i === 0 ? 'captain' : 'player' }}' },
        @endfor
    ],
    addMember() {
        if (this.members.length < {{ $event->max_team_members }}) {
            this.members.push({ member_name: '', member_phone: '', jersey_number: '', role_in_team: 'player' });
        }
    },
    removeMember(idx) {
        if (this.members.length > {{ $event->min_team_members }}) {
            this.members.splice(idx, 1);
        }
    }
}">
    <!-- Event Header Banner (Jwara-inspired clean dark header) -->
    <section class="relative overflow-hidden bg-ink-950 text-white">
        @if($event->banner_url)
            <img src="{{ $event->banner_url }}" alt="{{ $event->title }}" class="absolute inset-0 h-full w-full object-cover opacity-20">
        @endif
        <div class="absolute inset-0 bg-gradient-to-r from-ink-950 via-ink-950/90 to-emerald-950/75"></div>

        <div class="relative mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
            <a href="{{ route('events.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-300 hover:text-emerald-400 transition mb-5">
                ← Kembali ke Daftar Event
            </a>

            <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
                <div class="space-y-3 max-w-3xl">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full border px-3 py-1 text-[11px] font-extrabold {{ $statusBadge[0] }}">
                            {{ $statusBadge[1] }}
                        </span>
                        <span class="rounded-full bg-white/10 px-3 py-1 text-[11px] font-bold uppercase text-slate-200">
                            {{ str_replace('_', ' ', $event->sport_type) }}
                        </span>
                        <span class="rounded-full bg-white/10 px-3 py-1 text-[11px] font-bold text-emerald-300">
                            {{ $event->isTeamEvent() ? "👥 Tim ({$event->min_team_members}-{$event->max_team_members} pemain)" : '🏃 Perorangan' }}
                        </span>
                        <span class="rounded-full px-3 py-1 text-[11px] font-extrabold {{ $event->is_free ? 'bg-teal-400 text-ink-950' : 'bg-gold-400 text-ink-950' }}">
                            {{ $event->is_free ? 'GRATIS' : 'Rp ' . number_format($event->registration_fee, 0, ',', '.') }}
                        </span>
                    </div>

                    <h1 class="text-2xl sm:text-4xl font-black tracking-tight">{{ $event->title }}</h1>

                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-slate-300">
                        <span>📍 <strong>{{ $event->venue->name }}</strong> ({{ $event->venue->city }})</span>
                        <span>📅 {{ $event->start_at->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} – {{ $event->end_at->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</span>
                        <span>🎟️ Kuota: <strong class="text-white">{{ $event->active_registrations_count }} / {{ $event->max_participants }}</strong></span>
                    </div>
                </div>

                <!-- Primary Registration CTA -->
                <div class="shrink-0">
                    @if($userRegistration)
                        <div class="rounded-2xl border border-emerald-400/30 bg-emerald-500/15 px-5 py-3 text-center space-y-1.5">
                            <p class="text-xs font-extrabold text-emerald-300">
                                {{ $userRegistration->status === 'CONFIRMED' ? '✓ Anda Sudah Terdaftar' : '⏳ Menunggu Pembayaran' }}
                            </p>
                            <p class="text-[11px] font-mono text-white">{{ $userRegistration->registration_code }}</p>
                            @if($userRegistration->status === 'PENDING_PAYMENT')
                                <a href="{{ route('event.registrations.checkout', $userRegistration->id) }}" class="mt-1 inline-block rounded-xl bg-amber-400 px-4 py-1.5 text-xs font-extrabold text-ink-950 hover:bg-amber-300 transition">
                                    Lanjutkan Pembayaran →
                                </a>
                            @else
                                <a href="{{ route('my.events') }}" class="mt-1 inline-block text-[11px] font-bold text-emerald-200 underline hover:text-white">
                                    Lihat di Event Saya
                                </a>
                            @endif
                        </div>
                    @elseif($canRegister)
                        @auth
                            <button type="button" @click="registerModal = true"
                                class="w-full sm:w-auto rounded-2xl bg-gradient-to-r from-emerald-500 to-teal-500 px-6 py-3.5 text-sm font-black text-white shadow-lg shadow-emerald-500/30 hover:from-emerald-600 hover:to-teal-600 transition active:scale-[0.98]">
                                Daftar Event Sekarang →
                            </button>
                        @else
                            <a href="{{ route('login') }}"
                                class="inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-emerald-500 to-teal-500 px-6 py-3.5 text-sm font-black text-white shadow-lg shadow-emerald-500/30 hover:from-emerald-600 hover:to-teal-600 transition">
                                🔐 Login untuk Mendaftar
                            </a>
                        @endauth
                    @else
                        <span class="inline-block rounded-2xl border border-white/15 bg-white/10 px-5 py-3 text-xs font-bold text-slate-300">
                            {{ $remainingQuota === 0 ? 'Kuota Penuh' : 'Pendaftaran Ditutup / Selesai' }}
                        </span>
                    @endif
                </div>
            </div>

            <!-- 4 Tab Navigation (Jwara.id style ?tab=info|participants|schedule|results) -->
            <div class="mt-8 flex items-center gap-2 overflow-x-auto border-t border-white/10 pt-4">
                @php
                    $tabs = [
                        'info' => '📋 Informasi',
                        'participants' => '👥 Peserta (' . $participants->count() . ')',
                        'schedule' => '📅 Jadwal (' . $matches->count() . ')',
                        'results' => '🏆 Hasil & Progres',
                    ];
                @endphp
                @foreach($tabs as $tabKey => $tabLabel)
                    <a href="{{ route('events.show', ['slug' => $event->slug, 'tab' => $tabKey]) }}"
                        class="shrink-0 rounded-xl px-4 py-2 text-xs font-extrabold transition {{ $activeTab === $tabKey ? 'bg-white text-ink-950 shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                        {{ $tabLabel }}
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Main Tab Content -->
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">

        <!-- TAB 1: INFORMASI -->
        @if($activeTab === 'info')
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 space-y-6">
                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-4">
                        <h2 class="text-lg font-black text-ink-900">Deskripsi Event</h2>
                        <div class="text-sm leading-relaxed text-slate-600 whitespace-pre-line">{{ $event->description }}</div>
                    </div>

                    @if($event->prize_info)
                        <div class="rounded-3xl border border-amber-200 bg-amber-50/70 p-6 space-y-2">
                            <h3 class="text-base font-extrabold text-amber-900">🏆 Hadiah &amp; Penghargaan</h3>
                            <div class="text-sm text-amber-900/90 whitespace-pre-line">{{ $event->prize_info }}</div>
                        </div>
                    @endif

                    @if($event->rules)
                        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-3">
                            <h3 class="text-base font-extrabold text-ink-900">📜 Peraturan &amp; Ketentuan</h3>
                            <div class="text-sm leading-relaxed text-slate-600 whitespace-pre-line">{{ $event->rules }}</div>
                        </div>
                    @endif

                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-3">
                        <h3 class="text-base font-extrabold text-ink-900">🏟️ Jadwal Pemakaian Lapangan (Terblokir untuk Event)</h3>
                        <p class="text-xs text-slate-500">Slot di bawah ini telah dikunci otomatis oleh sistem sehingga tidak dapat dibooking oleh penyewa reguler selama event berlangsung.</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                            @foreach($event->courtSchedules as $sched)
                                <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/50 p-3.5">
                                    <p class="text-xs font-extrabold text-emerald-900">{{ $sched->court?->name }}</p>
                                    @if($sched->session_label)
                                        <p class="text-[11px] font-semibold text-emerald-700">{{ $sched->session_label }}</p>
                                    @endif
                                    <p class="mt-1 text-xs font-mono text-slate-700">
                                        {{ $sched->start_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i') }} – {{ $sched->end_at->setTimezone('Asia/Jakarta')->format('H:i') }} WIB
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Sidebar Info -->
                <div class="space-y-5">
                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-4">
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-400">Ringkasan Teknis</h3>
                        <dl class="space-y-3 text-xs">
                            <div class="flex justify-between border-b border-slate-100 pb-2">
                                <dt class="text-slate-500">Format Kompetisi</dt>
                                <dd class="font-bold text-ink-900">{{ $event->format_label }}</dd>
                            </div>
                            <div class="flex justify-between border-b border-slate-100 pb-2">
                                <dt class="text-slate-500">Tipe Peserta</dt>
                                <dd class="font-bold text-ink-900">{{ $event->isTeamEvent() ? "Tim ({$event->min_team_members}-{$event->max_team_members} pemain)" : 'Perorangan' }}</dd>
                            </div>
                            <div class="flex justify-between border-b border-slate-100 pb-2">
                                <dt class="text-slate-500">Biaya Daftar</dt>
                                <dd class="font-bold text-emerald-700">{{ $event->is_free ? 'GRATIS' : 'Rp ' . number_format($event->registration_fee, 0, ',', '.') }}</dd>
                            </div>
                            <div class="flex justify-between border-b border-slate-100 pb-2">
                                <dt class="text-slate-500">Tutup Pendaftaran</dt>
                                <dd class="font-bold text-ink-900">{{ $event->registration_close_at->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Lokasi Venue</dt>
                                <dd class="font-bold text-ink-900 text-right">{{ $event->venue->name }}<br><span class="font-normal text-slate-500">{{ $event->venue->address }}</span></dd>
                            </div>
                        </dl>
                    </div>

                    @if(!$event->is_free)
                        <div class="rounded-3xl border border-teal-200 bg-teal-50/70 p-5 space-y-2">
                            <h4 class="text-xs font-black uppercase tracking-wider text-teal-900">🛡️ Kebijakan Pembatalan &amp; Refund</h4>
                            @if($event->is_refundable)
                                <p class="text-xs text-teal-900/80 leading-relaxed">
                                    Pembatalan pendaftaran minimal <strong>{{ $event->cancel_free_hours }} jam</strong> sebelum event dimulai berhak mendapatkan refund sebesar <strong>{{ $event->cancel_refund_percent }}%</strong> dari biaya pendaftaran.
                                </p>
                            @else
                                <p class="text-xs text-teal-900/80 leading-relaxed">
                                    Biaya pendaftaran tidak dapat dikembalikan jika peserta membatalkan sendiri.
                                </p>
                            @endif
                            <p class="text-[11px] font-semibold text-teal-800 pt-1">
                                ✓ Apabila event dibatalkan oleh penyelenggara, seluruh peserta terkonfirmasi otomatis berhak atas <strong>refund 100%</strong>.
                            </p>
                        </div>
                    @endif
                </div>
            </div>

        <!-- TAB 2: PESERTA -->
        @elseif($activeTab === 'participants')
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-4">
                    <div>
                        <h2 class="text-lg font-black text-ink-900">Daftar {{ $event->isTeamEvent() ? 'Tim' : 'Peserta' }} Terkonfirmasi</h2>
                        <p class="text-xs text-slate-500">{{ $participants->count() }} dari {{ $event->max_participants }} kuota telah terisi.</p>
                    </div>
                </div>

                @if($participants->isEmpty())
                    <p class="py-10 text-center text-xs text-slate-400 italic">Belum ada peserta yang terkonfirmasi. Jadilah pendaftar pertama!</p>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach($participants as $idx => $p)
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 space-y-2" x-data="{ openRoster: false }">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-600 text-xs font-black text-white">
                                            {{ $idx + 1 }}
                                        </span>
                                        <div>
                                            <p class="text-sm font-extrabold text-ink-900">{{ $p->participant_name }}</p>
                                            <p class="text-[11px] font-mono text-slate-500">{{ $p->registration_code }}</p>
                                        </div>
                                    </div>
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">CONFIRMED</span>
                                </div>

                                @if($event->isTeamEvent() && $p->members->isNotEmpty())
                                    <button type="button" @click="openRoster = !openRoster" class="text-[11px] font-bold text-emerald-700 hover:underline pt-1">
                                        <span x-text="openRoster ? '▲ Sembunyikan Skuad' : '▼ Lihat Skuad ({{ $p->members->count() }} pemain)'"></span>
                                    </button>
                                    <ul x-show="openRoster" x-cloak class="mt-2 space-y-1 border-t border-slate-200 pt-2 text-xs text-slate-600">
                                        @foreach($p->members as $m)
                                            <li class="flex items-center justify-between">
                                                <span>{{ $m->member_name }} @if($m->role_in_team === 'captain')<span class="text-[10px] font-bold text-amber-600">(Kapten)</span>@endif</span>
                                                @if($m->jersey_number)<span class="font-mono text-[11px] text-slate-400">#{{ $m->jersey_number }}</span>@endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

        <!-- TAB 3: JADWAL -->
        @elseif($activeTab === 'schedule')
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-5">
                <div class="border-b border-slate-100 pb-4">
                    <h2 class="text-lg font-black text-ink-900">Jadwal Pertandingan</h2>
                    <p class="text-xs text-slate-500">Agenda pertandingan yang telah dijadwalkan oleh panitia venue.</p>
                </div>

                @if($matches->isEmpty())
                    <p class="py-10 text-center text-xs text-slate-400 italic">Jadwal pertandingan belum dipublikasikan oleh pengelola event.</p>
                @else
                    <div class="space-y-3">
                        @foreach($matches as $match)
                            @php
                                $mBadge = match($match->status) {
                                    'LIVE' => 'bg-rose-100 text-rose-700',
                                    'FINISHED', 'WALKOVER' => 'bg-emerald-100 text-emerald-700',
                                    'POSTPONED' => 'bg-amber-100 text-amber-700',
                                    default => 'bg-slate-100 text-slate-700',
                                };
                            @endphp
                            <div class="rounded-2xl border border-slate-200 p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:border-emerald-300 transition">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-md bg-ink-900 px-2 py-0.5 text-[10px] font-bold text-white">{{ $match->round_name }}</span>
                                        <span class="rounded-md px-2 py-0.5 text-[10px] font-bold {{ $mBadge }}">{{ $match->status }}</span>
                                        <span class="text-[11px] text-slate-500">Match #{{ $match->match_number }}</span>
                                    </div>
                                    <p class="text-xs text-slate-500">
                                        📅 {{ $match->scheduled_at ? $match->scheduled_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB' : 'Waktu menyusul' }}
                                        · 🏟️ {{ $match->court?->name ?? 'Lapangan utama' }}
                                    </p>
                                </div>

                                <div class="flex items-center justify-center gap-3 md:min-w-[340px]">
                                    <span class="flex-1 text-right text-sm font-extrabold {{ $match->winner_id && $match->winner_id === $match->participant_a_id ? 'text-emerald-700' : 'text-ink-900' }}">
                                        {{ $match->participantA?->participant_name ?? 'TBD' }}
                                    </span>
                                    <span class="rounded-xl bg-slate-100 px-3 py-1 font-mono text-sm font-black text-ink-900">
                                        {{ $match->score_a !== null ? $match->score_a : '-' }} : {{ $match->score_b !== null ? $match->score_b : '-' }}
                                    </span>
                                    <span class="flex-1 text-left text-sm font-extrabold {{ $match->winner_id && $match->winner_id === $match->participant_b_id ? 'text-emerald-700' : 'text-ink-900' }}">
                                        {{ $match->participantB?->participant_name ?? 'TBD' }}
                                    </span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

        <!-- TAB 4: HASIL & PROGRES -->
        @elseif($activeTab === 'results')
            <div class="space-y-6">
                @if($standingsData['champion'])
                    <div class="rounded-3xl bg-gradient-to-r from-amber-500 via-yellow-500 to-amber-400 p-6 text-ink-950 shadow-soft-md flex items-center justify-between">
                        <div>
                            <p class="text-xs font-black uppercase tracking-wider">🏆 Juara Event</p>
                            <h2 class="text-2xl font-black mt-1">{{ $standingsData['champion']['participant_name'] }}</h2>
                        </div>
                        <span class="text-5xl">🥇</span>
                    </div>
                @endif

                <!-- Standings Table (for Round Robin / Group Knockout / or any scored matches) -->
                @if(!empty($standingsData['standings']))
                    <div class="rounded-3xl border border-slate-200 bg-white shadow-soft-xs overflow-hidden">
                        <div class="p-6 border-b border-slate-100">
                            <h2 class="text-lg font-black text-ink-900">📊 Klasemen &amp; Statistik Peserta</h2>
                            <p class="text-xs text-slate-500">Dihitung otomatis dari hasil pertandingan berstatus FINISHED (Menang: 3 poin, Seri: 1 poin).</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-400 border-b border-slate-100">
                                    <tr>
                                        <th class="px-5 py-3">#</th>
                                        <th class="px-5 py-3">Peserta / Tim</th>
                                        <th class="px-4 py-3 text-center">Main</th>
                                        <th class="px-4 py-3 text-center">M</th>
                                        <th class="px-4 py-3 text-center">S</th>
                                        <th class="px-4 py-3 text-center">K</th>
                                        <th class="px-4 py-3 text-center">Selisih</th>
                                        <th class="px-5 py-3 text-right">Poin</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($standingsData['standings'] as $rank => $row)
                                        <tr class="hover:bg-slate-50">
                                            <td class="px-5 py-3 font-mono font-bold text-slate-500">{{ $rank + 1 }}</td>
                                            <td class="px-5 py-3 font-extrabold text-ink-900">{{ $row['participant_name'] }}</td>
                                            <td class="px-4 py-3 text-center font-mono">{{ $row['played'] }}</td>
                                            <td class="px-4 py-3 text-center font-mono text-emerald-700 font-bold">{{ $row['won'] }}</td>
                                            <td class="px-4 py-3 text-center font-mono">{{ $row['drawn'] }}</td>
                                            <td class="px-4 py-3 text-center font-mono text-rose-600">{{ $row['lost'] }}</td>
                                            <td class="px-4 py-3 text-center font-mono">{{ $row['score_diff'] > 0 ? '+' . $row['score_diff'] : $row['score_diff'] }}</td>
                                            <td class="px-5 py-3 text-right font-mono text-sm font-black text-ink-900">{{ $row['points'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <!-- Round / Bracket Progression View -->
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs space-y-5">
                    <h2 class="text-lg font-black text-ink-900">🏅 Progres Babak &amp; Skor Pertandingan</h2>
                    @if($standingsData['rounds']->isEmpty())
                        <p class="py-8 text-center text-xs text-slate-400 italic">Belum ada hasil pertandingan yang tercatat.</p>
                    @else
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                            @foreach($standingsData['rounds'] as $round)
                                <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                                    <h3 class="text-xs font-black uppercase tracking-wider text-emerald-800 border-b border-slate-200 pb-2">
                                        {{ $round['round_name'] }}
                                    </h3>
                                    @foreach($round['matches'] as $rm)
                                        <div class="rounded-xl bg-white border border-slate-200 p-3 space-y-1.5 shadow-soft-xs">
                                            <div class="flex items-center justify-between text-[10px] text-slate-400">
                                                <span>Match #{{ $rm->match_number }}</span>
                                                <span class="font-bold {{ $rm->status === 'FINISHED' ? 'text-emerald-600' : 'text-amber-600' }}">{{ $rm->status }}</span>
                                            </div>
                                            <div class="flex items-center justify-between text-xs {{ $rm->winner_id === $rm->participant_a_id ? 'font-black text-emerald-700' : 'font-semibold text-slate-700' }}">
                                                <span>{{ $rm->participantA?->participant_name ?? 'TBD' }}</span>
                                                <span class="font-mono">{{ $rm->score_a ?? '-' }}</span>
                                            </div>
                                            <div class="flex items-center justify-between text-xs {{ $rm->winner_id === $rm->participant_b_id ? 'font-black text-emerald-700' : 'font-semibold text-slate-700' }}">
                                                <span>{{ $rm->participantB?->participant_name ?? 'TBD' }}</span>
                                                <span class="font-mono">{{ $rm->score_b ?? '-' }}</span>
                                            </div>
                                            @if($rm->score_detail)
                                                <p class="text-[10px] font-mono text-slate-400 pt-1 border-t border-slate-100">Set: {{ $rm->score_detail }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </section>

    <!-- Registration Modal (Authenticated Users) -->
    @auth
        <div x-show="registerModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-ink-950/70 backdrop-blur-sm p-4 overflow-y-auto">
            <div class="w-full max-w-xl rounded-3xl bg-white p-6 shadow-2xl space-y-5 my-8" @click.outside="registerModal = false">
                <div class="flex items-start justify-between border-b border-slate-100 pb-4">
                    <div>
                        <h3 class="text-lg font-black text-ink-900">Daftar Event: {{ $event->title }}</h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Tipe: <strong>{{ $event->isTeamEvent() ? "Tim ({$event->min_team_members}-{$event->max_team_members} pemain)" : 'Perorangan' }}</strong> ·
                            Biaya: <strong class="text-emerald-700">{{ $event->is_free ? 'GRATIS' : 'Rp ' . number_format($event->registration_fee, 0, ',', '.') }}</strong>
                        </p>
                    </div>
                    <button type="button" @click="registerModal = false" class="text-slate-400 hover:text-slate-700 font-bold">✕</button>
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

                <form action="{{ route('events.register', $event->id) }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            {{ $event->isTeamEvent() ? 'Nama Tim *' : 'Nama Lengkap Peserta *' }}
                        </label>
                        <input type="text" name="participant_name" required
                            value="{{ old('participant_name', $event->isTeamEvent() ? '' : Auth::user()->name) }}"
                            placeholder="{{ $event->isTeamEvent() ? 'Contoh: Garuda Futsal FC' : 'Nama peserta' }}"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:border-emerald-500 focus:ring-emerald-500">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">No. WhatsApp Aktif {{ $event->isTeamEvent() ? '(Kapten Tim)' : '' }} *</label>
                        <input type="text" name="contact_phone" required
                            value="{{ old('contact_phone', Auth::user()->phone) }}"
                            placeholder="0812xxxxxxxx"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:border-emerald-500 focus:ring-emerald-500">
                    </div>

                    @if($event->isTeamEvent())
                        <div class="space-y-2 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-extrabold text-ink-900">Daftar Anggota Skuad ({{ $event->min_team_members }}–{{ $event->max_team_members }} orang)</label>
                                <button type="button" @click="addMember()"
                                    x-show="members.length < {{ $event->max_team_members }}"
                                    class="rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-emerald-700">
                                    + Tambah Anggota
                                </button>
                            </div>

                            <template x-for="(member, index) in members" :key="index">
                                <div class="grid grid-cols-12 gap-2 items-center bg-white p-2 rounded-xl border border-slate-200">
                                    <div class="col-span-5">
                                        <input type="text" :name="`members[${index}][member_name]`" x-model="member.member_name" required placeholder="Nama pemain"
                                            class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs">
                                    </div>
                                    <div class="col-span-3">
                                        <input type="text" :name="`members[${index}][jersey_number]`" x-model="member.jersey_number" placeholder="No. Punggung"
                                            class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs">
                                    </div>
                                    <div class="col-span-3">
                                        <select :name="`members[${index}][role_in_team]`" x-model="member.role_in_team"
                                            class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs">
                                            <option value="captain">Kapten</option>
                                            <option value="player">Pemain</option>
                                            <option value="official">Ofisial</option>
                                        </select>
                                    </div>
                                    <div class="col-span-1 text-right">
                                        <button type="button" @click="removeMember(index)" x-show="members.length > {{ $event->min_team_members }}"
                                            class="text-rose-500 hover:text-rose-700 font-bold text-xs">✕</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Tambahan (Opsional)</label>
                        <textarea name="notes" rows="2" placeholder="Catatan untuk panitia..."
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs focus:border-emerald-500 focus:ring-emerald-500">{{ old('notes') }}</textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="registerModal = false" class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50">Batal</button>
                        <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-extrabold text-white shadow-sm hover:bg-emerald-700 transition">
                            {{ $event->is_free ? 'Konfirmasi Pendaftaran (Gratis)' : 'Daftar & Lanjut Bayar' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endauth
</div>
@endsection
