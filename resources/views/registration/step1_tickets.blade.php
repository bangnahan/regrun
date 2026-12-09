@extends('layouts.app', ['title' => $event->title . ' - Pendaftaran Tiket'])

@section('content')
@php
    $regStatus = $event->getRegistrationStatus();
@endphp
<div x-data="{
    regStatus: '{{ $regStatus }}',
    quantities: {
        @foreach($categories as $cat)
            '{{ $cat->id }}': 0,
        @endforeach
    },
    prices: {
        @foreach($categories as $cat)
            '{{ $cat->id }}': {{ $cat->current_price }},
        @endforeach
    },
    quotas: {
        @foreach($categories as $cat)
            '{{ $cat->id }}': {{ $cat->remaining_quota }},
        @endforeach
    },
    changeQty(id, delta) {
        let current = this.quantities[id] || 0;
        let next = current + delta;
        if (next < 0) next = 0;
        if (next > this.quotas[id]) next = this.quotas[id];
        let otherTickets = this.totalTickets - current;
        if (otherTickets + next > {{ \App\Http\Controllers\RegistrationController::MAX_TICKETS_PER_ORDER }}) next = Math.max(0, {{ \App\Http\Controllers\RegistrationController::MAX_TICKETS_PER_ORDER }} - otherTickets);
        this.quantities[id] = next;
    },
    get totalTickets() {
        return Object.values(this.quantities).reduce((a, b) => a + Number(b), 0);
    },
    get totalPrice() {
        let sum = 0;
        for (let id in this.quantities) {
            sum += (this.quantities[id] * this.prices[id]);
        }
        return sum;
    },
    formatRupiah(num) {
        return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(num);
    },
    trackAddToCart() {
        if (typeof fbq === 'function' && this.totalTickets > 0) {
            fbq('track', 'AddToCart', {
                content_name: '{{ addslashes($event->title) }}',
                content_type: 'product',
                value: this.totalPrice,
                currency: 'IDR',
                num_items: this.totalTickets
            });
        }
    }
}">
    <!-- Event Banner & Header -->
    <div class="bg-gradient-to-br from-slate-900 via-slate-800 to-orange-950 text-white p-6 sm:p-8 rounded-2xl shadow-xl mb-8 border border-slate-700/50">
        @if($regStatus === 'upcoming')
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/40 text-amber-300 text-xs font-semibold mb-3">
                <span>⏳ SEGERA DIBUKA</span>
            </div>
        @elseif($regStatus === 'closed')
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-rose-500/20 border border-rose-400/40 text-rose-300 text-xs font-semibold mb-3">
                <span>🔒 PENDAFTARAN DITUTUP</span>
            </div>
        @else
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-orange-500/20 border border-orange-500/30 text-orange-300 text-xs font-semibold mb-3">
                <span>🔴 REGISTRASI RESMI DIBUKA</span>
            </div>
        @endif
        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight mb-2">{{ $event->title }}</h1>
        <p class="text-slate-300 text-sm mb-6 leading-relaxed max-w-2xl">{{ $event->description }}</p>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-4 border-t border-slate-700/60 text-xs">
            <div class="flex items-center gap-2 text-slate-200">
                <span class="text-base">📅</span>
                <div>
                    <div class="text-slate-400 font-medium">Tanggal Race</div>
                    <div class="font-bold">{{ $event->race_date ? $event->race_date->format('d F Y') : '-' }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2 text-slate-200">
                <span class="text-base">⏰</span>
                <div>
                    <div class="text-slate-400 font-medium">Flag-Off Lari</div>
                    <div class="font-bold">{{ substr($event->race_start_time, 0, 5) }} WIB</div>
                </div>
            </div>
            <div class="flex items-center gap-2 text-slate-200">
                <span class="text-base">📍</span>
                <div>
                    <div class="text-slate-400 font-medium">Lokasi Venue</div>
                    <div class="font-bold">{{ $event->venue_name }}</div>
                </div>
            </div>
        </div>
    </div>

    @if($regStatus === 'upcoming' && $event->registration_open_at)
        <!-- Upcoming Countdown Banner (No auto-refresh) -->
        <div x-data="{
            targetTs: {{ $event->registration_open_at->timestamp }} * 1000,
            days: '00',
            hours: '00',
            minutes: '00',
            seconds: '00',
            reachedZero: false,
            timer: null,
            init() {
                this.tick();
                this.timer = setInterval(() => this.tick(), 1000);
            },
            tick() {
                const diff = this.targetTs - Date.now();
                if (diff <= 0) {
                    this.days = '00';
                    this.hours = '00';
                    this.minutes = '00';
                    this.seconds = '00';
                    this.reachedZero = true;
                    if (this.timer) clearInterval(this.timer);
                    return;
                }
                const d = Math.floor(diff / (1000 * 60 * 60 * 24));
                const h = Math.floor((diff / (1000 * 60 * 60)) % 24);
                const m = Math.floor((diff / (1000 * 60)) % 60);
                const s = Math.floor((diff / 1000) % 60);
                this.days = String(d).padStart(2, '0');
                this.hours = String(h).padStart(2, '0');
                this.minutes = String(m).padStart(2, '0');
                this.seconds = String(s).padStart(2, '0');
            }
        }" class="mb-8 p-6 rounded-2xl bg-amber-50 border-2 border-amber-200 shadow-sm text-center space-y-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold mb-2">
                    <span>⏳</span>
                    <span>Pendaftaran Belum Dibuka</span>
                </div>
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">
                    Dibuka pada {{ $event->registration_open_at->format('d F Y, H:i') }} WIB
                </h2>
                @if($event->registration_close_at)
                    <p class="text-xs text-slate-600 mt-1">
                        Jadwal penutupan: <strong>{{ $event->registration_close_at->format('d F Y, H:i') }} WIB</strong>
                    </p>
                @endif
            </div>

            <div x-show="!reachedZero" class="flex items-center justify-center gap-2 sm:gap-3">
                <div class="bg-white border border-amber-200 rounded-xl px-3.5 py-2.5 min-w-[64px] shadow-xs">
                    <div class="text-xl sm:text-2xl font-black text-orange-600 font-mono" x-text="days">00</div>
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Hari</div>
                </div>
                <div class="bg-white border border-amber-200 rounded-xl px-3.5 py-2.5 min-w-[64px] shadow-xs">
                    <div class="text-xl sm:text-2xl font-black text-orange-600 font-mono" x-text="hours">00</div>
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Jam</div>
                </div>
                <div class="bg-white border border-amber-200 rounded-xl px-3.5 py-2.5 min-w-[64px] shadow-xs">
                    <div class="text-xl sm:text-2xl font-black text-orange-600 font-mono" x-text="minutes">00</div>
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Menit</div>
                </div>
                <div class="bg-white border border-amber-200 rounded-xl px-3.5 py-2.5 min-w-[64px] shadow-xs">
                    <div class="text-xl sm:text-2xl font-black text-orange-600 font-mono" x-text="seconds">00</div>
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Detik</div>
                </div>
            </div>

            <div x-show="reachedZero" x-cloak class="space-y-3 pt-2">
                <p class="text-sm font-bold text-emerald-700">
                    Waktu pendaftaran sudah tiba! Silakan muat ulang halaman untuk mulai memilih tiket.
                </p>
                <button type="button" onclick="window.location.reload()" class="px-5 py-2.5 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-bold text-xs shadow-md transition inline-flex items-center gap-2">
                    <span>🔄</span>
                    <span>Muat Ulang Halaman</span>
                </button>
            </div>
        </div>
    @elseif($regStatus === 'closed')
        <!-- Closed Banner -->
        <div class="mb-8 p-6 rounded-2xl bg-rose-50 border-2 border-rose-200 shadow-sm text-center space-y-2">
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-100 text-rose-800 text-xs font-bold">
                <span>🔒</span>
                <span>Pendaftaran Telah Ditutup</span>
            </div>
            <h2 class="text-lg font-extrabold text-slate-900">
                Pendaftaran untuk event ini sudah berakhir
            </h2>
            @if($event->registration_close_at)
                <p class="text-xs text-slate-600">
                    Pendaftaran ditutup pada <strong>{{ $event->registration_close_at->format('d F Y, H:i') }} WIB</strong>.
                </p>
            @endif
        </div>
    @endif

    <!-- Stepper Navigation -->
    <div class="flex items-center justify-between mb-8 max-w-xl mx-auto text-xs font-semibold">
        <div class="flex items-center gap-2 text-orange-600">
            <span class="w-7 h-7 rounded-full bg-orange-600 text-white flex items-center justify-center font-bold">1</span>
            <span>Pilih Tiket</span>
        </div>
        <div class="h-0.5 flex-1 bg-slate-200 mx-3"></div>
        <div class="flex items-center gap-2 text-slate-400">
            <span class="w-7 h-7 rounded-full bg-slate-200 text-slate-600 flex items-center justify-center font-bold">2</span>
            <span>Data Peserta</span>
        </div>
        <div class="h-0.5 flex-1 bg-slate-200 mx-3"></div>
        <div class="flex items-center gap-2 text-slate-400">
            <span class="w-7 h-7 rounded-full bg-slate-200 text-slate-600 flex items-center justify-center font-bold">3</span>
            <span>Pembayaran</span>
        </div>
    </div>

    <!-- Form Submission to Step 2 -->
    <form action="{{ route('register.step_participants') }}" method="POST" @submit="trackAddToCart()">
        @csrf
        <input type="hidden" name="event_id" value="{{ $event->id }}">

        <div class="space-y-4 mb-10">
            @forelse($categories as $cat)
                <div class="bg-white rounded-2xl p-5 sm:p-6 border border-slate-200 hover:border-orange-300 transition shadow-sm hover:shadow-md flex flex-col md:flex-row md:items-center justify-between gap-5">
                    <div class="flex-1">
                        <div class="flex flex-wrap items-center gap-2.5 mb-2">
                            <span class="px-2.5 py-0.5 rounded-md bg-slate-900 text-white font-extrabold text-xs tracking-wider">{{ $cat->code }}</span>
                            <h3 class="font-bold text-slate-900 text-lg">{{ $cat->name }}</h3>
                            
                            @if($cat->is_early_bird_active)
                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold border border-amber-300">
                                    🔥 Early Bird
                                </span>
                            @endif

                            @if($regStatus !== 'open')
                            <button type="button" disabled class="px-4 py-2 rounded-xl bg-slate-100 text-slate-400 text-xs font-bold cursor-not-allowed">
                                {{ $regStatus === 'upcoming' ? 'Segera Dibuka' : 'Ditutup' }}
                            </button>
                        @elseif($cat->remaining_quota > 0)
                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-medium border border-emerald-200">
                                    Sisa {{ number_format($cat->remaining_quota) }} tiket
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[11px] font-bold border border-rose-200">
                                    Habis (Sold Out)
                                </span>
                            @endif
                        </div>

                        <p class="text-xs text-slate-500 mb-3">{{ $cat->description }}</p>

                        <!-- Price Section -->
                        <div class="flex items-baseline gap-2">
                            <span class="text-xl font-extrabold text-slate-900">
                                Rp {{ number_format($cat->current_price, 0, ',', '.') }}
                            </span>
                            @if($cat->is_early_bird_active)
                                <span class="text-xs text-slate-400 line-through">
                                    Rp {{ number_format($cat->price, 0, ',', '.') }}
                                </span>
                            @endif
                            <span class="text-xs text-slate-500">/ tiket</span>
                        </div>
                    </div>

                    <!-- Quantity Stepper -->
                    <div class="flex items-center justify-between md:justify-end gap-3 pt-3 md:pt-0 border-t md:border-t-0 border-slate-100">
                        @if($regStatus !== 'open')
                            <button type="button" disabled class="px-4 py-2 rounded-xl bg-slate-100 text-slate-400 text-xs font-bold cursor-not-allowed">
                                {{ $regStatus === 'upcoming' ? 'Segera Dibuka' : 'Ditutup' }}
                            </button>
                        @elseif($cat->remaining_quota > 0)
                            <div class="flex items-center rounded-xl border border-slate-300 bg-slate-50 overflow-hidden shadow-inner">
                                <button type="button" @click="changeQty('{{ $cat->id }}', -1)" class="w-10 h-10 flex items-center justify-center text-slate-600 hover:bg-slate-200 active:bg-slate-300 font-black text-lg transition select-none">
                                    &minus;
                                </button>
                                <input type="number" 
                                       name="tickets[{{ $cat->id }}]" 
                                       x-model.number="quantities['{{ $cat->id }}']" 
                                       min="0" 
                                       :max="Math.min(quotas['{{ $cat->id }}'], {{ \App\Http\Controllers\RegistrationController::MAX_TICKETS_PER_ORDER }})"
                                       class="w-14 text-center bg-white h-10 border-x border-slate-300 font-bold text-slate-900 text-sm focus:outline-none focus:bg-orange-50/50" />
                                <button type="button" @click="changeQty('{{ $cat->id }}', 1)" class="w-10 h-10 flex items-center justify-center text-slate-600 hover:bg-slate-200 active:bg-slate-300 font-black text-lg transition select-none">
                                    &plus;
                                </button>
                            </div>
                        @else
                            <button type="button" disabled class="px-4 py-2 rounded-xl bg-slate-100 text-slate-400 text-xs font-bold cursor-not-allowed">
                                Kuota Habis
                            </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-8 text-center bg-white rounded-2xl border border-slate-200 text-slate-500 text-sm">
                    Belum ada kategori tiket yang dibuka saat ini.
                </div>
            @endforelse
        </div>

        <!-- Sticky Floating Bottom Summary -->
        <div class="fixed bottom-0 left-0 right-0 bg-white/95 backdrop-blur-md border-t border-slate-200 p-4 z-40 shadow-2xl">
            <div class="max-w-4xl mx-auto flex items-center justify-between gap-4">
                <div>
                    <div class="text-xs text-slate-500">Total Pembelian:</div>
                    <div class="flex items-baseline gap-1.5">
                        <span class="text-xl font-extrabold text-orange-600" x-text="formatRupiah(totalPrice)">Rp 0</span>
                        <span class="text-xs text-slate-500 font-medium" x-show="totalTickets > 0">
                            (<span x-text="totalTickets"></span> tiket)
                        </span>
                    </div>
                </div>

                <button type="submit" 
                        :disabled="regStatus !== 'open' || totalTickets === 0" 
                        :class="(regStatus === 'open' && totalTickets > 0) ? 'bg-orange-600 hover:bg-orange-500 text-white shadow-lg shadow-orange-600/30' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                        class="px-6 py-3 rounded-xl font-bold text-sm transition flex items-center gap-2">
                    <span>{{ $regStatus === 'upcoming' ? 'Belum Dibuka' : ($regStatus === 'closed' ? 'Pendaftaran Ditutup' : 'Isi Data Peserta') }}</span>
                    <span>&rarr;</span>
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
@if($event->hasMetaPixel())
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof fbq === 'function') {
        fbq('track', 'ViewContent', {
            content_name: '{{ addslashes($event->title) }}',
            content_type: 'product',
            content_category: 'Ticket',
            currency: 'IDR',
            value: {{ (float) ($categories->min('current_price') ?? 0) }}
        });
    }
});
</script>
@endif
@endpush
