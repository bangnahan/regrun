<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Buat event baru (selalu tersimpan sebagai DRAF) atau ubah event yang ada. Tidak menayangkan event; gunakan atur-status-event untuk itu.')]
#[Name('simpan-event')]
class SimpanEventTool extends Tool
{
    public function handle(Request $request): Response
    {
        $existing = null;
        if ($request->get('id')) {
            $existing = Event::find((int) $request->get('id'));
            if (! $existing) {
                return Response::error('Event dengan id '.$request->get('id').' tidak ditemukan.');
            }
        }

        $slugRule = ['nullable', 'string', 'max:100', 'alpha_dash',
            Rule::unique('events', 'slug')->ignore($existing?->id)];

        $validated = $request->validate([
            'id' => 'nullable|integer',
            'title' => ($existing ? 'nullable' : 'required').'|string|max:200',
            'slug' => $existing ? $slugRule : array_map(fn ($r) => $r === 'nullable' ? 'required' : $r, $slugRule),
            'race_date' => ($existing ? 'nullable' : 'required').'|date',
            'race_start_time' => ($existing ? 'nullable' : 'required').'|string|max:20',
            'venue_name' => ($existing ? 'nullable' : 'required').'|string|max:200',
            'venue_address' => 'nullable|string',
            'description' => 'nullable|string',
            'registration_open_at' => 'nullable|date',
            'registration_close_at' => 'nullable|date|after:registration_open_at',
        ], [
            'title.required' => 'Judul event wajib diisi.',
            'slug.required' => 'Slug URL event wajib diisi (huruf, angka, strip).',
            'slug.unique' => 'Slug itu sudah dipakai event lain.',
            'race_date.required' => 'Tanggal race wajib diisi.',
            'venue_name.required' => 'Nama venue wajib diisi.',
            'registration_close_at.after' => 'Waktu tutup harus setelah waktu buka pendaftaran.',
        ]);

        $data = collect($validated)->except('id')->filter(fn ($v) => $v !== null)->all();

        if ($existing) {
            $existing->update($data);
            $event = $existing->fresh();
            $verb = 'diperbarui';
        } else {
            $data['slug'] = Str::slug($data['slug']);
            $data['is_active'] = false; // DRAF: tidak langsung tayang
            $event = Event::create($data);
            $verb = 'dibuat sebagai DRAF';
        }

        $catatan = $event->is_active
            ? 'Event sedang TAYANG — perubahan langsung terlihat pengunjung.'
            : 'Event berstatus DRAF (belum tayang). Minta "tayangkan" lewat atur-status-event bila sudah siap.';

        return Response::text(sprintf(
            "Event '%s' (#%d, slug: %s) berhasil %s.\nRace: %s %s | Venue: %s\n%s",
            $event->title, $event->id, $event->slug, $verb,
            optional($event->race_date)->format('d M Y') ?? '-', $event->race_start_time,
            $event->venue_name, $catatan
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Id event untuk mengubah. Kosongkan untuk membuat event baru.'),
            'title' => $schema->string()->description('Judul event. Wajib saat membuat baru.'),
            'slug' => $schema->string()->description('Slug URL (huruf/angka/strip), unik. Wajib saat membuat baru.'),
            'race_date' => $schema->string()->description('Tanggal race, format YYYY-MM-DD. Wajib saat membuat baru.'),
            'race_start_time' => $schema->string()->description('Jam flag-off, mis. "06:00". Wajib saat membuat baru.'),
            'venue_name' => $schema->string()->description('Nama lokasi/venue. Wajib saat membuat baru.'),
            'venue_address' => $schema->string()->description('Alamat lengkap venue.'),
            'description' => $schema->string()->description('Deskripsi event.'),
            'registration_open_at' => $schema->string()->description('Waktu buka pendaftaran, format YYYY-MM-DD HH:MM (WIB).'),
            'registration_close_at' => $schema->string()->description('Waktu tutup pendaftaran, format YYYY-MM-DD HH:MM (WIB).'),
        ];
    }
}
