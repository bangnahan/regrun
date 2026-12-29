<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $event_id
 * @property string $invoice_number
 * @property string|null $tripay_reference
 * @property string|null $tripay_merchant_ref
 * @property string $buyer_name
 * @property string $buyer_email
 * @property string $buyer_phone
 * @property float $subtotal
 * @property float $fee_amount
 * @property float $grand_total
 * @property string|null $payment_method
 * @property string|null $payment_channel_code
 * @property string|null $tripay_checkout_url
 * @property string|null $tripay_pay_code
 * @property string|null $tripay_qr_url
 * @property string $status
 * @property Carbon|null $paid_at
 * @property Carbon|null $expires_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $meta_fbp
 * @property string|null $meta_fbc
 * @property Carbon|null $capi_purchase_sent_at
 * @property string|null $capi_purchase_response
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Event $event
 * @property-read Collection<int, TransactionItem> $items
 * @property-read Collection<int, Participant> $participants
 * @property-read Collection<int, PaymentLog> $paymentLogs
 * @property-read Collection<int, EmailLog> $emailLogs
 */
class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'invoice_number',
        'tripay_reference',
        'tripay_merchant_ref',
        'buyer_name',
        'buyer_email',
        'buyer_phone',
        'subtotal',
        'fee_amount',
        'grand_total',
        'payment_method',
        'payment_channel_code',
        'tripay_checkout_url',
        'tripay_pay_code',
        'tripay_qr_url',
        'status',
        'paid_at',
        'expires_at',
        'ip_address',
        'user_agent',
        'meta_fbp',
        'meta_fbc',
        'capi_purchase_sent_at',
        'capi_purchase_response',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'paid_at' => 'datetime',
        'expires_at' => 'datetime',
        'capi_purchase_sent_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<TransactionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    /**
     * @return HasMany<Participant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    /**
     * @return HasMany<PaymentLog, $this>
     */
    public function paymentLogs(): HasMany
    {
        return $this->hasMany(PaymentLog::class);
    }

    /**
     * @return HasMany<EmailLog, $this>
     */
    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'PAID';
    }

    public function isExpired(): bool
    {
        return $this->status === 'EXPIRED' || ($this->status === 'UNPAID' && $this->expires_at && now()->gt($this->expires_at));
    }

    /**
     * Ubah status ke PAID dan pindahkan kuota ke `sold_count` secara atomik.
     *
     * Reservasi hanya dipegang selama UNPAID. Bila transaksi sudah EXPIRED/FAILED,
     * reservasinya sudah dilepas, jadi pembayaran terlambat cukup menambah
     * `sold_count` — mengurangi lagi membuat `reserved_count` negatif dan kuota
     * terlihat lebih besar dari aslinya (oversell). Baris dikunci supaya dua
     * callback bersamaan tidak sama-sama melihat status lama.
     *
     * @param  array<string, mixed>  $attributes  Kolom tambahan, mis. `tripay_reference`.
     * @return bool true bila transisi terjadi; false bila sudah PAID atau REFUNDED (callback ulang tidak membatalkan refund).
     */
    public function markAsPaid(array $attributes = []): bool
    {
        $transitioned = DB::transaction(function () use ($attributes): bool {
            $locked = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['PAID', 'REFUNDED'], true)) {
                return false;
            }

            $wasHoldingReservation = $locked->status === 'UNPAID';
            $locked->update(array_merge(['status' => 'PAID', 'paid_at' => now()], $attributes));

            foreach ($locked->items as $item) {
                if ($wasHoldingReservation) {
                    $item->ticketCategory->decrement('reserved_count', $item->quantity);
                }
                $item->ticketCategory->increment('sold_count', $item->quantity);
            }

            return true;
        });

        $this->refresh();

        return $transitioned;
    }

    /**
     * Ubah UNPAID ke EXPIRED/FAILED dan lepas reservasinya, sekali saja.
     *
     * Dikunci dengan alasan yang sama seperti markAsPaid(): callback PAID dan
     * EXPIRED yang datang bersamaan tidak boleh sama-sama mengurangi reservasi.
     *
     * @return bool true bila reservasi dilepas; false bila status sudah bukan UNPAID.
     */
    public function releaseReservation(string $newStatus): bool
    {
        $released = DB::transaction(function () use ($newStatus): bool {
            $locked = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'UNPAID') {
                return false;
            }

            $locked->update(['status' => $newStatus]);
            foreach ($locked->items as $item) {
                $item->ticketCategory->decrement('reserved_count', $item->quantity);
            }

            return true;
        });

        $this->refresh();

        return $released;
    }

    /**
     * Ubah status PAID ke REFUNDED secara atomik dan kembalikan kuota (`sold_count`).
     *
     * @return bool true bila transisi terjadi; false bila status bukan PAID.
     */
    public function markAsRefunded(): bool
    {
        $refunded = DB::transaction(function (): bool {
            $locked = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'PAID') {
                return false;
            }

            $locked->update(['status' => 'REFUNDED']);

            foreach ($locked->items as $item) {
                $cat = $item->ticketCategory()->lockForUpdate()->first();
                if ($cat) {
                    $decrementBy = min((int) $cat->sold_count, (int) $item->quantity);
                    if ($decrementBy > 0) {
                        $cat->decrement('sold_count', $decrementBy);
                    }
                }
            }

            return true;
        });

        $this->refresh();

        return $refunded;
    }
}
