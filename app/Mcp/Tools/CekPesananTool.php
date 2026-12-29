<?php

namespace App\Mcp\Tools;

use App\Models\Transaction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Description('Cek satu pesanan berdasarkan nomor invoice: status pembayaran, pembeli, item, dan peserta. Hanya membaca data.')]
#[Name('cek-pesanan')]
class CekPesananTool extends Tool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'invoice' => 'required|string|max:60',
        ], [
            'invoice.required' => 'Sebutkan nomor invoice pesanan (mis. INV-20261229-ABCDE).',
        ]);

        $trx = Transaction::with(['event', 'items.ticketCategory', 'participants.jerseySize', 'participants.ticketCategory'])
            ->where('invoice_number', $validated['invoice'])
            ->orWhere('tripay_merchant_ref', $validated['invoice'])
            ->first();

        if (! $trx) {
            return Response::error('Pesanan "'.$validated['invoice'].'" tidak ditemukan.');
        }

        $items = $trx->items->map(fn ($i): string => sprintf(
            '  - %s x%d @ Rp %s',
            $i->ticketCategory->name ?? '-', $i->quantity, number_format((float) $i->unit_price, 0, ',', '.')
        ))->implode("\n");

        $peserta = $trx->participants->map(fn ($p): string => sprintf(
            '  - %s | BIB %s | %s | jersey %s %s',
            $p->full_name, $p->bib_number ?: '(belum)',
            $p->ticketCategory->name ?? '-',
            $p->jerseySize->size_code ?? '-', $p->jersey_type_label
        ))->implode("\n");

        $text = sprintf(
            "Pesanan %s\nEvent: %s\nStatus: %s | Metode: %s\nPembeli: %s (%s, %s)\nSubtotal: Rp %s | Total: Rp %s\nDibuat: %s | Lunas: %s\n\nItem:\n%s\n\nPeserta:\n%s",
            $trx->invoice_number,
            $trx->event->title ?? '-',
            $trx->status, $trx->payment_method ?? '-',
            $trx->buyer_name, $trx->buyer_email, $trx->buyer_phone,
            number_format((float) $trx->subtotal, 0, ',', '.'),
            number_format((float) $trx->grand_total, 0, ',', '.'),
            optional($trx->created_at)->format('d M Y H:i') ?? '-',
            optional($trx->paid_at)->format('d M Y H:i') ?? 'belum',
            $items ?: '  -', $peserta ?: '  -'
        );

        return Response::text($text);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice' => $schema->string()->description('Nomor invoice atau merchant_ref pesanan.')->required(),
        ];
    }
}
