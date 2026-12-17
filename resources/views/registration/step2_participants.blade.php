@extends('layouts.app', ['title' => $event->title . ' - Data Peserta'])

@section('content')
<div x-data="{
    copyEmergencyContact() {
        let firstContactName = document.querySelector('input[name=\'participants[0][emergency_contact_name]\']')?.value;
        let firstContactPhone = document.querySelector('input[name=\'participants[0][emergency_contact_phone]\']')?.value;
        let firstContactRelation = document.querySelector('select[name=\'participants[0][emergency_contact_relation]\']')?.value;

        if (!firstContactName || !firstContactPhone) {
            alert('Mohon isi kontak darurat pada Peserta 1 terlebih dahulu.');
            return;
        }

        for (let i = 1; i < {{ $totalQuantity }}; i++) {
            let nameInput = document.querySelector(`input[name='participants[${i}][emergency_contact_name]']`);
            let phoneInput = document.querySelector(`input[name='participants[${i}][emergency_contact_phone]']`);
            let relSelect = document.querySelector(`select[name='participants[${i}][emergency_contact_relation]']`);

            if (nameInput) nameInput.value = firstContactName;
            if (phoneInput) phoneInput.value = firstContactPhone;
            if (relSelect && firstContactRelation) relSelect.value = firstContactRelation;
        }
        alert('Kontak darurat Peserta 1 berhasil disalin ke seluruh peserta!');
    }
}">
    <!-- Stepper Navigation -->
    <div class="flex items-center justify-between mb-8 max-w-xl mx-auto text-xs font-semibold">
        <a href="{{ route('register.index') }}" class="flex items-center gap-2 text-emerald-600">
            <span class="w-7 h-7 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold">&check;</span>
            <span>Pilih Tiket</span>
        </a>
        <div class="h-0.5 flex-1 bg-orange-600 mx-3"></div>
        <div class="flex items-center gap-2 text-orange-600">
            <span class="w-7 h-7 rounded-full bg-orange-600 text-white flex items-center justify-center font-bold">2</span>
            <span>Data Peserta</span>
        </div>
        <div class="h-0.5 flex-1 bg-slate-200 mx-3"></div>
        <div class="flex items-center gap-2 text-slate-400">
            <span class="w-7 h-7 rounded-full bg-slate-200 text-slate-600 flex items-center justify-center font-bold">3</span>
            <span>Pembayaran</span>
        </div>
    </div>

    <!-- Header & Quick Copy -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h2 class="text-xl font-extrabold text-slate-900">Pengisian Data Peserta Lari</h2>
            <p class="text-xs text-slate-500">Silakan lengkapi data pelari untuk {{ $totalQuantity }} tiket yang Anda pilih.</p>
        </div>
        @if($totalQuantity > 1)
            <button type="button" @click="copyEmergencyContact()" class="text-xs bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold px-3.5 py-2 rounded-xl border border-slate-300 transition flex items-center gap-2">
                <span>📋</span> Salin Kontak Darurat Peserta 1 ke Semua
            </button>
        @endif
    </div>

    <form action="{{ route('register.step_checkout') }}" method="POST">
        @csrf

        @php $currentIndex = 0; @endphp
        @foreach($selectedTickets as $item)
            @php $itemIncludesJersey = ($event->allow_jersey_options ?? true) && ($item['include_jersey'] ?? true); @endphp
            @for($i = 0; $i < $item['quantity']; $i++)
                @php $pNum = $currentIndex + 1; @endphp
                <div class="bg-white rounded-2xl p-6 border border-slate-200 mb-6 shadow-sm">
                    <div class="flex items-center justify-between pb-4 mb-5 border-b border-slate-100">
                        <div class="flex items-center gap-2.5">
                            <span class="w-7 h-7 rounded-lg bg-orange-600 text-white font-black text-xs flex items-center justify-center shadow">
                                #{{ $pNum }}
                            </span>
                            <h3 class="font-extrabold text-slate-900 text-base">
                                Peserta {{ $pNum }} &mdash; <span class="text-orange-600">{{ $item['category_name'] ?? (is_array($item['category']) ? $item['category']['name'] : $item['category']->name) }}</span>
                            </h3>
                        </div>
                        <span class="text-xs font-semibold px-2.5 py-1 rounded bg-slate-100 text-slate-600">
                            {{ $item['category_code'] ?? (is_array($item['category']) ? $item['category']['code'] : $item['category']->code) }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <!-- Nama Lengkap -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Nama Lengkap (Sesuai KTP/Paspor) <span class="text-rose-500">*</span></label>
                            <input type="text" 
                                   name="participants[{{ $currentIndex }}][full_name]" 
                                   value="{{ old('participants.'.$currentIndex.'.full_name', $sessionParticipants[$currentIndex]['full_name'] ?? '') }}"
                                   required 
                                   placeholder="Contoh: Budi Santoso"
                                   class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.full_name') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm" />
                            @error('participants.'.$currentIndex.'.full_name')
                                <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- NIK / Passport -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Nomor Identitas (NIK KTP / Paspor) <span class="text-rose-500">*</span></label>
                            <input type="text" 
                                   name="participants[{{ $currentIndex }}][identity_number]" 
                                   value="{{ old('participants.'.$currentIndex.'.identity_number', $sessionParticipants[$currentIndex]['identity_number'] ?? '') }}"
                                   required 
                                   placeholder="16 digit NIK atau Nomor Paspor"
                                   class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.identity_number') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm" />
                            @error('participants.'.$currentIndex.'.identity_number')
                                <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Gender -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Jenis Kelamin <span class="text-rose-500">*</span></label>
                            <select name="participants[{{ $currentIndex }}][gender]" required class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.gender') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm bg-white">
                                <option value="">-- Pilih Jenis Kelamin --</option>
                                <option value="L" {{ old('participants.'.$currentIndex.'.gender', $sessionParticipants[$currentIndex]['gender'] ?? '') === 'L' ? 'selected' : '' }}>Laki-laki</option>
                                <option value="P" {{ old('participants.'.$currentIndex.'.gender', $sessionParticipants[$currentIndex]['gender'] ?? '') === 'P' ? 'selected' : '' }}>Perempuan</option>
                            </select>
                            @error('participants.'.$currentIndex.'.gender')
                                <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Tanggal Lahir -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Tanggal Lahir <span class="text-rose-500">*</span></label>
                            <input type="date" 
                                   name="participants[{{ $currentIndex }}][date_of_birth]" 
                                   value="{{ old('participants.'.$currentIndex.'.date_of_birth', $sessionParticipants[$currentIndex]['date_of_birth'] ?? '') }}"
                                   required 
                                   class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.date_of_birth') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm bg-white" />
                            @error('participants.'.$currentIndex.'.date_of_birth')
                                <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- No. WhatsApp -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Nomor WhatsApp <span class="text-rose-500">*</span></label>
                            <input type="tel" 
                                   name="participants[{{ $currentIndex }}][phone_number]" 
                                   value="{{ old('participants.'.$currentIndex.'.phone_number', $sessionParticipants[$currentIndex]['phone_number'] ?? '') }}"
                                   required 
                                   placeholder="08123456789"
                                   class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.phone_number') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm" />
                            @error('participants.'.$currentIndex.'.phone_number')
                                <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Email -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Email Peserta (Untuk E-Ticket) <span class="text-rose-500">*</span></label>
                            <input type="email" 
                                   name="participants[{{ $currentIndex }}][email]" 
                                   value="{{ old('participants.'.$currentIndex.'.email', $sessionParticipants[$currentIndex]['email'] ?? '') }}"
                                   required 
                                   placeholder="peserta@email.com"
                                   class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.email') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm" />
                            @error('participants.'.$currentIndex.'.email')
                                <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        @if($itemIncludesJersey)
                            <!-- Ukuran Jersey (XS to 5XL) -->
                            <div>
                                <label class="block font-bold text-slate-700 mb-1.5">Ukuran Jersey Event <span class="text-rose-500">*</span></label>
                                <select name="participants[{{ $currentIndex }}][jersey_size_id]" required class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.jersey_size_id') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm bg-white font-semibold">
                                    <option value="">-- Pilih Ukuran Jersey (XS - 5XL) --</option>
                                    @foreach($jerseySizes as $size)
                                        <option value="{{ $size->id }}" {{ old('participants.'.$currentIndex.'.jersey_size_id', $sessionParticipants[$currentIndex]['jersey_size_id'] ?? '') == $size->id ? 'selected' : '' }}>
                                            Size {{ $size->size_code }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('participants.'.$currentIndex.'.jersey_size_id')
                                    <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            <!-- Model Lengan Jersey -->
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block font-bold text-slate-700">Model Lengan Jersey <span class="text-rose-500">*</span></label>
                                    @if($event->allow_long_sleeve ?? false)
                                        <span class="text-[10px] text-orange-600 font-bold bg-orange-50 px-2 py-0.5 rounded border border-orange-200">
                                            Lengan Panjang +Rp {{ number_format($event->long_sleeve_price ?? 20000, 0, ',', '.') }}
                                        </span>
                                    @endif
                                </div>
                                <select name="participants[{{ $currentIndex }}][jersey_type]" required class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.jersey_type') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm bg-white font-semibold">
                                    <option value="short" {{ old('participants.'.$currentIndex.'.jersey_type', $sessionParticipants[$currentIndex]['jersey_type'] ?? 'short') === 'short' ? 'selected' : '' }}>
                                        👕 Lengan Pendek (Standar)
                                    </option>
                                    @if($event->allow_singlet ?? false)
                                        <option value="singlet" {{ old('participants.'.$currentIndex.'.jersey_type', $sessionParticipants[$currentIndex]['jersey_type'] ?? '') === 'singlet' ? 'selected' : '' }}>
                                            🎽 Singlet / Tanpa Lengan (Standar)
                                        </option>
                                    @endif
                                    @if($event->allow_long_sleeve ?? false)
                                        <option value="long" {{ old('participants.'.$currentIndex.'.jersey_type', $sessionParticipants[$currentIndex]['jersey_type'] ?? '') === 'long' ? 'selected' : '' }}>
                                            👔 Lengan Panjang (+Rp {{ number_format($event->long_sleeve_price ?? 20000, 0, ',', '.') }})
                                        </option>
                                    @endif
                                </select>
                                @error('participants.'.$currentIndex.'.jersey_type')
                                    <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>
                        @else
                            <div class="md:col-span-2 p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 text-xs flex items-center gap-2">
                                <span>🏷️</span>
                                <span>Kategori tiket ini <strong>tidak menyertakan jersey</strong> (pendaftaran tanpa pilihan ukuran jersey).</span>
                            </div>
                        @endif

                        <!-- Nama di BIB (Maks 12 Karakter) -->
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="font-bold text-slate-700">Nama di BIB Dada (Maks 12 Huruf) <span class="text-rose-500">*</span></label>
                                <span class="text-[11px] text-amber-600 font-medium">Hanya dicetak di nomor BIB</span>
                            </div>
                            <input type="text" 
                                   name="participants[{{ $currentIndex }}][bib_name]" 
                                   value="{{ old('participants.'.$currentIndex.'.bib_name', $sessionParticipants[$currentIndex]['bib_name'] ?? '') }}"
                                   maxlength="12" 
                                   required 
                                   placeholder="Contoh: BUDI RUN"
                                   class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.bib_name') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm uppercase tracking-wider font-semibold" />
                            @error('participants.'.$currentIndex.'.bib_name')
                                <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Golongan Darah -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Golongan Darah (Keperluan Medis) <span class="text-rose-500">*</span></label>
                            <select name="participants[{{ $currentIndex }}][blood_type]" required class="w-full px-3.5 py-2.5 rounded-xl border {{ $errors->has('participants.'.$currentIndex.'.blood_type') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm bg-white">
                                @foreach(['UNKNOWN' => 'Tidak Tahu', 'A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O'] as $btKey => $btLabel)
                                    <option value="{{ $btKey }}" {{ old('participants.'.$currentIndex.'.blood_type', $sessionParticipants[$currentIndex]['blood_type'] ?? 'UNKNOWN') === $btKey ? 'selected' : '' }}>
                                        {{ $btLabel }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Komunitas Lari (Opsional) -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Nama Komunitas / Klub Lari (Opsional)</label>
                            <input type="text" 
                                   name="participants[{{ $currentIndex }}][running_club]" 
                                   value="{{ old('participants.'.$currentIndex.'.running_club', $sessionParticipants[$currentIndex]['running_club'] ?? '') }}"
                                   placeholder="Contoh: Jakarta Runners"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm" />
                        </div>
                    </div>

                    <!-- Kontak Darurat Box -->
                    <div class="mt-4 pt-4 border-t border-slate-100 bg-slate-50 p-4 rounded-xl">
                        <div class="font-bold text-slate-800 text-xs mb-3 flex items-center gap-1.5">
                            <span class="text-rose-500">🚨</span> Kontak Darurat (Wajib Diisi - Bukan Nomor Sendiri)
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div>
                                <label class="block text-slate-600 mb-1 font-medium">Nama Kontak <span class="text-rose-500">*</span></label>
                                <input type="text" 
                                       name="participants[{{ $currentIndex }}][emergency_contact_name]" 
                                       value="{{ old('participants.'.$currentIndex.'.emergency_contact_name', $sessionParticipants[$currentIndex]['emergency_contact_name'] ?? '') }}"
                                       required 
                                       placeholder="Nama kerabat"
                                       class="w-full px-3 py-2 rounded-lg border {{ $errors->has('participants.'.$currentIndex.'.emergency_contact_name') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white" />
                                @error('participants.'.$currentIndex.'.emergency_contact_name')
                                    <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label class="block text-slate-600 mb-1 font-medium">No. Telepon Kontak <span class="text-rose-500">*</span></label>
                                <input type="tel" 
                                       name="participants[{{ $currentIndex }}][emergency_contact_phone]" 
                                       value="{{ old('participants.'.$currentIndex.'.emergency_contact_phone', $sessionParticipants[$currentIndex]['emergency_contact_phone'] ?? '') }}"
                                       required 
                                       placeholder="08xxxxxxxx"
                                       class="w-full px-3 py-2 rounded-lg border {{ $errors->has('participants.'.$currentIndex.'.emergency_contact_phone') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white" />
                                @error('participants.'.$currentIndex.'.emergency_contact_phone')
                                    <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label class="block text-slate-600 mb-1 font-medium">Hubungan <span class="text-rose-500">*</span></label>
                                <select name="participants[{{ $currentIndex }}][emergency_contact_relation]" required class="w-full px-3 py-2 rounded-lg border {{ $errors->has('participants.'.$currentIndex.'.emergency_contact_relation') ? 'border-rose-500 bg-rose-50/30' : 'border-slate-300' }} focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white">
                                    @foreach(['Orang Tua', 'Suami/Istri', 'Saudara Kandung', 'Teman / Kerabat', 'Lainnya'] as $rel)
                                        <option value="{{ $rel }}" {{ old('participants.'.$currentIndex.'.emergency_contact_relation', $sessionParticipants[$currentIndex]['emergency_contact_relation'] ?? '') === $rel ? 'selected' : '' }}>
                                            {{ $rel }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('participants.'.$currentIndex.'.emergency_contact_relation')
                                    <p class="text-rose-600 text-[11px] mt-1 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>
                @php $currentIndex++; @endphp
            @endfor
        @endforeach

        <div class="flex items-center justify-between gap-4 mt-8">
            <a href="{{ route('register.index') }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900 px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 transition">
                &larr; Kembali Ubah Tiket
            </a>
            <button type="submit" id="btnSubmitParticipants" class="px-7 py-3 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-bold text-sm shadow-lg shadow-orange-600/30 transition flex items-center gap-2 cursor-pointer">
                <span>Lanjut ke Pembayaran</span>
                <span>&rarr;</span>
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    @if($event->hasMetaPixel())
    if (typeof fbq === 'function') {
        fbq('track', 'AddPaymentInfo', {
            content_name: '{{ addslashes($event->title) }}',
            content_category: 'Ticket Registration Form',
            num_items: {{ (int) $totalQuantity }}
        });
    }
    @endif

    const form = document.querySelector('form');
    if (!form) return;

    form.addEventListener('submit', function(e) {
        if (!form.checkValidity()) {
            const invalid = form.querySelector(':invalid');
            if (invalid) {
                invalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                try { invalid.focus(); } catch (err) {}
            }
            return;
        }

        const btn = document.getElementById('btnSubmitParticipants');
        if (btn) {
            btn.classList.add('pointer-events-none', 'opacity-75');
            btn.innerHTML = '<span>Memproses...</span>';
        }
    });
});
</script>
@endpush
@endsection
