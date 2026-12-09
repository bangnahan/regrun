@extends('layouts.admin', ['title' => 'Desain E-Ticket - ' . $event->title])

@section('page_title')
    Editor Desain E-Ticket &mdash; {{ $event->title }}
@endsection

@section('content')
<div class="space-y-6" x-data="eticketEditor({{ json_encode($layout) }}, {{ json_encode($event->eticket_template_url) }}, {{ json_encode(\App\Models\Event::defaultEticketLayout()) }})">
    <!-- Top Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <a href="{{ route('admin.events') }}" class="text-xs font-bold text-slate-500 hover:text-orange-600 transition inline-flex items-center gap-1 mb-1">
                <span>&larr;</span> Kembali ke Kelola Event
            </a>
            <h2 class="font-extrabold text-slate-900 text-base">Desain Background &amp; Tata Letak E-Ticket</h2>
            <p class="text-xs text-slate-500">Upload background desain Anda, lalu geser langsung posisi QR Code, Nama, BIB, Kategori, dan Size Jersey di atas kanvas.</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" @click="resetLayout()" class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                ↺ Reset Posisi Default
            </button>
        </div>
    </div>

    <form action="{{ route('admin.events.eticket_editor.save', ['id' => $event->id]) }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        @csrf
        <input type="hidden" name="eticket_layout_json" :value="JSON.stringify(layout)">

        <!-- Left: Interactive Preview Canvas -->
        <div class="lg:col-span-7 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-extrabold text-slate-800 uppercase tracking-wide">Live Preview (Klik &amp; Geser Elemen)</span>
                <span class="text-[11px] text-slate-500">Skala presisi 1:1 dengan hasil JPG &amp; PDF</span>
            </div>

            <div id="eticket-preview-stage"
                 x-ref="stage"
                 @pointermove.window="onDrag($event)"
                 @pointerup.window="stopDrag()"
                 class="relative w-full overflow-hidden rounded-2xl border-2 border-dashed border-slate-300 bg-slate-100 select-none touch-none mx-auto"
                 :style="previewUrl ? '' : 'aspect-ratio: 3 / 4;'">

                <template x-if="previewUrl">
                    <img :src="previewUrl"
                         @load="updateStageWidth()"
                         alt="Background E-Ticket"
                         class="w-full h-auto block pointer-events-none">
                </template>

                <template x-if="!previewUrl">
                    <div class="absolute inset-0 flex flex-col items-center justify-center p-6 text-center text-slate-400">
                        <span class="text-4xl mb-2">🖼️</span>
                        <p class="font-bold text-sm text-slate-600">Belum Ada Background E-Ticket</p>
                        <p class="text-xs mt-1 max-w-xs">Upload gambar desain (PNG/JPG, rekomendasi Portrait 1080×1350 atau 1080×1920) di panel sebelah kanan.</p>
                    </div>
                </template>

                <!-- Overlay Elements -->
                <template x-for="key in elementOrder" :key="key">
                    <div x-show="layout[key] && layout[key].enabled"
                         @pointerdown.prevent="startDrag(key, $event)"
                         :class="activeKey === key ? 'ring-2 ring-orange-500 ring-offset-2 bg-orange-500/10 z-20' : 'hover:ring-1 hover:ring-orange-400 z-10'"
                         class="absolute cursor-grab active:cursor-grabbing transition-shadow rounded"
                         :style="getElementWrapperStyle(key)">

                        <!-- QR Code Element -->
                        <template x-if="key === 'qr_code'">
                            <div :class="layout.qr_code.bg_white ? 'bg-white p-1.5 rounded-lg shadow-sm' : ''"
                                 class="w-full aspect-square flex items-center justify-center">
                                <svg viewBox="0 0 100 100" class="w-full h-full text-slate-900" fill="currentColor">
                                    <rect x="5" y="5" width="28" height="28" fill="none" stroke="currentColor" stroke-width="6"/>
                                    <rect x="13" y="13" width="12" height="12"/>
                                    <rect x="67" y="5" width="28" height="28" fill="none" stroke="currentColor" stroke-width="6"/>
                                    <rect x="75" y="13" width="12" height="12"/>
                                    <rect x="5" y="67" width="28" height="28" fill="none" stroke="currentColor" stroke-width="6"/>
                                    <rect x="13" y="75" width="12" height="12"/>
                                    <rect x="42" y="8" width="8" height="8"/><rect x="54" y="16" width="8" height="8"/>
                                    <rect x="42" y="28" width="14" height="8"/><rect x="10" y="42" width="12" height="10"/>
                                    <rect x="30" y="42" width="14" height="14"/><rect x="52" y="40" width="10" height="12"/>
                                    <rect x="70" y="42" width="18" height="10"/><rect x="42" y="62" width="12" height="12"/>
                                    <rect x="62" y="60" width="10" height="10"/><rect x="78" y="64" width="14" height="14"/>
                                    <rect x="44" y="82" width="16" height="10"/><rect x="68" y="84" width="12" height="10"/>
                                </svg>
                            </div>
                        </template>

                        <!-- Text Elements -->
                        <template x-if="key !== 'qr_code'">
                            <div class="whitespace-nowrap px-1 leading-tight"
                                 :style="getTextStyle(key)"
                                 x-text="sampleText(key)">
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        <!-- Right: Upload & Element Controls -->
        <div class="lg:col-span-5 space-y-5">
            <!-- 1. Background Upload Card -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3 text-xs">
                <h3 class="font-extrabold text-slate-900 text-sm flex items-center gap-2">
                    <span>🖼️</span> 1. Upload Desain Background
                </h3>
                <p class="text-[11px] text-slate-500">Format PNG, JPG, atau WebP (maks. 5MB). Rekomendasi ukuran Portrait 1080×1350 px atau 1080×1920 px.</p>

                <input type="file"
                       name="eticket_template_image"
                       accept="image/png,image/jpeg,image/webp"
                       @change="onFileChange($event)"
                       class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-slate-50 text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-orange-100 file:text-orange-800 hover:file:bg-orange-200 cursor-pointer">

                @if($event->eticket_template_image)
                    <label class="inline-flex items-center gap-2 text-rose-600 font-bold cursor-pointer pt-1">
                        <input type="checkbox" name="delete_template_image" value="1" class="rounded border-rose-300 text-rose-600">
                        <span>Hapus background kustom (kembali ke E-Ticket standar)</span>
                    </label>
                @endif
            </div>

            <!-- 2. Element Selector & Properties -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4 text-xs">
                <h3 class="font-extrabold text-slate-900 text-sm flex items-center gap-2">
                    <span>🎛️</span> 2. Atur Posisi &amp; Gaya Elemen
                </h3>

                <!-- Element Selector Pills -->
                <div class="flex flex-wrap gap-1.5">
                    <template x-for="key in elementOrder" :key="key">
                        <button type="button"
                                @click="activeKey = key"
                                :class="activeKey === key ? 'bg-orange-600 text-white border-orange-600 shadow-xs' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'"
                                class="px-2.5 py-1.5 rounded-lg border font-bold text-[11px] transition flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full" :class="layout[key].enabled ? 'bg-emerald-400' : 'bg-slate-300'"></span>
                            <span x-text="layout[key].label"></span>
                        </button>
                    </template>
                </div>

                @if(!($event->allow_jersey_options ?? true))
                    <div x-show="activeKey === 'jersey'" class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[11px]">
                        Catatan: Event ini sedang diatur <strong>Tanpa Jersey</strong>, jadi elemen Size Jersey otomatis disembunyikan untuk peserta.
                    </div>
                @endif

                <!-- Active Element Controls -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3" x-if="layout[activeKey]">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                        <span class="font-extrabold text-slate-800 text-xs" x-text="layout[activeKey].label"></span>
                        <label class="flex items-center gap-2 cursor-pointer font-bold text-slate-700">
                            <input type="checkbox" x-model="layout[activeKey].enabled" class="rounded text-orange-600 focus:ring-orange-500">
                            <span>Tampilkan</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Posisi Kiri-Kanan X (<span x-text="Math.round(layout[activeKey].x)"></span>%)</label>
                            <input type="range" min="0" max="100" step="0.5" x-model.number="layout[activeKey].x" class="w-full accent-orange-600">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Posisi Atas-Bawah Y (<span x-text="Math.round(layout[activeKey].y)"></span>%)</label>
                            <input type="range" min="0" max="100" step="0.5" x-model.number="layout[activeKey].y" class="w-full accent-orange-600">
                        </div>
                    </div>

                    <!-- QR Code Specific Controls -->
                    <template x-if="activeKey === 'qr_code'">
                        <div class="space-y-3 pt-1">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Ukuran QR Code (<span x-text="layout.qr_code.size"></span>% lebar)</label>
                                <input type="range" min="10" max="55" step="1" x-model.number="layout.qr_code.size" class="w-full accent-orange-600">
                            </div>
                            <label class="flex items-center gap-2 cursor-pointer font-bold text-slate-700">
                                <input type="checkbox" x-model="layout.qr_code.bg_white" class="rounded text-orange-600">
                                <span>Beri kotak putih di belakang QR (wajib untuk background gelap/ramai)</span>
                            </label>
                        </div>
                    </template>

                    <!-- Text Specific Controls -->
                    <template x-if="activeKey !== 'qr_code'">
                        <div class="space-y-3 pt-1">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-bold text-slate-600 mb-1">Ukuran Font (<span x-text="layout[activeKey].font_size"></span>px)</label>
                                    <input type="range" min="14" max="96" step="1" x-model.number="layout[activeKey].font_size" class="w-full accent-orange-600">
                                </div>
                                <div>
                                    <label class="block font-bold text-slate-600 mb-1">Warna Teks</label>
                                    <div class="flex items-center gap-2">
                                        <input type="color" x-model="layout[activeKey].color" class="w-9 h-8 p-0.5 rounded border border-slate-300 cursor-pointer">
                                        <input type="text" x-model="layout[activeKey].color" class="w-full px-2 py-1 rounded-lg border border-slate-300 font-mono text-[11px]">
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-3 pt-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold text-slate-600 mr-1">Perataan:</span>
                                    <button type="button" @click="layout[activeKey].align = 'left'" :class="layout[activeKey].align === 'left' ? 'bg-slate-800 text-white' : 'bg-white text-slate-600'" class="px-2 py-1 rounded border border-slate-300 text-[11px] font-bold">Kiri</button>
                                    <button type="button" @click="layout[activeKey].align = 'center'" :class="layout[activeKey].align === 'center' ? 'bg-slate-800 text-white' : 'bg-white text-slate-600'" class="px-2 py-1 rounded border border-slate-300 text-[11px] font-bold">Tengah</button>
                                    <button type="button" @click="layout[activeKey].align = 'right'" :class="layout[activeKey].align === 'right' ? 'bg-slate-800 text-white' : 'bg-white text-slate-600'" class="px-2 py-1 rounded border border-slate-300 text-[11px] font-bold">Kanan</button>
                                </div>

                                <label class="flex items-center gap-1.5 cursor-pointer font-bold text-slate-700">
                                    <input type="checkbox" x-model="layout[activeKey].bold" class="rounded text-orange-600">
                                    <span>Tebal (Bold)</span>
                                </label>
                            </div>
                        </div>
                    </template>
                </div>

                <button type="submit" class="w-full py-3 px-5 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-extrabold text-sm shadow-lg shadow-orange-600/30 transition">
                    💾 Simpan Desain E-Ticket
                </button>
            </div>
        </div>
    </form>
