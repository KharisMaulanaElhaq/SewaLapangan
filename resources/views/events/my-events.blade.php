@extends('layouts.app')

@section('title', 'Event Saya — SportVenue')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <span class="rounded-md bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold uppercase text-emerald-800">Peserta Event</span>
            <h1 class="text-2xl font-black text-ink-900 mt-1">Riwayat &amp; Tiket Event Saya</h1>
            <p class="text-xs text-slate-500 mt-0.5">Pantau pendaftaran turnamen, status pembayaran Midtrans, serta transparansi status refund.</p>
        </div>
        <a href="{{ route('events.index') }}" class="inline-flex items-center gap-1.5 rounded-xl bg-ink-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-700 transition">
            🔍 Jelajahi Event Lainnya
        </a>
    </div>

    @if($registrations->isEmpty())
        <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-12 text-center space-y-3">
            <div class="text-4xl">🏆</div>
            <h3 class="text-base font-extrabold text-slate-900">Anda belum mendaftar ke event apa pun</h3>
            <p class="text-xs text-slate-500">Temukan turnamen seru di lapangan sekitar Anda dan daftarkan diri atau tim Anda!</p>
            <a href="{{ route('events.index') }}" class="inline-block rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-700 transition">
                Lihat Daftar Event
            </a>
        </div>
    @else
        <div class="space-y-4">
            @foreach($registrations as $reg)
                @php
                    $badge = match($reg->status) {
                        'CONFIRMED' => 'bg-emerald-100 text-emerald-800',
                        'PENDING_PAYMENT' => 'bg-amber-100 text-amber-800',
                        'CANCELLED' => 'bg-rose-100 text-rose-800',
                        'EXPIRED' => 'bg-slate-200 text-slate-700',
                        default => 'bg-slate-100 text-slate-700',
                    };
                @endphp
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft-xs flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold {{ $badge }}">{{ $reg->status }}</span>
                            <span class="font-mono text-xs font-bold text-slate-500">{{ $reg->registration_code }}</span>
                            <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase text-slate-600">{{ $reg->event->sport_type }}</span>
                        </div>
                        <h3 class="text-base font-extrabold text-ink-900">
                            <a href="{{ route('events.show', $reg->event->slug) }}" class="hover:text-emerald-700 transition">{{ $reg->event->title }}</a>
                        </h3>
                        <p class="text-xs text-slate-600">
                            Peserta/Tim: <strong>{{ $reg->participant_name }}</strong>
                            @if($reg->members->isNotEmpty())
                                ({{ $reg->members->count() }} anggota skuad)
                            @endif
                            · 📍 {{ $reg->event->venue->name }}
                        </p>
                        <p class="text-xs text-slate-500">
                            📅 {{ $reg->event->start_at->setTimezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                            · Biaya: <strong class="text-ink-900">{{ (float)$reg->fee_amount <= 0 ? 'GRATIS' : 'Rp ' . number_format($reg->fee_amount, 0, ',', '.') }}</strong>
                        </p>

                        <!-- Refund Status Box -->
                        @if($reg->status === 'CANCELLED' && (float)$reg->refund_amount > 0)
                            <div class="mt-2 inline-flex flex-wrap items-center gap-2 rounded-xl px-3 py-2 text-xs {{ $reg->refund_status === 'REFUNDED' ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-amber-50 border border-amber-200 text-amber-800' }}">
                                <span class="font-bold">
                                    {{ $reg->refund_status === 'REFUNDED' ? '✅ Refund Selesai Ditransfer:' : '⏳ Menunggu Transfer Refund:' }}
                                </span>
                                <span class="font-mono font-black">Rp {{ number_format($reg->refund_amount, 0, ',', '.') }}</span>
                                @if($reg->refund_reference)
                                    <span class="text-[11px]">(Ref: {{ $reg->refund_reference }})</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('events.show', $reg->event->slug) }}" class="rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition">
                            Detail Event
                        </a>

                        @if($reg->status === 'PENDING_PAYMENT')
                            <a href="{{ route('event.registrations.checkout', $reg->id) }}" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-extrabold text-white hover:bg-emerald-700 transition">
                                💳 Bayar Sekarang
                            </a>
                        @endif

                        @if(in_array($reg->status, ['PENDING_PAYMENT', 'CONFIRMED']) && !in_array($reg->event->status, ['ONGOING', 'COMPLETED']))
                            <form action="{{ route('event.registrations.cancel', $reg->id) }}" method="POST"
                                onsubmit="return confirm('Yakin ingin membatalkan pendaftaran event ini? {{ !$reg->event->is_free && $reg->status === 'CONFIRMED' ? 'Sistem akan otomatis menghitung hak refund sesuai kebijakan snapshot (' . $reg->cancel_refund_percent_snapshot . '% bila >= ' . $reg->cancel_free_hours_snapshot . ' jam sebelum event).' : '' }}')">
                                @csrf
                                <button type="submit" class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100 transition">
                                    Batalkan
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
