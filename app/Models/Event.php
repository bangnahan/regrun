<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property Carbon|null $race_date
 * @property string|null $start_time
 * @property string|null $location_name
 * @property string|null $location_address
 * @property string|null $location_map_url
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $contact_instagram
 * @property string|null $banner_image
 * @property string|null $hero_image
 * @property string|null $eticket_template_image
 * @property array<string, mixed>|null $eticket_layout
 * @property string|null $logo_image
 * @property string|null $primary_color
 * @property string|null $custom_domain
 * @property string|null $rpc_location
 * @property Carbon|null $rpc_start_date
 * @property Carbon|null $rpc_end_date
 * @property string|null $rpc_notes
 * @property bool $auto_generate_bib
 * @property bool $allow_jersey_options
 * @property bool $allow_singlet
 * @property bool $allow_long_sleeve
 * @property float $long_sleeve_price
 * @property bool $is_active
 * @property Carbon|null $registration_open_at
 * @property Carbon|null $registration_close_at
 * @property bool $is_default
 * @property string|null $tripay_merchant_code
 * @property string|null $tripay_api_key
 * @property string|null $tripay_private_key
 * @property string|null $mailketing_api_token
 * @property string|null $mailketing_sender_email
 * @property string|null $mailketing_sender_name
 * @property string|null $meta_pixel_id
 * @property string|null $meta_capi_token
 * @property string|null $meta_capi_test_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, TicketCategory> $ticketCategories
 * @property-read Collection<int, Transaction> $transactions
 * @property-read Collection<int, Participant> $participants
 * @property-read Collection<int, EventDomain> $domains
 */
