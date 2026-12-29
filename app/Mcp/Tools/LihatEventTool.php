<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Lihat detail satu event: jadwal, status, dan seluruh kategori tiket beserta kuota.')]
#[Name('lihat-event')]
class LihatEventTool extends Tool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'event' => 'required|string',
        ], [
            'event.required' => 'Sebutkan id atau slug event yang ingin dilihat.',
        ]);

        $event = $this->resolveEvent($validated['event']);

        if (! $event) {
            return Response::error('Event "'.$validated['event'].'" tidak ditemukan.');
        }

        $header = sprintf(
            "Event #%d: %s\nStatus: %s | Pendaftaran: %s\nSlug: %s | Race: %s %s\nVenue: %s\nBuka: %s | Tutup: %s",
            $event->id, $event->title,
            $event->is_active ? 'TAYANG' : 'DRAF',
            $event->getRegistrationStatus(),
            $event->slug,
            optional($event->race_date)->format('d M Y') ?? '-',
            $event->race_start_time ?? '',
            $event->venue_name ?? '-',
            optional($event->registration_open_at)->format('d M Y H:i') ?? 'tidak diatur',
            optional($event->registration_close_at)->format('d M Y H:i') ?? 'tidak diatur',
        );

        $cats = $event->ticketCategories()->orderBy('sort_order')->get()->map(function ($c): string {
            return sprintf(
                '  - #%d %s (%s) — Rp %s — kuota %d, terjual %d, dipesan %d, sisa %d — %s — jersey: %s',
                $c->id, $c->name, $c->code, number_format((float) $c->price, 0, ',', '.'),
                $c->quota, $c->sold_count, $c->reserved_count, $c->remaining_quota,
                $c->is_active ? 'aktif' : 'nonaktif',
                $c->include_jersey ? 'ya' : 'tidak'
            );
        })->implode("\n");

        return Response::text($header."\n\nKategori tiket:\n".($cats ?: '  (belum ada kategori)'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('Id angka atau slug event.')->required(),
        ];
    }

    private function resolveEvent(string $key): ?Event
    {
        return ctype_digit($key)
            ? Event::find((int) $key)
            : Event::where('slug', $key)->first();
    }
}
