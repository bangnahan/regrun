@extends('layouts.app', ['title' => 'Detail Pesanan - ' . $transaction->invoice_number, 'event' => $transaction->event])

@section('content')
<div class="max-w-2xl mx-auto">
    <!-- Invoice Status Banner -->
    <div class="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm mb-6 text-center">
        @if($transaction->status === 'PAID')
            <div class="w-16 h-16 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-3xl font-black mx-auto mb-4 shadow-sm">
                &check;
            </div>
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold mb-2">
                <span>● PEMBAYARAN LUNAS</span>
            </div>
            <h1 class="text-2xl font-black text-slate-900 mb-1">Registrasi Anda Berhasil!</h1>
            <p class="text-slate-500 text-xs max-w-md mx-auto">
                Invoice dan E-Ticket resmi telah dikirimkan ke email <strong>{{ $transaction->buyer_email }}</strong> via Mailketing.
            </p>
        @elseif($transaction->status === 'UNPAID')
            <div class="w-14 h-14 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center text-2xl font-black mx-auto mb-3 shadow-sm">
                ⏳
            </div>
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold mb-2">
                <span>● MENUNGGU PEMBAYARAN</span>
            </div>
            <h1 class="text-2xl font-black text-slate-900 mb-1">Selesaikan Pembayaran Anda</h1>
            <p class="text-slate-500 text-xs">
                Silakan lakukan transfer sebelum batas waktu berakhir agar tiket tidak dibatalkan.
            </p>
        @elseif($transaction->status === 'REFUNDED')
            <div class="w-14 h-14 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center text-2xl font-black mx-auto mb-3">
                ↩️
            </div>
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-100 text-rose-800 text-xs font-bold mb-2">
                <span>● REFUNDED</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mb-1">Transaksi Telah Di-Refund</h1>
            <p class="text-slate-500 text-xs">
                Pesanan ini telah dibatalkan/di-refund oleh panitia sehingga E-Ticket tidak lagi berlaku.
            </p>
        @else
            <div class="w-14 h-14 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center text-2xl font-black mx-auto mb-3">
                &times;
            </div>
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-100 text-rose-800 text-xs font-bold mb-2">
                <span>● KEDALUWARSA</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mb-1">Waktu Pembayaran Telah Habis</h1>
            <p class="text-slate-500 text-xs">
                Transaksi ini telah kedaluwarsa. Silakan lakukan pendaftaran ulang jika kuota masih tersedia.
            </p>
        @endif

        <!-- Invoice Details Bar -->
        <div class="mt-6 pt-5 border-t border-slate-100 grid grid-cols-2 sm:grid-cols-4 gap-3 text-left text-xs bg-slate-50 p-4 rounded-xl">
            <div>
                <div class="text-slate-400 font-medium">No. Invoice</div>
                <div class="font-bold text-slate-800">{{ $transaction->invoice_number }}</div>
            </div>
            <div>
                <div class="text-slate-400 font-medium">Metode</div>
                <div class="font-bold text-slate-800">{{ $transaction->payment_method }}</div>
            </div>
            <div>
                <div class="text-slate-400 font-medium">Total Bayar</div>
                <div class="font-bold text-orange-600">Rp {{ number_format($transaction->grand_total, 0, ',', '.') }}</div>
            </div>
            <div>
                <div class="text-slate-400 font-medium">Waktu Transaksi</div>
                <div class="font-bold text-slate-800">{{ $transaction->created_at->format('d/m/Y H:i') }} WIB</div>
            </div>
        </div>
    </div>

    <!-- If UNPAID: Payment Guide (Tripay QRIS / Virtual Account) -->
    @if($transaction->status === 'UNPAID')
        <div class="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm mb-6">
            <h2 class="font-bold text-slate-900 text-base mb-4 pb-3 border-b border-slate-100 flex items-center justify-between">
                <span>Instruksi Pembayaran Tripay</span>
                <span class="text-xs font-normal text-slate-500">Masa berlaku: 60 Menit</span>
            </h2>

            <!-- QRIS Display -->
            @if($transaction->payment_channel_code === 'QRIS' || !empty($transaction->tripay_qr_url))
                <div class="text-center py-4">
                    <p class="text-xs text-slate-600 mb-3 font-medium">Scan QRIS menggunakan BCA Mobile, GoPay, OVO, ShopeePay, atau Dana:</p>
                    <div class="inline-block p-4 bg-white border-2 border-slate-200 rounded-2xl shadow-md">
                        <img src="{{ $transaction->tripay_qr_url ?? 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' . urlencode($transaction->invoice_number) }}" 
                             alt="QR Code Tripay" 
                             class="w-56 h-56 mx-auto rounded-lg" />
                    </div>
                </div>
            @endif

            <!-- VA Number Display -->
            @if(!empty($transaction->tripay_pay_code))
                <div class="mt-4 p-4 rounded-xl bg-slate-50 border border-slate-200" x-data="{ copied: false }">
                    <div class="text-xs text-slate-500 font-medium mb-1">Nomor Rekening / Kode Pembayaran:</div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="font-mono text-xl sm:text-2xl font-black text-slate-900 tracking-wider">
                            {{ $transaction->tripay_pay_code }}
                        </span>
                        <button type="button" 
                                @click="navigator.clipboard.writeText('{{ $transaction->tripay_pay_code }}'); copied = true; setTimeout(() => copied = false, 2000)" 
                                class="px-3 py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-white text-xs font-bold transition flex items-center gap-1.5 shadow-sm">
                            <span x-text="copied ? 'Tersalin!' : 'Salin'">Salin</span>
                        </button>
                    </div>
                </div>
            @endif

            <!-- Sandbox Testing Simulator Button (Shown ONLY in Sandbox / Testing Mode) -->
            @if(!empty($isSandbox))
            <div class="mt-6 pt-5 border-t border-slate-100 bg-amber-50/70 p-4 rounded-xl border border-amber-200">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div>
                        <div class="text-xs font-bold text-amber-900 flex items-center gap-1.5">
                            <span>🛠️</span> Mode Pengujian Sandbox
                        </div>
                        <div class="text-[11px] text-amber-700">Simulasikan pembayaran lunas seketika untuk menguji alur tiket &amp; email.</div>
                    </div>
                    <form action="{{ route('order.simulate_pay', ['invoice' => $transaction->invoice_number]) }}" method="POST">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold text-xs shadow transition">
                            Simulasikan Bayar Lunas &rarr;
                        </button>
                    </form>
                </div>
            </div>
            @endif
        </div>
    @endif

    <!-- If PAID: Runner Official E-Tickets -->
    @if($transaction->status === 'PAID')
        <div class="space-y-6 mb-8">
            <h2 class="font-extrabold text-slate-900 text-lg flex items-center justify-between">
                <span>E-Ticket Resmi Peserta ({{ $transaction->participants->count() }} Pelari)</span>
                <span class="text-xs font-semibold text-slate-500">Tunjukkan saat Racepack Collection</span>
            </h2>

            @foreach($transaction->participants as $idx => $p)
                <div class="bg-white rounded-2xl p-6 border-2 border-slate-200 shadow-sm relative overflow-hidden">
                    <div class="absolute top-0 right-0 bg-slate-900 text-white text-[11px] font-black px-3.5 py-1 rounded-bl-xl tracking-wider">
                        {{ $p->ticketCategory->name }}
                    </div>

                    <div class="flex flex-col sm:flex-row items-center sm:items-start gap-6">
                        <!-- QR Code for Racepack Collection -->
                        <div class="flex-shrink-0 text-center">
                            <img src="https://api.qrserver.com/v1/create-qr-code/?size=150x150&data={{ urlencode($p->ticket_code) }}" 
                                 alt="QR Code Tiket" 
                                 class="w-32 h-32 rounded-xl border border-slate-200 p-1 shadow-sm" />
                            <div class="font-mono text-xs font-extrabold text-slate-900 mt-2">{{ $p->ticket_code }}</div>
                        </div>

                        <!-- Runner Info -->
                        <div class="flex-1 text-xs space-y-2 w-full">
                            <div class="grid grid-cols-2 gap-2 pb-3 border-b border-slate-100">
                                <div>
                                    <span class="text-slate-400 block text-[11px]">Nama Lengkap</span>
                                    <span class="font-bold text-slate-900 text-sm">{{ $p->full_name }}</span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[11px]">Nama di Nomor BIB</span>
                                    <span class="font-black text-orange-600 text-sm uppercase tracking-wider">{{ $p->bib_name }}</span>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-2 pt-1">
                                <div>
                                    <span class="text-slate-400 block text-[11px]">Nomor BIB</span>
                                    <span class="font-mono font-bold text-slate-800">
                                        @if($p->bib_number)
                                            {{ $p->bib_number }}
                                        @else
                                            <span class="text-amber-600 bg-amber-50 px-1.5 py-0.5 rounded text-[10px] font-bold">Menyusul (Diberikan saat RPC)</span>
                                        @endif
                                    </span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[11px]">Jersey &amp; Model</span>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        @if($p->jerseySize)
                                            <span class="font-extrabold text-slate-900 text-sm bg-slate-100 px-2 py-0.5 rounded">{{ $p->jerseySize->size_code }}</span>
                                            @if($p->jersey_type === 'long')
                                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-200">
                                                    👔 Lengan Panjang
                                                </span>
                                            @elseif($p->jersey_type === 'singlet')
                                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-sky-100 text-sky-900 border border-sky-200">
                                                    🎽 Singlet
                                                </span>
                                            @else
                                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                                    👕 Pendek
                                                </span>
                                            @endif
                                        @else
                                            <span class="text-[11px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded">Tanpa Jersey</span>
                                        @endif
                                    </div>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[11px]">Gol. Darah</span>
                                    <span class="font-bold text-slate-800">{{ $p->blood_type }}</span>
                                </div>
                            </div>

                            <div class="pt-2 text-[11px] text-slate-500 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                                <span>Kontak Darurat: {{ $p->emergency_contact_name }} ({{ $p->emergency_contact_phone }})</span>
                                <span class="font-semibold text-emerald-600">✓ Terverifikasi</span>
                            </div>

                            @if($transaction->event?->eticket_template_url)
                                @php
                                    $participantEticketData = [
                                        'full_name' => $p->full_name,
                                        'bib_number' => $p->bib_number ?: 'MENYUSUL',
                                        'category' => $p->ticketCategory->name,
                                        'jersey' => (($transaction->event->allow_jersey_options ?? true) && $p->jerseySize)
                                            ? "Size {$p->jerseySize->size_code} ({$p->jersey_type_label})"
                                            : '',
                                        'ticket_code' => $p->ticket_code,
                                    ];
                                @endphp
                                <div class="pt-3 mt-2 border-t border-slate-100 flex flex-wrap items-center gap-2">
                                    <button type="button"
                                            onclick='downloadCustomEticket(@json($participantEticketData), "jpg", this)'
                                            class="px-3.5 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5">
                                        <span>🖼️</span>
                                        <span>Download E-Ticket (JPG)</span>
                                    </button>
                                    <button type="button"
                                            onclick='downloadCustomEticket(@json($participantEticketData), "pdf", this)'
                                            class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5">
                                        <span>📄</span>
                                        <span>Download E-Ticket (PDF)</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach

            <!-- Racepack Collection Info Box -->
            <div class="bg-blue-50/80 border border-blue-200 p-5 rounded-2xl text-xs text-blue-900 leading-relaxed shadow-sm">
                <div class="font-bold text-sm mb-1.5 flex items-center gap-2">
                    <span>📦</span> Informasi Pengambilan Paket Lomba (Racepack Collection)
                </div>
                <p>
                    <strong>Lokasi:</strong> {{ $transaction->event->rpc_location ?? $transaction->event->venue_name }}<br>
                    <strong>Jadwal:</strong> {{ $transaction->event->rpc_start_date ? $transaction->event->rpc_start_date->format('d M Y') : '-' }} s/d {{ $transaction->event->rpc_end_date ? $transaction->event->rpc_end_date->format('d M Y') : '-' }}<br>
                    Harap membawa kartu identitas resmi (KTP/Paspor) asli dan menunjukkan QR Code E-Ticket ini saat pengambilan.
                </p>
            </div>
        </div>
    @endif

    <div class="text-center pt-2">
        <a href="{{ route('register.index') }}" class="text-xs text-slate-500 hover:text-slate-800 font-semibold underline">
            &larr; Kembali ke Halaman Utama Pendaftaran
        </a>
    </div>
