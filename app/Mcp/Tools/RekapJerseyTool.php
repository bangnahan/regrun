<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use App\Models\JerseySize;
use App\Models\Participant;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Rekap jersey pabrik untuk peserta LUNAS: jumlah per ukuran dan model lengan, dipakai untuk produksi. Hanya membaca data.')]
#[Name('rekap-jersey')]
class RekapJerseyTool extends Tool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'event' => 'required|string',
            'jersey_type' => 'nullable|in:all,short,long,singlet',
        ], [
            'event.required' => 'Sebutkan id atau slug event.',
            'jersey_type.in' => 'jersey_type harus salah satu: all, short, long, singlet.',
        ]);

        $event = ctype_digit($validated['event'])
            ? Event::find((int) $validated['event'])
            : Event::where('slug', $validated['event'])->first();

        if (! $event) {
            return Response::error('Event "'.$validated['event'].'" tidak ditemukan.');
        }

        $type = $validated['jersey_type'] ?? 'all';
        $sizes = JerseySize::orderBy('sort_order')->get();
        $base = Participant::whereHas('transaction', fn ($q) => $q->where('event_id', $event->id)->where('status', 'PAID'));

        $typeTotals = [];
        foreach (['short' => 'Lengan Pendek', 'long' => 'Lengan Panjang', 'singlet' => 'Singlet'] as $k => $label) {
            if ($type === 'all' || $type === $k) {
                $typeTotals[$label] = (clone $base)->where('jersey_type', $k)->count();
            }
        }

        $rows = [];
        $sizeTotals = [];
        $overall = 0;
        foreach ($sizes as $s) {
            $q = (clone $base)->where('jersey_size_id', $s->id);
            if ($type !== 'all') {
                $q->where('jersey_type', $type);
            }
            $count = $q->count();
            $sizeTotals[$s->size_code] = $count;
            $overall += $count;
        }

        $sizeLine = collect($sizeTotals)->map(fn ($n, $code) => "$code: $n")->implode(' | ');
        $typeLine = collect($typeTotals)->map(fn ($n, $label) => "$label: $n")->implode(' | ');

        $text = sprintf(
            "Rekap jersey — %s (filter model: %s)\nHanya peserta LUNAS.\n\nPer ukuran:\n  %s\n\nPer model lengan:\n  %s\n\nTotal jersey: %d",
            $event->title, $type, $sizeLine ?: '-', $typeLine ?: '-', $overall
        );

        return Response::text($text);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('Id angka atau slug event.')->required(),
            'jersey_type' => $schema->string()->description('Filter model lengan: all (default), short, long, atau singlet.'),
        ];
    }
}
