@extends('layouts.admin', ['title' => 'Manajemen Transaksi - RegRun'])

@section('page_title')
    Daftar Transaksi Tiket
@endsection

@section('content')
<div class="space-y-6" x-data="{
    editModal: false,
    editBuyer: {
        invoice: '',
        name: '',
        email: '',
        phone: ''
    },
    openEditModal(data) {
        this.editBuyer = { ...data };
        this.editModal = true;
    }
}">
    <!-- Filter Bar -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <form method="GET" action="{{ route('admin.transactions') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
            <div>
                <label class="block font-bold text-slate-600 mb-1">Cari Invoice / Nama / Email / No HP</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Ketik kata kunci..." class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-orange-500">
            </div>

            <div>
                <label class="block font-bold text-slate-600 mb-1">Status Pembayaran</label>
                <select name="status" class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white">
                    <option value="">Semua Status</option>
                    <option value="PAID" {{ request('status') === 'PAID' ? 'selected' : '' }}>PAID (Lunas)</option>
                    <option value="UNPAID" {{ request('status') === 'UNPAID' ? 'selected' : '' }}>UNPAID (Menunggu)</option>
                    <option value="REFUNDED" {{ request('status') === 'REFUNDED' ? 'selected' : '' }}>REFUNDED (Dikembalikan)</option>
                    <option value="EXPIRED" {{ request('status') === 'EXPIRED' ? 'selected' : '' }}>EXPIRED (Kedaluwarsa)</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-600 mb-1">Event</label>
                <select name="event_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white">
                    <option value="">Semua Event</option>
                    @foreach($events as $ev)
                        <option value="{{ $ev->id }}" {{ request('event_id') == $ev->id ? 'selected' : '' }}>{{ $ev->title }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 py-2 px-4 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-bold transition">
                    Filter Data
                </button>
                <a href="{{ route('admin.transactions') }}" class="py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold transition">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-500 font-bold border-b border-slate-200 uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="p-4">No. Invoice</th>
                        <th class="p-4">Event</th>
                        <th class="p-4">Data Pembeli</th>
                        <th class="p-4">Rincian Tiket</th>
                        <th class="p-4">Total Tagihan</th>
                        <th class="p-4">Metode Bayar</th>
                        <th class="p-4">Status</th>
                        <th class="p-4 text-right">Aksi Cepat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    @forelse($transactions as $trx)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="p-4">
                                <div class="font-mono font-bold text-slate-900">{{ $trx->invoice_number }}</div>
                                <div class="text-[10px] text-slate-400 mt-0.5">{{ $trx->created_at->format('d M Y H:i') }} WIB</div>
                            </td>
                            <td class="p-4 font-semibold text-slate-700">
                                {{ $trx->event->title ?? '-' }}
                            </td>
                            <td class="p-4">
                                <div class="font-bold text-slate-900">{{ $trx->buyer_name }}</div>
                                <div class="text-slate-500 text-[11px]">{{ $trx->buyer_email }}</div>
                                <div class="text-slate-400 text-[10px]">{{ $trx->buyer_phone }}</div>
                            </td>
                            <td class="p-4 text-slate-700">
                                <div class="font-bold text-slate-900">{{ $trx->participants->count() }} Pelari</div>
                                <div class="text-[11px] text-slate-500">
                                    @foreach($trx->items as $it)
                                        <span>{{ $it->quantity }}x {{ $it->ticketCategory->name }}</span>{{ !$loop->last ? ',' : '' }}
                                    @endforeach
                                </div>
                            </td>
                            <td class="p-4 font-extrabold text-slate-900">
                                Rp {{ number_format($trx->grand_total, 0, ',', '.') }}
                            </td>
                            <td class="p-4 text-slate-600 font-medium">
                                {{ $trx->payment_method ?? 'Tripay' }}
                            </td>
                            <td class="p-4">
                                @if($trx->status === 'PAID')
                                    <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">PAID</span>
                                    @if($trx->paid_at)
                                        <div class="text-[9px] text-slate-400 mt-0.5">{{ $trx->paid_at->format('d/m H:i') }}</div>
                                    @endif
                                @elseif($trx->status === 'UNPAID')
                                    <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-bold text-[10px]">UNPAID</span>
                                @elseif($trx->status === 'REFUNDED')
                                    <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]">REFUNDED</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 font-bold text-[10px]">{{ $trx->status }}</span>
                                @endif
                            </td>
                            <td class="p-4 text-right space-y-1">
                                <a href="{{ route('order.show', ['invoice' => $trx->invoice_number]) }}" target="_blank" class="inline-block text-[11px] font-bold text-blue-600 hover:text-blue-800 bg-blue-50 px-2.5 py-1 rounded-lg border border-blue-200">
                                    Lihat Tiket
                                </a>

                                @php
                                    $buyerPayload = json_encode([
                                        'invoice' => $trx->invoice_number,
                                        'name' => $trx->buyer_name,
                                        'email' => $trx->buyer_email,
                                        'phone' => $trx->buyer_phone,
                                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                                @endphp
                                <button type="button"
                                        @click='openEditModal({!! $buyerPayload !!})'
                                        class="inline-block text-[11px] font-bold text-orange-700 hover:text-orange-900 bg-orange-50 px-2.5 py-1 rounded-lg border border-orange-200">
                                    ✏️ Edit Pembeli
                                </button>

                                @if($trx->status !== 'PAID' && $trx->status !== 'REFUNDED')
                                    <form action="{{ route('admin.transactions.mark_paid', ['invoice' => $trx->invoice_number]) }}" method="POST" onsubmit="return confirm('Konfirmasi tandai invoice ini sebagai PAID? (Akan generate BIB dan memicu email Mailketing)')">
                                        @csrf
                                        <button type="submit" class="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200">
                                            Set LUNAS
                                        </button>
                                    </form>
                                @endif

                                @if($trx->status === 'PAID')
                                    <form action="{{ route('admin.transactions.refund', ['invoice' => $trx->invoice_number]) }}" method="POST" onsubmit="return confirm('Yakin ingin REFUND transaksi {{ $trx->invoice_number }}? Kuota tiket akan dikembalikan dan E-Ticket tidak lagi aktif.')">
                                        @csrf
                                        <button type="submit" class="text-[11px] font-bold text-rose-700 hover:text-rose-900 bg-rose-50 px-2.5 py-1 rounded-lg border border-rose-200">
                                            ↩️ Refund
                                        </button>
                                    </form>
                                @endif

                                <form action="{{ route('admin.transactions.resend_email', ['invoice' => $trx->invoice_number]) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="text-[11px] font-bold text-slate-700 hover:text-slate-900 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200">
                                        Kirim Email Lagi
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-8 text-center text-slate-400">Tidak ada transaksi yang cocok dengan filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-100">
            {{ $transactions->links() }}
        </div>
    </div>

    <!-- Modal: Edit Data Pembeli -->
    <div x-show="editModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.away="editModal = false" class="bg-white rounded-3xl max-w-md w-full p-6 sm:p-7 shadow-2xl space-y-5">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-slate-900 text-base">Edit Data Pembeli</h3>
                    <p class="text-xs text-slate-500">
                        Invoice: <span class="font-mono font-bold text-orange-600" x-text="editBuyer.invoice"></span>
                    </p>
                </div>
                <button type="button" @click="editModal = false" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold flex items-center justify-center transition">
                    &times;
                </button>
            </div>

            <form :action="'/admin/transactions/' + editBuyer.invoice + '/update-buyer'" method="POST" class="space-y-4 text-xs">
                @csrf

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Lengkap Pembeli <span class="text-rose-500">*</span></label>
                    <input type="text" name="buyer_name" x-model="editBuyer.name" required maxlength="120" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-semibold text-sm focus:ring-2 focus:ring-orange-500">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Email Pembeli <span class="text-rose-500">*</span></label>
                    <input type="email" name="buyer_email" x-model="editBuyer.email" required maxlength="150" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-semibold text-sm focus:ring-2 focus:ring-orange-500">
                    <p class="text-[10px] text-slate-400 mt-1">Setelah disimpan, Anda dapat klik "Kirim Email Lagi" agar invoice terkirim ke email baru.</p>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp Pembeli <span class="text-rose-500">*</span></label>
                    <input type="text" name="buyer_phone" x-model="editBuyer.phone" required maxlength="30" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-semibold text-sm focus:ring-2 focus:ring-orange-500">
                </div>

                <div class="flex justify-end gap-2.5 pt-2 border-t border-slate-100">
                    <button type="button" @click="editModal = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white font-bold text-slate-600 hover:bg-slate-50 transition">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-extrabold shadow-md shadow-orange-600/20 transition">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