</div>
@endsection

@push('scripts')
@if($transaction->status === 'PAID' && $transaction->event?->eticket_template_url)
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.2/dist/jspdf.umd.min.js"></script>
<script>
const ETICKET_TEMPLATE_URL = @json($transaction->event->eticket_template_url);
const ETICKET_LAYOUT = @json($transaction->event->getResolvedEticketLayout());

async function downloadCustomEticket(participant, format, btn) {
    const originalHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span>⏳ Memproses...</span>';
    }

    try {
        if (document.fonts && document.fonts.ready) {
            await document.fonts.ready;
        }

        const bgImg = await new Promise((resolve, reject) => {
            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => resolve(img);
            img.onerror = () => reject(new Error('Gagal memuat gambar desain E-Ticket.'));
            img.src = ETICKET_TEMPLATE_URL;
        });

        const minWidth = 1080;
        const naturalW = bgImg.naturalWidth || 1080;
        const naturalH = bgImg.naturalHeight || 1350;
        const width = Math.max(naturalW, minWidth);
        const height = Math.round((naturalH / naturalW) * width);

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');

        ctx.drawImage(bgImg, 0, 0, width, height);

        const scale = width / 1080;

        // 1. Draw QR Code
        const qrCfg = ETICKET_LAYOUT.qr_code;
        if (qrCfg && qrCfg.enabled) {
            const qr = qrcode(0, 'M');
            qr.addData(participant.ticket_code);
            qr.make();

            const moduleCount = qr.getModuleCount();
            const qrBoxSize = (qrCfg.size / 100) * width;
            const centerX = (qrCfg.x / 100) * width;
            const centerY = (qrCfg.y / 100) * height;
            const padding = qrCfg.bg_white ? qrBoxSize * 0.08 : 0;
            const boxLeft = centerX - qrBoxSize / 2;
            const boxTop = centerY - qrBoxSize / 2;

            if (qrCfg.bg_white) {
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(boxLeft, boxTop, qrBoxSize, qrBoxSize);
            }

            const innerSize = qrBoxSize - padding * 2;
            const cellSize = innerSize / moduleCount;
            const qrLeft = boxLeft + padding;
            const qrTop = boxTop + padding;

            ctx.fillStyle = '#0f172a';
            for (let row = 0; row < moduleCount; row++) {
                for (let col = 0; col < moduleCount; col++) {
                    if (qr.isDark(row, col)) {
                        const x = Math.floor(qrLeft + col * cellSize);
                        const y = Math.floor(qrTop + row * cellSize);
                        const w = Math.ceil(cellSize);
                        const h = Math.ceil(cellSize);
                        ctx.fillRect(x, y, w, h);
                    }
                }
            }
        }

        // 2. Draw Text Elements
        const textKeys = ['full_name', 'bib_number', 'category', 'jersey', 'ticket_code'];
        textKeys.forEach((key) => {
            const cfg = ETICKET_LAYOUT[key];
            const value = participant[key];
            if (!cfg || !cfg.enabled || !value) return;

            const fontSizePx = Math.round((cfg.font_size || 28) * scale);
            ctx.font = `${cfg.bold ? '800' : '600'} ${fontSizePx}px "Plus Jakarta Sans", Arial, sans-serif`;
            ctx.fillStyle = cfg.color || '#0f172a';
            ctx.textAlign = cfg.align || 'center';
            ctx.textBaseline = 'middle';

            const posX = (cfg.x / 100) * width;
            const posY = (cfg.y / 100) * height;
            ctx.fillText(String(value), posX, posY);
        });

        const jpgDataUrl = canvas.toDataURL('image/jpeg', 0.95);
        const filenameBase = `ETicket-${participant.ticket_code}`;

        if (format === 'pdf') {
            const { jsPDF } = window.jspdf;
            const orientation = width > height ? 'l' : 'p';
            const pdf = new jsPDF({
                orientation: orientation,
                unit: 'px',
                format: [width, height],
                hotfixes: ['px_scaling']
            });
            pdf.addImage(jpgDataUrl, 'JPEG', 0, 0, width, height);
            pdf.save(`${filenameBase}.pdf`);
        } else {
            const link = document.createElement('a');
            link.download = `${filenameBase}.jpg`;
            link.href = jpgDataUrl;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    } catch (err) {
        alert('Maaf, gagal membuat E-Ticket: ' + (err.message || 'Terjadi kesalahan.'));
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}
</script>
@endif

@if($transaction->status === 'PAID' && $transaction->event?->hasMetaPixel())
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof fbq === 'function') {
        fbq('track', 'Purchase', {
            content_name: '{{ addslashes($transaction->event->title) }}',
            content_type: 'product',
            value: {{ (float) $transaction->subtotal }},
            currency: 'IDR',
            num_items: {{ (int) $transaction->items->sum('quantity') }}
        }, { eventID: '{{ $transaction->invoice_number }}' });
    }
});
</script>
@endif
@endpush
