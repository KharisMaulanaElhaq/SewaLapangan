@extends('layouts.app')

@section('title', $sparring->title.' — Detail Sparring')

@section('content')
@php
    $progress = $sparring->needed_slots > 0 ? min(100, round(($sparring->filled_slots / $sparring->needed_slots) * 100)) : 100;
@endphp
<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6 pb-16">
    <!-- Breadcrumb -->
    <div class="flex items-center gap-2 text-xs font-semibold text-slate-500">
        <a href="{{ route('sparrings.index') }}" class="hover:text-emerald-600 transition">&larr; Kembali ke Cari Lawan / Sparring</a>
        <span>/</span>
        <span class="text-slate-700 truncate">{{ $sparring->title }}</span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column: Info & Accepted Participants -->
        <div class="lg:col-span-2 space-y-6">
            <div class="rounded-3xl border border-slate-200/90 bg-white p-6 sm:p-8 shadow-soft-sm space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-ink-900 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-white">
                            {{ str_replace('_', ' ', $sparring->booking?->court?->sport_type ?? 'olahraga') }}
                        </span>
                        <span class="rounded-full bg-emerald-50 border border-emerald-200 px-3 py-1 text-[11px] font-bold text-emerald-700">
                            {{ $sparring->match_type_label }}
                        </span>
                        <span class="rounded-full bg-slate-100 border border-slate-200 px-3 py-1 text-[11px] font-bold text-slate-700">
                            Level: {{ $sparring->skill_level_label }}
                        </span>
                    </div>

                    <span class="rounded-full px-3.5 py-1 text-xs font-black border
                        {{ $sparring->isOpen() ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : '' }}
                        {{ $sparring->isFull() ? 'bg-amber-50 text-amber-800 border-amber-300' : '' }}
                        {{ $sparring->isClosed() || $sparring->isCancelled() ? 'bg-rose-50 text-rose-700 border-rose-300' : '' }}">
                        {{ $sparring->status }}
                    </span>
                </div>

                <div>
                    <h1 class="text-2xl sm:text-3xl font-black text-ink-900 tracking-tight">{{ $sparring->title }}</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        Dibuka oleh Host <strong class="text-ink-900">{{ $sparring->host?->name }}</strong>
                        · Kode Booking: <span class="font-mono font-bold text-slate-700">{{ $sparring->booking?->code }}</span>
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-2xl bg-slate-50 border border-slate-200/80 p-4 text-xs">
                    <div class="space-y-1">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Venue & Lapangan</span>
                        <p class="font-black text-ink-900 text-sm">{{ $sparring->booking?->court?->venue?->name }}</p>
                        <p class="text-slate-600 font-semibold">{{ $sparring->booking?->court?->name }}</p>
                        <p class="text-slate-500">{{ $sparring->booking?->court?->venue?->address }}, {{ $sparring->booking?->court?->venue?->city }}</p>
                    </div>
                    <div class="space-y-1">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Jadwal Pertandingan</span>
                        @if($firstSlot && $lastSlot)
                            <p class="font-mono font-black text-emerald-700 text-sm">
                                {{ \Carbon\Carbon::parse($firstSlot->slot_start)->setTimezone('Asia/Jakarta')->isoFormat('dddd, D MMMM Y') }}
                            </p>
                            <p class="font-mono font-bold text-ink-900">
                                {{ \Carbon\Carbon::parse($firstSlot->slot_start)->setTimezone('Asia/Jakarta')->format('H:i') }} - {{ \Carbon\Carbon::parse($lastSlot->slot_end)->setTimezone('Asia/Jakarta')->format('H:i') }} WIB
                                ({{ $slots->count() }} jam)
                            </p>
                        @else
                            <p class="text-rose-600 font-bold">Jadwal booking induk telah dilepaskan/dibatalkan.</p>
                        @endif
                        <p class="text-slate-500 pt-1">
                            Patungan: <strong class="font-mono text-ink-900">{{ $sparring->cost_per_slot > 0 ? 'Rp '.number_format($sparring->cost_per_slot, 0, ',', '.').' / slot' : 'Gratis' }}</strong>
                        </p>
                    </div>
                </div>

                @if($sparring->description)
                    <div class="space-y-1.5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Catatan & Aturan Main</h2>
                        <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">{{ $sparring->description }}</p>
                    </div>
                @endif

                <!-- Quota Progress -->
                <div class="space-y-2 pt-2 border-t border-slate-100">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-600">Kuota Lawan / Pemain Terisi</span>
                        <span class="font-mono font-black text-ink-900">{{ $sparring->filled_slots }} / {{ $sparring->needed_slots }} slot (Sisa {{ $sparring->remainingSlots() }})</span>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full rounded-full {{ $sparring->isFull() ? 'bg-amber-500' : 'bg-emerald-500' }} transition-all" style="width: {{ $progress }}%"></div>
                    </div>
                </div>
            </div>

            <!-- Public Accepted Participants List -->
            <div class="rounded-3xl border border-slate-200/90 bg-white p-6 shadow-soft-sm space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-black text-ink-900">Peserta / Tim Diterima</h2>
                    <span class="rounded-full bg-emerald-50 border border-emerald-200 px-3 py-0.5 text-xs font-bold text-emerald-700">
                        {{ $sparring->acceptedParticipants->count() }} Terkonfirmasi
                    </span>
                </div>

                @if($sparring->acceptedParticipants->isEmpty())
                    <p class="text-xs text-slate-500 rounded-2xl bg-slate-50 border border-slate-200/70 p-4">
                        Belum ada peserta yang diterima. Jadilah yang pertama bergabung!
                    </p>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach($sparring->acceptedParticipants as $accepted)
                            <div class="py-3 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-9 w-9 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 font-black text-xs">
                                        {{ strtoupper(substr($accepted->participant_name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="text-sm font-bold text-ink-900">{{ $accepted->participant_name }}</p>
                                        <p class="text-[11px] text-slate-500">Akun: {{ $accepted->user?->name }}</p>
                                    </div>
                                </div>
                                <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">
                                    ACCEPTED
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Host Management Panel (Accept / Reject Participants & Close Manually) -->
            @if($isHost)
                <div class="rounded-3xl border-2 border-emerald-300/80 bg-white p-6 shadow-soft-md space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                        <div>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700 border border-emerald-200">
                                Panel Host
                            </span>
                            <h2 class="text-lg font-black text-ink-900 mt-1">Kelola Pendaftar Masuk</h2>
                            <p class="text-xs text-slate-500">Terima atau tolak permintaan bergabung secara atomik (otomatis FULL saat kuota terpenuhi).</p>
                        </div>

                        @if($sparring->isOpen() || $sparring->isFull())
                            <form method="POST" action="{{ route('sparrings.close', $sparring->id) }}"
                                onsubmit="return confirm('Tutup lowongan sparring ini secara manual?');">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100 transition min-h-[40px]">
                                    Tutup Lowongan Manual
                                </button>
                            </form>
                        @endif
                    </div>

                    @if($sparring->participants->isEmpty())
                        <div class="rounded-2xl bg-slate-50 border border-slate-200/70 p-5 text-center text-xs text-slate-500">
                            Belum ada pendaftar yang mengajukan bergabung ke undangan ini.
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach($sparring->participants as $p)
                                <div class="rounded-2xl border border-slate-200/90 bg-slate-50/70 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2">
                                            <p class="text-sm font-black text-ink-900">{{ $p->participant_name }}</p>
                                            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold border
                                                {{ $p->isPending() ? 'bg-amber-50 text-amber-800 border-amber-300' : '' }}
                                                {{ $p->isAccepted() ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : '' }}
                                                {{ $p->isRejected() || $p->isCancelled() ? 'bg-rose-50 text-rose-700 border-rose-300' : '' }}">
                                                {{ $p->status }}
                                            </span>
                                        </div>
                                        <p class="text-xs text-slate-600">
                                            Kontak WA: <span class="font-mono font-bold text-ink-900">{{ $p->contact_phone }}</span> · User: {{ $p->user?->name }}
                                        </p>
                                        @if($p->message)
                                            <p class="text-xs text-slate-500 italic">"{{ $p->message }}"</p>
                                        @endif
                                    </div>

                                    @if($p->isPending() && $sparring->isOpen())
                                        <div class="flex items-center gap-2 flex-shrink-0">
                                            <form method="POST" action="{{ route('sparrings.participants.decide', [$sparring->id, $p->id]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="ACCEPTED">
                                                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 transition shadow-sm min-h-[40px]">
                                                    Terima
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('sparrings.participants.decide', [$sparring->id, $p->id]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="REJECTED">
                                                <button type="submit" class="rounded-xl border border-rose-200 bg-white px-4 py-2 text-xs font-bold text-rose-600 hover:bg-rose-50 transition min-h-[40px]">
                                                    Tolak
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <!-- Right Column: Join Form / Status Card -->
        <div class="space-y-6">
            <div class="rounded-3xl border border-slate-200/90 bg-white p-6 shadow-soft-sm space-y-4 sticky top-24">
                <h2 class="text-base font-black text-ink-900">Status & Aksi Pertandingan</h2>

                @if($isHost)
                    <div class="rounded-2xl bg-emerald-50 border border-emerald-200 p-4 text-xs text-emerald-900 space-y-1.5">
                        <p class="font-bold">Anda adalah Host undangan ini.</p>
                        <p>Gunakan <strong>Panel Kelola Pendaftar</strong> di samping untuk menerima/menolak peserta atau menutup lowongan sparring.</p>
                    </div>
                    <a href="{{ route('my.bookings') }}" class="flex w-full items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition min-h-[44px]">
                        Lihat Booking Induk
                    </a>
                @elseif($myParticipation)
                    <div class="rounded-2xl p-4 text-xs border space-y-2
                        {{ $myParticipation->isAccepted() ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : '' }}
                        {{ $myParticipation->isPending() ? 'bg-amber-50 border-amber-200 text-amber-900' : '' }}
                        {{ $myParticipation->isRejected() || $myParticipation->isCancelled() ? 'bg-rose-50 border-rose-200 text-rose-900' : '' }}">
                        <p class="font-black text-sm">Status Pengajuan: {{ $myParticipation->status }}</p>
                        <p>Atas nama: <strong>{{ $myParticipation->participant_name }}</strong></p>
                        <p>Kontak terdaftar: <span class="font-mono">{{ $myParticipation->contact_phone }}</span></p>
                        @if($myParticipation->isPending())
                            <p class="pt-1">Permintaan Anda sedang ditinjau oleh Host. Cek berkala untuk konfirmasi.</p>
                        @elseif($myParticipation->isAccepted())
                            <p class="pt-1">Anda telah diterima! Silakan hadir sesuai jadwal pertandingan.</p>
                        @endif
                    </div>
                @elseif(! $sparring->isOpen())
                    <div class="rounded-2xl bg-slate-100 border border-slate-200 p-4 text-xs text-slate-700 space-y-1">
                        <p class="font-bold">Lowongan Tidak Tersedia ({{ $sparring->status }})</p>
                        <p>Undangan sparring ini sudah tidak menerima pendaftar baru.</p>
                    </div>
                @else
                    @guest
                        <div class="rounded-2xl bg-slate-50 border border-slate-200 p-4 text-xs text-slate-600 space-y-3">
                            <p>Silakan masuk ke akun SportVenue Anda untuk mengajukan bergabung pada pertandingan ini.</p>
                            <a href="{{ route('login') }}" class="flex w-full items-center justify-center rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2.5 text-xs font-bold text-white shadow-md hover:from-emerald-700 hover:to-teal-700 transition min-h-[44px]">
                                Masuk untuk Join Match
                            </a>
                        </div>
                    @else
                        <form method="POST" action="{{ route('sparrings.join', $sparring->id) }}" class="space-y-4">
                            @csrf
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Tim / Pemain</label>
                                <input type="text" name="participant_name" value="{{ old('participant_name', Auth::user()->name) }}" required
                                    placeholder="Contoh: Tim Garuda FC / Budi"
                                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:border-emerald-500 focus:outline-none min-h-[44px]">
                                @error('participant_name')
                                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor WhatsApp Aktif</label>
                                <input type="text" name="contact_phone" value="{{ old('contact_phone', Auth::user()->phone) }}" required
                                    placeholder="081234567890"
                                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs font-mono text-slate-800 focus:border-emerald-500 focus:outline-none min-h-[44px]">
                                @error('contact_phone')
                                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pesan Singkat untuk Host (Opsional)</label>
                                <textarea name="message" rows="3" placeholder="Contoh: Siap tanding 5v5, bawa jersey warna biru..."
                                    class="w-full rounded-xl border border-slate-200 p-3 text-xs text-slate-800 focus:border-emerald-500 focus:outline-none">{{ old('message') }}</textarea>
                                @error('message')
                                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                                @enderror
                            </div>

                            <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-3 text-xs font-bold text-white shadow-md shadow-emerald-600/25 hover:from-emerald-700 hover:to-teal-700 transition min-h-[44px]">
                                Ajukan Bergabung (Join Match)
                            </button>
                        </form>
                    @endguest
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
