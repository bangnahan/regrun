<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use App\Models\Participant;
use App\Models\Transaction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Ringkasan penjualan sebuah event: jumlah transaksi lunas, pendapatan, dan jumlah peserta. Hanya membaca data.')]
#[Name('ringkasan-penjualan')]
class RingkasanPenjualanTool extends Tool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate(['event' => 'required|string'], [
            'event.required' => 'Sebutkan id atau slug event.',
        ]);

        $event = ctype_digit($validated['event'])
            ? Event::find((int) $validated['event'])
            : Event::where('slug', $validated['event'])->first();

        if (! $event) {
            return Response::error('Event "'.$validated['event'].'" tidak ditemukan.');
        }

        $paid = Transaction::where('event_id', $event->id)->where('status', 'PAID');
        $revenue = (float) (clone $paid)->sum('subtotal');
        $paidCount = (clone $paid)->count();
        $unpaid = Transaction::where('event_id', $event->id)->where('status', 'UNPAID')->count();
        $refunded = Transaction::where('event_id', $event->id)->where('status', 'REFUNDED')->count();
        $participants = Participant::whereHas('transaction', fn ($q) => $q->where('event_id', $event->id)->where('status', 'PAID'))->count();

        $perCat = $event->ticketCategories()->orderBy('sort_order')->get()->map(function ($c): string {
            return sprintf('  - %s (%s): terjual %d dari kuota %d', $c->name, $c->code, $c->sold_count, $c->quota);
        })->implode("\n");

        $text = sprintf(
            "Ringkasan penjualan — %s\n\nTransaksi lunas: %d\nPendapatan (subtotal lunas): Rp %s\nPeserta lunas: %d\nTransaksi belum bayar: %d | Refund: %d\n\nPer kategori:\n%s",
            $event->title, $paidCount, number_format($revenue, 0, ',', '.'),
            $participants, $unpaid, $refunded, $perCat ?: '  (tidak ada kategori)'
        );

        return Response::text($text);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('Id angka atau slug event.')->required(),
        ];
    }
}
