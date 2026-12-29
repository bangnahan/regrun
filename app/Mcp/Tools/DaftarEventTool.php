<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Daftar semua event lari beserta status tayang, jadwal pendaftaran, dan ringkasan kuota.')]
#[Name('daftar-event')]
class DaftarEventTool extends Tool
{
    public function handle(Request $request): Response
    {
        $events = Event::withCount('ticketCategories')->orderByDesc('race_date')->get();

        if ($events->isEmpty()) {
            return Response::text('Belum ada event.');
        }

        $lines = $events->map(function (Event $e): string {
            $tayang = $e->is_active ? 'TAYANG' : 'DRAF';
            $reg = $e->getRegistrationStatus();
            $kuota = (int) $e->ticketCategories()->sum('quota');
            $terjual = (int) $e->ticketCategories()->sum('sold_count');

            return sprintf(
                '#%d [%s] %s (slug: %s) — race %s — pendaftaran: %s — %d kategori — terjual %d/%d',
                $e->id, $tayang, $e->title, $e->slug,
                optional($e->race_date)->format('d M Y') ?? '-',
                $reg, $e->ticket_categories_count, $terjual, $kuota
            );
        })->implode("\n");

        return Response::text('Daftar event ('.$events->count()."):\n".$lines);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
