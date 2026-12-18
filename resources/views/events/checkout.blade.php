@extends('layouts.app')

@section('title', 'Pembayaran Event — ' . $registration->registration_code)

@section('content')
<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8 space-y-6">
    <a href="{{ route('my.events') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-emerald-700">
        ← Kembali ke Event Saya
    </a>

    <div class="rounded-3xl border border-slate-200 bg-white p-6 sm:p-8 shadow-soft-md space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-5">
            <div>
                <span class="rounded-full bg-amber-100 px-3 py-1 text-[11px] font-extrabold text-amber-800">⏳ MENUNGGU PEMBAYARAN</span>
                <h1 class="mt-2 text-xl font-black text-ink-900">Checkout Pendaftaran Event</h1>
                <p class="text-xs font-mono text-slate-500 mt-0.5">Kode: {{ $registration->registration_code }}</p>
            </div>
            <div class="text-left sm:text-right">
                <p class="text-[11px] font-bold uppercase text-slate-400">Total Tagihan</p>
                <p class="text-2xl font-black font-mono text-emerald-700">Rp {{ number_format($registration->fee_amount, 0, ',', '.') }}</p>
            </div>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div class="rounded-2xl bg-slate-50 p-4">
                <dt class="text-slate-400 font-bold uppercase text-[10px]">Event</dt>
                <dd class="mt-1 font-extrabold text-ink-900">{{ $registration->event->title }}</dd>
                <dd class="text-slate-500">{{ $registration->event->venue->name }}</dd>
            </div>
            <div class="rounded-2xl bg-slate-50 p-4">
                <dt class="text-slate-400 font-bold uppercase text-[10px]">Peserta / Tim</dt>
                <dd class="mt-1 font-extrabold text-ink-900">{{ $registration->participant_name }}</dd>
                <dd class="text-slate-500">Batas bayar: {{ $registration->expires_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</dd>
            </div>
        </dl>

        @if($payment)
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-5 space-y-4">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-emerald-900">Order ID Midtrans</span>
                    <span class="font-mono font-bold text-emerald-700">{{ $payment->order_id }}</span>
                </div>

                <div class="flex flex-col sm:flex-row gap-3">
                    <button type="button" id="pay-event-btn"
                        class="flex-1 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-5 py-3 text-xs font-extrabold text-white shadow-md hover:from-emerald-700 hover:to-teal-700 transition">
                        💳 Bayar via Midtrans Snap
                    </button>

                    <!-- Sandbox Direct Simulator (matching Booking checkout convenience) -->
                    <form action="{{ route('event.registrations.simulate_pay', $registration->id) }}" method="POST" class="flex-1">
                        @csrf
                        <button type="submit"
                            class="w-full rounded-xl border border-indigo-300 bg-indigo-50 px-5 py-3 text-xs font-extrabold text-indigo-700 hover:bg-indigo-100 transition">
                            ⚡ Simulasi Lunas (Sandbox)
                        </button>
                    </form>
                </div>
            </div>

            @if($payment->snap_token && !str_starts_with($payment->snap_token, 'snap-evt-'))
                <script>
                    document.getElementById('pay-event-btn')?.addEventListener('click', function () {
                        if (window.snap) {
                            window.snap.pay(@js($payment->snap_token), {
                                onSuccess: function () { window.location.href = "{{ route('my.events') }}"; },
                                onPending: function () { window.location.href = "{{ route('my.events') }}"; },
                                onError: function () { alert('Pembayaran gagal, silakan coba kembali.'); }
                            });
                        }
                    });
                </script>
            @else
                <script>
                    document.getElementById('pay-event-btn')?.addEventListener('click', function () {
                        alert('Mode Sandbox Lokal aktif. Gunakan tombol "Simulasi Lunas (Sandbox)" untuk memicu webhook SHA-512 secara otomatis.');
                    });
                </script>
            @endif
        @endif
    </div>
</div>
@endsection