</div>

<script>
function eticketEditor(initialLayout, initialPreviewUrl, defaultLayout) {
    return {
        layout: initialLayout,
        defaultLayout: defaultLayout,
        previewUrl: initialPreviewUrl,
        elementOrder: ['qr_code', 'full_name', 'bib_number', 'category', 'jersey', 'ticket_code'],
        activeKey: 'qr_code',
        draggingKey: null,
        stageWidth: 500,

        init() {
            this.$nextTick(() => this.updateStageWidth());
            window.addEventListener('resize', () => this.updateStageWidth());
        },

        updateStageWidth() {
            if (this.$refs.stage) {
                this.stageWidth = this.$refs.stage.clientWidth || 500;
            }
        },

        onFileChange(event) {
            const file = event.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (e) => {
                this.previewUrl = e.target.result;
                this.$nextTick(() => this.updateStageWidth());
            };
            reader.readAsDataURL(file);
        },

        resetLayout() {
            this.layout = JSON.parse(JSON.stringify(this.defaultLayout));
        },

        startDrag(key, event) {
            this.activeKey = key;
            this.draggingKey = key;
            this.updateStageWidth();
        },

        onDrag(event) {
            if (!this.draggingKey || !this.$refs.stage) return;
            const rect = this.$refs.stage.getBoundingClientRect();
            if (!rect.width || !rect.height) return;

            let x = ((event.clientX - rect.left) / rect.width) * 100;
            let y = ((event.clientY - rect.top) / rect.height) * 100;

            x = Math.max(0, Math.min(100, Math.round(x * 2) / 2));
            y = Math.max(0, Math.min(100, Math.round(y * 2) / 2));

            this.layout[this.draggingKey].x = x;
            this.layout[this.draggingKey].y = y;
        },

        stopDrag() {
            this.draggingKey = null;
        },

        getElementWrapperStyle(key) {
            const cfg = this.layout[key];
            if (!cfg) return '';

            if (key === 'qr_code') {
                return `left: ${cfg.x}%; top: ${cfg.y}%; width: ${cfg.size}%; transform: translate(-50%, -50%);`;
            }

            let translateX = '-50%';
            if (cfg.align === 'left') translateX = '0%';
            if (cfg.align === 'right') translateX = '-100%';

            return `left: ${cfg.x}%; top: ${cfg.y}%; transform: translate(${translateX}, -50%);`;
        },

        getTextStyle(key) {
            const cfg = this.layout[key];
            const scale = this.stageWidth / 1080;
            const px = Math.max(8, Math.round(cfg.font_size * scale));

            return `font-size: ${px}px; color: ${cfg.color}; font-weight: ${cfg.bold ? '800' : '600'}; text-align: ${cfg.align}; font-family: 'Plus Jakarta Sans', sans-serif;`;
        },

        sampleText(key) {
            const samples = {
                full_name: 'BUDI SANTOSO',
                bib_number: '10K-0123',
                category: '{{ addslashes($event->ticketCategories->first()?->name ?? "10K Open Category") }}',
                jersey: 'Size L (Lengan Panjang)',
                ticket_code: 'TKT-DEMO99'
            };
            return samples[key] || '';
        }
    };
}
</script>
@endsection
