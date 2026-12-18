@extends('layouts.app')

@section('title', 'Event & Turnamen Olahraga')

@section('content')
<!-- Dark Luxury Hero Section (matching Home aesthetic) -->
<section class="relative overflow-hidden bg-ink-950 text-white">
    <div class="absolute inset-0 bg-gradient-to-br from-emerald-950/60 via-ink-950 to-ink-900 pointer-events-none"></div>
    <div class="relative mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16">
        <div class="max-w-3xl">
            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-xs font-bold text-emerald-300">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                Turnamen, Liga &amp; Kompetisi Terverifikasi
            </span>
            <h1 class="mt-4 text-3xl sm:text-5xl font-black tracking-tight leading-tight">
                Ikuti Event &amp; Turnamen.<br>
                <span class="text-emerald-400">Raih Gelar Juara.</span>
            </h1>
            <p class="mt-3 text-sm sm:text-base text-slate-300 max-w-2xl">
                Temukan turnamen futsal, badminton, basket, hingga fun match di venue terbaik. Daftar sebagai individu maupun tim, pantau peserta, jadwal tanding, dan papan skor secara transparan.
            </p>
        </div>

        <!-- Search & Filter Bar -->
        <form action="{{ route('events.index') }}" method="GET" class="mt-8 rounded-2xl border border-white/10 bg-white/5 backdrop-blur-xl p-4 shadow-soft-xl space-y-4">
            <!-- Status Pills (Dibuka / Berjalan / Selesai) -->
            <div class="flex flex-wrap items-center gap-2">
                @php
                    $currentStatus = strtoupper((string) request('status', ''));
                    $pills = [
                        '' => 'Semua Status',
                        'OPEN' => '🟢 Pendaftaran Dibuka',
                        'ONGOING' => '🔥 Sedang Berjalan',
                        'COMPLETED' => '🏁 Selesai',
                    ];
                @endphp
                @foreach($pills as $val => $label)
                    <a href="{{ route('events.index', array_filter(array_merge(request()->except('page'), ['status' => $val ?: null]))) }}"
                        class="rounded-xl px-3.5 py-1.5 text-xs font-bold transition {{ $currentStatus === $val ? 'bg-emerald-500 text-white shadow-sm' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            @if(request('status'))
                <input type="hidden" name="status" value="{{ request('status') }}">
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Cari Event / Venue</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama event, venue, kota..."
                        class="w-full rounded-xl border border-white/15 bg-ink-900/90 px-3.5 py-2.5 text-xs text-white placeholder-slate-400 focus:border-emerald-400 focus:ring-emerald-400">
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Kategori Olahraga</label>
                    <select name="sport" class="w-full rounded-xl border border-white/15 bg-ink-900/90 px-3 py-2.5 text-xs text-white focus:border-emerald-400 focus:ring-emerald-400">
                        <option value="">Semua Olahraga</option>
                        @foreach(['futsal', 'badminton', 'basketball', 'tennis', 'mini_soccer', 'volleyball'] as $sp)
                            <option value="{{ $sp }}" {{ request('sport') === $sp ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $sp)) }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Tipe Peserta</label>
                    <select name="participant_type" class="w-full rounded-xl border border-white/15 bg-ink-900/90 px-3 py-2.5 text-xs text-white focus:border-emerald-400 focus:ring-emerald-400">
                        <option value="">Perorangan &amp; Tim</option>
                        <option value="team" {{ request('participant_type') === 'team' ? 'selected' : '' }}>Tim / Beregu</option>
                        <option value="individual" {{ request('participant_type') === 'individual' ? 'selected' : '' }}>Perorangan</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Biaya Pendaftaran</label>
                    <select name="pricing" class="w-full rounded-xl border border-white/15 bg-ink-900/90 px-3 py-2.5 text-xs text-white focus:border-emerald-400 focus:ring-emerald-400">
                        <option value="">Gratis &amp; Berbayar</option>
                        <option value="free" {{ request('pricing') === 'free' ? 'selected' : '' }}>Gratis</option>
                        <option value="paid" {{ request('pricing') === 'paid' ? 'selected' : '' }}>Berbayar</option>
                    </select>
                </div>

                <div class="flex items-end gap-2">
                    <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 px-4 py-2.5 text-xs font-extrabold text-white shadow-md hover:from-emerald-600 hover:to-teal-600 transition">
                        🔍 Cari Event
                    </button>
                    @if(request()->anyFilled(['q', 'status', 'sport', 'participant_type', 'pricing']))
                        <a href="{{ route('events.index') }}" class="rounded-xl border border-white/20 px-3 py-2.5 text-xs font-bold text-slate-300 hover:bg-white/10 transition" title="Reset Filter">↺</a>
                    @endif
                </div>
            </div>
        </form>
    </div>
</section>