class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'description',
        'venue_name',
        'venue_address',
        'race_date',
        'race_start_time',
        'rpc_start_date',
        'rpc_end_date',
        'rpc_location',
        'banner_image',
        'hero_image',
        'eticket_template_image',
        'eticket_layout',
        'logo_url',
        'primary_color',
        'secondary_color',
        'custom_css',
        'custom_domain',
        'auto_generate_bib',
        'allow_jersey_options',
        'allow_singlet',
        'allow_long_sleeve',
        'long_sleeve_price',
        'is_active',
        'registration_open_at',
        'registration_close_at',
        'is_default',
        'tripay_merchant_code',
        'tripay_api_key',
        'tripay_private_key',
        'mailketing_api_token',
        'mailketing_sender_email',
        'mailketing_sender_name',
        'meta_pixel_id',
        'meta_capi_token',
        'meta_capi_test_code',
    ];

    protected $casts = [
        'race_date' => 'date',
        'rpc_start_date' => 'date',
        'rpc_end_date' => 'date',
        'auto_generate_bib' => 'boolean',
        'allow_jersey_options' => 'boolean',
        'allow_singlet' => 'boolean',
        'allow_long_sleeve' => 'boolean',
        'long_sleeve_price' => 'decimal:2',
        'is_active' => 'boolean',
        'registration_open_at' => 'datetime',
        'registration_close_at' => 'datetime',
        'is_default' => 'boolean',
        'eticket_layout' => 'array',
    ];

    /**
     * @return HasMany<TicketCategory, $this>
     */
    public function ticketCategories(): HasMany
    {
        return $this->hasMany(TicketCategory::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @return HasManyThrough<Participant, Transaction, $this>
     */
    public function participants(): HasManyThrough
    {
        return $this->hasManyThrough(Participant::class, Transaction::class);
    }

    /**
     * @return HasMany<EventDomain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(EventDomain::class)->orderByDesc('is_primary');
    }

    /**
     * Get the primary domain for this event
     */
    public function getPrimaryDomain(): ?string
    {
        $primary = $this->domains()->where('is_primary', true)->where('is_active', true)->first();
        if ($primary) {
            return $primary->domain;
        }

        if ($this->custom_domain) {
            return $this->custom_domain;
        }

        $first = $this->domains()->where('is_active', true)->first();

        return $first?->domain;
    }

    /**
     * Resolve active event by slug, domain alias, custom_domain, or default
     */
    public static function getActiveEvent(?string $slug = null, ?string $domain = null): ?self
    {
        // 1. By Slug URL (e.g. /event/{slug})
        if ($slug) {
            $event = self::where('slug', $slug)->where('is_active', true)->first();
            if ($event) {
                return $event;
            }
        }

        // 2. By Host / Domain Name
        if ($domain) {
            $cleanDomain = EventDomain::normalizeDomain($domain);

            // A. Check in event_domains table
            $domainRecord = EventDomain::where('domain', $cleanDomain)
                ->where('is_active', true)
                ->with('event')
                ->first();

            if ($domainRecord && $domainRecord->event && $domainRecord->event->is_active) {
                return $domainRecord->event;
            }

            // B. Also check without/with leading 'www.'
            $altDomain = str_starts_with($cleanDomain, 'www.')
                ? substr($cleanDomain, 4)
                : 'www.'.$cleanDomain;

            $domainRecordAlt = EventDomain::where('domain', $altDomain)
                ->where('is_active', true)
                ->with('event')
                ->first();

            if ($domainRecordAlt && $domainRecordAlt->event && $domainRecordAlt->event->is_active) {
                return $domainRecordAlt->event;
            }

            // C. Fallback: Check custom_domain column in events table
            $byCustomDomain = self::where('custom_domain', $cleanDomain)
                ->orWhere('custom_domain', $altDomain)
                ->where('is_active', true)
                ->first();

            if ($byCustomDomain) {
                return $byCustomDomain;
            }
        }

        // 3. Fallback: Default event or first active event
        return self::where('is_default', true)->where('is_active', true)->first()
            ?? self::where('is_active', true)->first();
    }

    /**
     * Resolve Tripay credentials with event-level override or global fallback
     */
    public function getTripayCredentials(): array
    {
        $mode = SystemSetting::get('tripay_mode', SystemSetting::get('tripay_sandbox', true) ? 'sandbox' : 'production');
        $isSandbox = ($mode === 'sandbox');

        // Check if event has custom credentials
        if (! empty($this->tripay_merchant_code) && ! empty($this->tripay_api_key)) {
            return [
                'merchant_code' => $this->tripay_merchant_code,
                'api_key' => $this->tripay_api_key,
                'private_key' => $this->tripay_private_key,
                'is_custom' => true,
                'is_sandbox' => $isSandbox,
            ];
        }

        // Global system settings
        if ($isSandbox) {
            $merchant = (string) (SystemSetting::get('tripay_sandbox_merchant_code') ?: SystemSetting::get('tripay_merchant_code', config('services.tripay.merchant_code', 'T39430')));
            $apiKey = (string) (SystemSetting::get('tripay_sandbox_api_key') ?: SystemSetting::get('tripay_api_key', config('services.tripay.api_key', 'DEV-KTItaLxH6EY0VqEkbWrPFgkM8yunO9Btd7bMmNMi')));
            $privKey = (string) (SystemSetting::get('tripay_sandbox_private_key') ?: SystemSetting::get('tripay_private_key') ?: config('services.tripay.sandbox_private_key', ''));
        } else {
            $merchant = (string) (SystemSetting::get('tripay_prod_merchant_code') ?: SystemSetting::get('tripay_merchant_code', config('services.tripay.merchant_code', '')));
            $apiKey = (string) (SystemSetting::get('tripay_prod_api_key') ?: SystemSetting::get('tripay_api_key', config('services.tripay.api_key', '')));
            $privKey = (string) (SystemSetting::get('tripay_prod_private_key') ?: SystemSetting::get('tripay_private_key', config('services.tripay.private_key', '')));
        }

        return [
            'merchant_code' => $merchant,
            'api_key' => $apiKey,
            'private_key' => $privKey,
            'is_custom' => false,
            'is_sandbox' => $isSandbox,
        ];
    }

    /**
     * Resolve Mailketing credentials with event-level override or global fallback
     */
    public function getMailketingCredentials(): array
    {
        if (! empty($this->mailketing_api_token)) {
            return [
                'api_token' => $this->mailketing_api_token,
                'sender_email' => $this->mailketing_sender_email ?: SystemSetting::get('mailketing_sender_email', config('services.mailketing.sender_email', 'hi@jelatix.com')),
                'sender_name' => $this->mailketing_sender_name ?: ($this->title.' Organizing Team'),
                'is_custom' => true,
            ];
        }

        return [
            'api_token' => (string) SystemSetting::get('mailketing_api_token', config('services.mailketing.api_token', '')),
            'sender_email' => (string) SystemSetting::get('mailketing_sender_email', config('services.mailketing.sender_email', 'hi@jelatix.com')),
            'sender_name' => (string) SystemSetting::get('mailketing_sender_name', config('services.mailketing.sender_name', 'Panitia Event Lari')),
            'is_custom' => false,
        ];
    }

    /**
     * Get the resolved public URL for the hero image.
     * Falls back to banner_image if hero_image is not set.
     */
    public function getHeroImageUrlAttribute(): ?string
    {
        $image = $this->hero_image ?: $this->banner_image;
        if (empty($image)) {
            return null;
        }

        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
            return $image;
        }

        return asset($image);
    }

    /**
     * Determine if this event has Meta Pixel configured.
     */
    public function hasMetaPixel(): bool
    {
        return ! empty($this->meta_pixel_id);
    }

    /**
     * Determine if this event has Meta Conversions API (CAPI) configured.
     */
    public function hasMetaCapi(): bool
    {
        return ! empty($this->meta_pixel_id) && ! empty($this->meta_capi_token);
    }

    /**
     * Get the resolved public URL for the custom E-Ticket background template.
     */
    public function getEticketTemplateUrlAttribute(): ?string
    {
        if (empty($this->eticket_template_image)) {
            return null;
        }

        if (str_starts_with($this->eticket_template_image, 'http://') || str_starts_with($this->eticket_template_image, 'https://')) {
            return $this->eticket_template_image;
        }

        return asset($this->eticket_template_image);
    }

    /**
     * Default E-Ticket element layout configuration (percentage coordinates on template).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaultEticketLayout(): array
    {
        return [
            'qr_code' => [
                'label' => 'QR Code',
                'enabled' => true,
                'x' => 50,
                'y' => 42,
                'size' => 26,
                'bg_white' => true,
            ],
            'full_name' => [
                'label' => 'Nama Peserta',
                'enabled' => true,
                'x' => 50,
                'y' => 62,
                'font_size' => 36,
                'color' => '#0f172a',
                'align' => 'center',
                'bold' => true,
            ],
            'bib_number' => [
                'label' => 'Nomor BIB',
                'enabled' => true,
                'x' => 50,
                'y' => 69,
                'font_size' => 44,
                'color' => '#ea580c',
                'align' => 'center',
                'bold' => true,
            ],
            'category' => [
                'label' => 'Kategori Lomba',
                'enabled' => true,
                'x' => 50,
                'y' => 76,
                'font_size' => 28,
                'color' => '#334155',
                'align' => 'center',
                'bold' => true,
            ],
            'jersey' => [
                'label' => 'Size & Model Jersey',
                'enabled' => true,
                'x' => 50,
                'y' => 82,
                'font_size' => 26,
                'color' => '#0f172a',
                'align' => 'center',
                'bold' => false,
            ],
            'ticket_code' => [
                'label' => 'Kode Tiket',
                'enabled' => true,
                'x' => 50,
                'y' => 88,
                'font_size' => 22,
                'color' => '#64748b',
                'align' => 'center',
                'bold' => false,
            ],
        ];
    }

    /**
     * Get resolved E-Ticket layout merged with defaults.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getResolvedEticketLayout(): array
    {
        $defaults = self::defaultEticketLayout();
        $saved = is_array($this->eticket_layout) ? $this->eticket_layout : [];

        foreach ($defaults as $key => $defaultConfig) {
            if (isset($saved[$key]) && is_array($saved[$key])) {
                $defaults[$key] = array_merge($defaultConfig, $saved[$key]);
            }
        }

        return $defaults;
    }

    /**
     * Get the current registration status: 'inactive', 'upcoming', 'closed', or 'open'.
     */
    public function getRegistrationStatus(): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        $now = now();

        if ($this->registration_open_at && $now->lt($this->registration_open_at)) {
            return 'upcoming';
        }

        if ($this->registration_close_at && $now->gt($this->registration_close_at)) {
            return 'closed';
        }

        return 'open';
    }

    public function isRegistrationUpcoming(): bool
    {
        return $this->getRegistrationStatus() === 'upcoming';
    }

    public function isRegistrationClosed(): bool
    {
        return $this->getRegistrationStatus() === 'closed';
    }

    public function isRegistrationOpen(): bool
    {
        return $this->getRegistrationStatus() === 'open';
    }

    /**
     * Check whether an active registration session is allowed to proceed to checkout/payment.
     * Grants a 60-minute grace period after registration_close_at if the session started before closing.
     */
    public function canAcceptSessionRegistration(?int $startedAtTimestamp = null): bool
    {
        if (! $this->is_active || $this->isRegistrationUpcoming()) {
            return false;
        }

        if ($this->isRegistrationOpen()) {
            return true;
        }

        // Registration is past close time: allow 60-minute grace period for sessions started before close
        if ($this->registration_close_at && $startedAtTimestamp) {
            $startedBeforeClose = $startedAtTimestamp <= $this->registration_close_at->timestamp;
            $withinGracePeriod = now()->lte($this->registration_close_at->copy()->addMinutes(60));

            return $startedBeforeClose && $withinGracePeriod;
        }

        return false;
    }
}
