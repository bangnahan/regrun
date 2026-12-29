<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Tayangkan atau draf-kan (sembunyikan) sebuah event. Pakai hanya bila pengguna jelas minta event ditayangkan atau ditutup.')]
#[Name('atur-status-event')]
class AturStatusEventTool extends Tool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'event' => 'required|string',
            'status' => 'required|in:tayang,draf',
        ], [
            'event.required' => 'Sebutkan id atau slug event.',
            'status.required' => 'Tentukan status: "tayang" atau "draf".',
            'status.in' => 'Status harus "tayang" atau "draf".',
        ]);

        $event = ctype_digit($validated['event'])
            ? Event::find((int) $validated['event'])
            : Event::where('slug', $validated['event'])->first();

        if (! $event) {
            return Response::error('Event "'.$validated['event'].'" tidak ditemukan.');
        }

        $tayang = $validated['status'] === 'tayang';
        $event->update(['is_active' => $tayang]);

        return Response::text(sprintf(
            "Event '%s' (#%d) sekarang %s.%s",
            $event->title, $event->id,
            $tayang ? 'TAYANG dan terlihat pengunjung' : 'DRAF (disembunyikan dari pengunjung)',
            $tayang ? ' Pastikan jadwal, kategori, dan harga sudah benar.' : ''
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('Id angka atau slug event.')->required(),
            'status' => $schema->string()->description('"tayang" untuk menayangkan, "draf" untuk menyembunyikan.')->required(),
        ];
    }
}