<!-- Events Grid -->
<section class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
        <div>
            <h2 class="text-xl font-black text-ink-900">Daftar Event Tersedia</h2>
            <p class="text-xs text-slate-500 mt-0.5">Menampilkan {{ $events->total() }} event yang telah diverifikasi Admin Platform.</p>
        </div>

        @auth
            @if(Auth::user()->isPengelola() || Auth::user()->isAdmin())
                <a href="{{ route('pengelola.events.index') }}" class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-amber-600 transition">
                    <span>🏆 Kelola / Buat Event Venue Saya</span>
                </a>
            @endif
        @endauth
    </div>

    @if($events->isEmpty())
        <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-12 text-center">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-2xl">🏆</div>
            <h3 class="mt-4 text-base font-extrabold text-slate-900">Belum ada event ditemukan</h3>
            <p class="mt-1 text-xs text-slate-500">Coba ubah filter pencarian atau nantikan turnamen terbaru dari pengelola lapangan.</p>
            <a href="{{ route('events.index') }}" class="mt-4 inline-flex rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 transition">
                Lihat Semua Event
            </a>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($events as $event)
                @php
                    $quotaPercent = $event->max_participants > 0
                        ? min(100, round(($event->active_registrations_count / $event->max_participants) * 100))
                        : 0;
                    $statusBadge = match($event->status) {
                        'OPEN' => ['bg-emerald-500 text-white', 'Pendaftaran Dibuka'],
                        'ONGOING' => ['bg-rose-500 text-white', '● Sedang Berjalan'],
                        'REGISTRATION_CLOSED' => ['bg-amber-500 text-white', 'Pendaftaran Ditutup'],
                        'COMPLETED' => ['bg-slate-700 text-white', 'Selesai'],
                        default => ['bg-slate-500 text-white', $event->status_label],
                    };
                @endphp
                <article class="group flex flex-col overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-soft-sm hover:shadow-soft-lg transition-all duration-300">
                    <!-- Banner -->
                    <div class="relative h-44 w-full overflow-hidden bg-gradient-to-br from-ink-900 via-emerald-950 to-teal-900">
                        @if($event->banner_url)
                            <img src="{{ $event->banner_url }}" alt="{{ $event->title }}" class="h-full w-full object-cover group-hover:scale-105 transition-transform duration-500">
                            <div class="absolute inset-0 bg-gradient-to-t from-ink-950/80 via-transparent to-transparent"></div>
                        @else
                            <div class="flex h-full items-center justify-center text-white/15 text-6xl font-black tracking-tighter select-none">
                                {{ strtoupper($event->sport_type) }}
                            </div>
                        @endif

                        <!-- Top Badges -->
                        <div class="absolute top-3 left-3 right-3 flex items-center justify-between gap-2">
                            <span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold shadow-sm {{ $statusBadge[0] }}">
                                {{ $statusBadge[1] }}
                            </span>
                            <span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold shadow-sm {{ $event->is_free ? 'bg-teal-400 text-ink-950' : 'bg-gold-400 text-ink-950' }}">
                                {{ $event->is_free ? 'GRATIS' : 'Rp ' . number_format($event->registration_fee, 0, ',', '.') }}
                            </span>
                        </div>

                        <!-- Bottom Sport + Participant Type -->
                        <div class="absolute bottom-3 left-3 flex items-center gap-1.5">
                            <span class="rounded-lg bg-white/90 backdrop-blur px-2 py-0.5 text-[10px] font-extrabold uppercase text-ink-900">
                                {{ str_replace('_', ' ', $event->sport_type) }}
                            </span>
                            <span class="rounded-lg bg-ink-900/80 backdrop-blur px-2 py-0.5 text-[10px] font-bold text-emerald-300">
                                {{ $event->isTeamEvent() ? '👥 Tim' : '🏃 Perorangan' }}
                            </span>
                        </div>
                    </div>

                    <!-- Card Content -->
                    <div class="flex flex-1 flex-col p-5 space-y-4">
                        <div>
                            <h3 class="text-base font-extrabold text-ink-900 line-clamp-2 group-hover:text-emerald-700 transition">
                                {{ $event->title }}
                            </h3>
                            <p class="mt-1.5 text-xs text-slate-500 flex items-center gap-1">
                                <span>📍</span>
                                <span class="truncate">{{ $event->venue->name }} · {{ $event->venue->city }}</span>
                            </p>
                            <p class="mt-1 text-xs text-slate-500 flex items-center gap-1">
                                <span>📅</span>
                                <span>{{ $event->start_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                            </p>
                        </div>

                        <!-- Quota Progress -->
                        <div class="mt-auto space-y-1.5 pt-2 border-t border-slate-100">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="font-semibold text-slate-500">Kuota Peserta</span>
                                <span class="font-mono font-bold {{ $quotaPercent >= 100 ? 'text-rose-600' : 'text-emerald-700' }}">
                                    {{ $event->active_registrations_count }} / {{ $event->max_participants }} {{ $event->isTeamEvent() ? 'Tim' : 'Peserta' }}
                                </span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full {{ $quotaPercent >= 100 ? 'bg-rose-500' : 'bg-emerald-500' }}" style="width: {{ $quotaPercent }}%"></div>
                            </div>
                        </div>

                        <a href="{{ route('events.show', ['slug' => $event->slug, 'tab' => 'info']) }}"
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-ink-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-700 transition">
                            <span>Lihat Selengkapnya</span>
                            <span>→</span>
                        </a>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-8">
            {{ $events->links() }}
        </div>
    @endif
</section>
@endsection
