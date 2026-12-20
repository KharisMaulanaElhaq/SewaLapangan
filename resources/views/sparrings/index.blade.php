@extends('layouts.app')

@section('title', 'Cari Lawan & Sparring (Open Match)')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-8 pb-16">
    <!-- Hero Header -->
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-ink-900 via-ink-800 to-emerald-950 p-6 sm:p-10 text-white shadow-soft-xl">
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-3 max-w-2xl">
                <span class="inline-flex items-center gap-2 rounded-full bg-emerald-500/20 border border-emerald-400/30 px-3 py-1 text-xs font-bold text-emerald-300">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    Bursa Sparring & Open Play Terverifikasi
                </span>
                <h1 class="text-2xl sm:text-4xl font-black tracking-tight leading-tight">
                    Cari Lawan Tanding & <span class="text-emerald-400">Main Bareng</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                    Seluruh undangan sparring di sini terikat langsung dengan jadwal booking lapangan berstatus <strong class="text-white">CONFIRMED</strong>. Gabung pertandingan sesuai cabang olahraga, kota, dan level kemampuan Anda.
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                @auth
                    <a href="{{ route('my.bookings', ['status' => 'CONFIRMED']) }}"
                        class="inline-flex items-center gap-2 rounded-2xl bg-gradient-to-r from-emerald-500 to-teal-500 px-5 py-3 text-xs sm:text-sm font-bold text-white shadow-lg shadow-emerald-600/30 hover:from-emerald-600 hover:to-teal-600 transition min-h-[44px]">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                        <span>Buka Sparring dari Booking Saya</span>
                    </a>
                @else
                    <a href="{{ route('login') }}"
                        class="inline-flex items-center gap-2 rounded-2xl bg-gradient-to-r from-emerald-500 to-teal-500 px-5 py-3 text-xs sm:text-sm font-bold text-white shadow-lg shadow-emerald-600/30 hover:from-emerald-600 hover:to-teal-600 transition min-h-[44px]">
                        <span>Masuk untuk Buka / Gabung Sparring</span>
                    </a>
                @endauth
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('sparrings.index') }}" class="rounded-3xl border border-slate-200/90 bg-white p-5 shadow-soft-sm space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3.5 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">Cari Judul / Venue</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Contoh: Sparring Futsal, Champions..."
                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:border-emerald-500 focus:outline-none min-h-[44px]">
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">Kota</label>
                <select name="city" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs text-slate-800 focus:border-emerald-500 focus:outline-none min-h-[44px]">
                    <option value="">Semua Kota</option>
                    @foreach($cities as $city)
                        <option value="{{ $city }}" {{ request('city') === $city ? 'selected' : '' }}>{{ $city }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">Cabang Olahraga</label>
                <select name="sport_type" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs text-slate-800 focus:border-emerald-500 focus:outline-none min-h-[44px]">
                    <option value="">Semua Cabor</option>
                    <option value="futsal" {{ request('sport_type') === 'futsal' ? 'selected' : '' }}>Futsal</option>
                    <option value="badminton" {{ request('sport_type') === 'badminton' ? 'selected' : '' }}>Badminton</option>
                    <option value="basketball" {{ request('sport_type') === 'basketball' ? 'selected' : '' }}>Basketball</option>
                    <option value="mini_soccer" {{ request('sport_type') === 'mini_soccer' ? 'selected' : '' }}>Mini Soccer</option>
                    <option value="tennis" {{ request('sport_type') === 'tennis' ? 'selected' : '' }}>Tennis</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">Skill Level</label>
                <select name="skill_level" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs text-slate-800 focus:border-emerald-500 focus:outline-none min-h-[44px]">
                    <option value="">Semua Level</option>
                    <option value="all" {{ request('skill_level') === 'all' ? 'selected' : '' }}>Terbuka (All)</option>
                    <option value="beginner" {{ request('skill_level') === 'beginner' ? 'selected' : '' }}>Beginner</option>
                    <option value="intermediate" {{ request('skill_level') === 'intermediate' ? 'selected' : '' }}>Intermediate</option>
                    <option value="advanced" {{ request('skill_level') === 'advanced' ? 'selected' : '' }}>Advanced</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">Tipe Main</label>
                <select name="match_type" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs text-slate-800 focus:border-emerald-500 focus:outline-none min-h-[44px]">
                    <option value="">Semua Tipe</option>
                    <option value="sparring_team" {{ request('match_type') === 'sparring_team' ? 'selected' : '' }}>Sparring Tim</option>
                    <option value="open_play" {{ request('match_type') === 'open_play' ? 'selected' : '' }}>Open Play</option>
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <div class="flex items-center gap-2 text-xs">
                <span class="font-bold text-slate-500">Status:</span>
                @foreach(['OPEN' => 'Terbuka', 'FULL' => 'Penuh', 'ALL' => 'Semua'] as $val => $label)
                    <a href="{{ route('sparrings.index', array_merge(request()->except('page'), ['status' => $val])) }}"
                        class="rounded-xl px-3 py-1.5 font-bold border transition {{ $statusFilter === $val ? 'bg-ink-900 text-white border-ink-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                @if(request()->hasAny(['q', 'city', 'sport_type', 'skill_level', 'match_type', 'status']))
                    <a href="{{ route('sparrings.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50 min-h-[40px] inline-flex items-center">
                        Reset
                    </a>
                @endif
                <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white hover:bg-emerald-700 transition shadow-sm min-h-[40px]">
                    Terapkan Filter
                </button>
            </div>
        </div>
    </form>

    @auth
        @if($myHostedSparrings->isNotEmpty() || $myJoinedSparrings->isNotEmpty())
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                @if($myHostedSparrings->isNotEmpty())
                    <div class="rounded-3xl border border-emerald-200/80 bg-emerald-50/50 p-5 space-y-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-black text-ink-900">Undangan Sparring Saya (Host)</h2>
                            <span class="rounded-full bg-emerald-600 px-2.5 py-0.5 text-[10px] font-bold text-white">{{ $myHostedSparrings->count() }}</span>
                        </div>
                        <div class="space-y-2">
                            @foreach($myHostedSparrings as $mine)
                                <a href="{{ route('sparrings.show', $mine->id) }}" class="flex items-center justify-between rounded-2xl bg-white border border-slate-200/80 px-4 py-3 hover:border-emerald-400 transition">
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-ink-900 truncate">{{ $mine->title }}</p>
                                        <p class="text-[11px] text-slate-500">{{ $mine->filled_slots }}/{{ $mine->needed_slots }} slot · Status: <strong>{{ $mine->status }}</strong></p>
                                    </div>
                                    <div class="flex items-center gap-2 flex-shrink-0">
                                        @if($mine->pendingParticipants->count() > 0)
                                            <span class="rounded-full bg-amber-100 border border-amber-300 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                                                {{ $mine->pendingParticipants->count() }} Menunggu
                                            </span>
                                        @endif
                                        <span class="text-xs font-bold text-emerald-700">Kelola &rarr;</span>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($myJoinedSparrings->isNotEmpty())
                    <div class="rounded-3xl border border-slate-200/90 bg-white p-5 space-y-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-black text-ink-900">Pengajuan Join Saya</h2>
                            <span class="rounded-full bg-ink-900 px-2.5 py-0.5 text-[10px] font-bold text-white">{{ $myJoinedSparrings->count() }}</span>
                        </div>
                        <div class="space-y-2">
                            @foreach($myJoinedSparrings as $joined)
                                @if($joined->sparringPost)
                                    <a href="{{ route('sparrings.show', $joined->sparringPost->id) }}" class="flex items-center justify-between rounded-2xl bg-slate-50 border border-slate-200/80 px-4 py-3 hover:border-emerald-400 transition">
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-ink-900 truncate">{{ $joined->sparringPost->title }}</p>
                                            <p class="text-[11px] text-slate-500">{{ $joined->sparringPost->booking?->court?->venue?->name }}</p>
                                        </div>
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold border
                                            {{ $joined->isAccepted() ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : '' }}
                                            {{ $joined->isPending() ? 'bg-amber-50 text-amber-700 border-amber-200' : '' }}
                                            {{ $joined->isRejected() || $joined->isCancelled() ? 'bg-rose-50 text-rose-700 border-rose-200' : '' }}">
                                            {{ $joined->status }}
                                        </span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    @endauth

    <!-- Sparring Catalog Grid -->
    @if($sparrings->isEmpty())
        <x-ui.empty-state
            title="Belum ada undangan sparring yang sesuai"
            description="Coba ubah filter pencarian Anda, atau buka undangan sparring baru dari booking lapangan Anda yang sudah terkonfirmasi."
            actionText="Cari Lapangan untuk Booking"
            :actionHref="route('home')">
            <x-slot:icon>
                <svg class="h-7 w-7 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
            </x-slot:icon>
        </x-ui.empty-state>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($sparrings as $post)
                @php
                    $slots = $post->booking?->bookingSlots?->sortBy('slot_start')->values() ?? collect();
                    $firstSlot = $slots->first();
                    $lastSlot = $slots->last();
                    $progress = $post->needed_slots > 0 ? min(100, round(($post->filled_slots / $post->needed_slots) * 100)) : 100;
                @endphp
                <div class="flex flex-col justify-between rounded-3xl border border-slate-200/90 bg-white p-5 shadow-soft-sm hover:shadow-soft-lg hover:border-emerald-300/80 transition-all duration-300">
                    <div class="space-y-3.5">
                        <!-- Badges -->
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="rounded-full bg-ink-900 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white">
                                    {{ str_replace('_', ' ', $post->booking?->court?->sport_type ?? 'olahraga') }}
                                </span>
                                <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">
                                    {{ $post->match_type_label }}
                                </span>
                                <span class="rounded-full bg-slate-100 border border-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-slate-700">
                                    {{ $post->skill_level_label }}
                                </span>
                            </div>

                            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-black border
                                {{ $post->isOpen() ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : '' }}
                                {{ $post->isFull() ? 'bg-amber-50 text-amber-800 border-amber-300' : '' }}
                                {{ $post->isClosed() || $post->isCancelled() ? 'bg-rose-50 text-rose-700 border-rose-300' : '' }}">
                                {{ $post->status }}
                            </span>
                        </div>

                        <!-- Title & Venue -->
                        <div>
                            <h3 class="text-base font-black text-ink-900 leading-snug line-clamp-2">{{ $post->title }}</h3>
                            <p class="text-xs font-semibold text-slate-600 mt-1">
                                {{ $post->booking?->court?->venue?->name }} — {{ $post->booking?->court?->name }}
                            </p>
                            <p class="text-[11px] text-slate-400">{{ $post->booking?->court?->venue?->city }}</p>
                        </div>

                        <!-- Schedule & Host -->
                        <div class="rounded-2xl bg-slate-50 border border-slate-200/70 p-3 space-y-1.5 text-xs">
                            @if($firstSlot && $lastSlot)
                                <div class="flex items-center gap-2 text-slate-700 font-semibold font-mono">
                                    <svg class="h-4 w-4 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span>{{ \Carbon\Carbon::parse($firstSlot->slot_start)->setTimezone('Asia/Jakarta')->isoFormat('D MMM Y, HH:mm') }} - {{ \Carbon\Carbon::parse($lastSlot->slot_end)->setTimezone('Asia/Jakarta')->format('H:i') }} WIB</span>
                                </div>
                            @endif
                            <div class="flex items-center gap-2 text-slate-500">
                                <svg class="h-4 w-4 text-slate-400 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                                <span>Host: <strong class="text-slate-700">{{ $post->host?->name }}</strong></span>
                            </div>
                        </div>

                        <!-- Quota Progress -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-500 font-semibold">Kuota Terisi</span>
                                <span class="font-mono font-black text-ink-900">{{ $post->filled_slots }} / {{ $post->needed_slots }} slot</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full {{ $post->isFull() ? 'bg-amber-500' : 'bg-emerald-500' }}" style="width: {{ $progress }}%"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer & CTA -->
                    <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Patungan / Slot</span>
                            <span class="font-mono text-sm font-black text-emerald-600">
                                {{ $post->cost_per_slot > 0 ? 'Rp '.number_format($post->cost_per_slot, 0, ',', '.') : 'Gratis' }}
                            </span>
                        </div>
                        <a href="{{ route('sparrings.show', $post->id) }}"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-ink-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-700 transition min-h-[42px]">
                            <span>{{ Auth::id() === $post->host_user_id ? 'Kelola Match' : 'Detail & Gabung' }}</span>
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                            </svg>
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="pt-4">
            {{ $sparrings->links() }}
        </div>
    @endif
</div>
@endsection
