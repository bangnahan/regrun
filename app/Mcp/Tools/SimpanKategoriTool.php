<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use App\Models\TicketCategory;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Buat atau ubah kategori tiket pada sebuah event (nama, kode, harga, kuota, early bird, jersey).')]
#[Name('simpan-kategori')]
class SimpanKategoriTool extends Tool
{
    public function handle(Request $request): Response
    {
        $category = null;
        if ($request->get('id')) {
            $category = TicketCategory::find((int) $request->get('id'));
            if (! $category) {
                return Response::error('Kategori dengan id '.$request->get('id').' tidak ditemukan.');
            }
        }

        $validated = $request->validate([
            'id' => 'nullable|integer',
            'event' => ($category ? 'nullable' : 'required').'|string',
            'name' => ($category ? 'nullable' : 'required').'|string|max:100',
            'code' => ($category ? 'nullable' : 'required').'|string|max:20',
            'price' => ($category ? 'nullable' : 'required').'|numeric|min:0',
            'quota' => ($category ? 'nullable' : 'required').'|integer|min:0',
            'early_bird_price' => 'nullable|numeric|min:0',
            'early_bird_end_date' => 'nullable|date',
            'min_age' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
            'include_jersey' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ], [
            'event.required' => 'Sebutkan id atau slug event untuk kategori baru.',
            'name.required' => 'Nama kategori wajib diisi.',
            'code.required' => 'Kode kategori wajib diisi.',
            'price.required' => 'Harga wajib diisi (0 untuk gratis).',
            'quota.required' => 'Kuota wajib diisi.',
        ]);

        if (! $category) {
            $event = ctype_digit($validated['event'])
                ? Event::find((int) $validated['event'])
                : Event::where('slug', $validated['event'])->first();
            if (! $event) {
                return Response::error('Event "'.$validated['event'].'" tidak ditemukan.');
            }
        }

        $data = collect($validated)->except(['id', 'event'])->filter(fn ($v) => $v !== null)->all();
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        if ($category) {
            $category->update($data);
            $category = $category->fresh();
            $verb = 'diperbarui';
        } else {
            $data['name'] ??= '';
            $category = $event->ticketCategories()->create(array_merge([
                'is_active' => true,
                'include_jersey' => true,
                'min_age' => 12,
                'sort_order' => 0,
            ], $data));
            $verb = 'dibuat';
        }

        return Response::text(sprintf(
            "Kategori '%s' (%s) berhasil %s pada event #%d.\nHarga Rp %s | Kuota %d | %s | jersey: %s",
            $category->name, $category->code, $verb, $category->event_id,
            number_format((float) $category->price, 0, ',', '.'), $category->quota,
            $category->is_active ? 'aktif' : 'nonaktif',
            $category->include_jersey ? 'ya' : 'tidak'
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Id kategori untuk mengubah. Kosongkan untuk membuat baru.'),
            'event' => $schema->string()->description('Id atau slug event. Wajib saat membuat kategori baru.'),
            'name' => $schema->string()->description('Nama kategori, mis. "5K Fun Run". Wajib saat baru.'),
            'code' => $schema->string()->description('Kode singkat, mis. "5K". Wajib saat baru.'),
            'price' => $schema->integer()->description('Harga dalam rupiah (0 untuk gratis). Wajib saat baru.'),
            'quota' => $schema->integer()->description('Kuota tiket. Wajib saat baru.'),
            'early_bird_price' => $schema->integer()->description('Harga early bird (opsional).'),
            'early_bird_end_date' => $schema->string()->description('Batas early bird, YYYY-MM-DD (opsional).'),
            'min_age' => $schema->integer()->description('Usia minimum peserta (opsional).'),
            'is_active' => $schema->boolean()->description('Apakah kategori dijual. Default true saat baru.'),
            'include_jersey' => $schema->boolean()->description('Apakah kategori ini dapat jersey. Default true.'),
            'sort_order' => $schema->integer()->description('Urutan tampil (opsional).'),
        ];
    }
}
