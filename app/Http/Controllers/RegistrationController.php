<?php

namespace App\Http\Controllers;

use App\Jobs\SendInvoiceEmail;
use App\Jobs\SendMetaPurchaseEvent;
use App\Jobs\SendPendingPaymentEmail;
use App\Jobs\SendTicketEmail;
use App\Models\Event;
use App\Models\EventDomain;
use App\Models\JerseySize;
use App\Models\Participant;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Services\MailketingService;
use App\Services\MetaCapiService;
use App\Services\TripayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RegistrationController extends Controller
{
    /**
     * Batas total tiket dalam satu pesanan.
     *
     * Tanpa batas, satu permintaan anonim bisa mereservasi seluruh kuota
     * (event gratis: langsung terjual permanen). 10 cukup untuk pendaftaran
     * rombongan keluarga/komunitas; pesanan lebih besar lewat panitia.
     */
    public const MAX_TICKETS_PER_ORDER = 10;

    protected TripayService $tripayService;

    protected MailketingService $mailketingService;

    protected MetaCapiService $metaCapiService;

    public function __construct(TripayService $tripayService, MailketingService $mailketingService, MetaCapiService $metaCapiService)
    {
        $this->tripayService = $tripayService;
        $this->mailketingService = $mailketingService;
        $this->metaCapiService = $metaCapiService;
    }

    /**
     * Step 1: Select tickets and quantities
     */
    public function index(Request $request, ?string $slug = null)
    {
        $event = Event::getActiveEvent($slug, $request->getHost());

        if (! $event) {
            abort(404, 'Event lari tidak ditemukan atau pendaftaran belum dibuka.');
        }

        $categories = $event->ticketCategories()->where('is_active', true)->get();

        return view('registration.step1_tickets', compact('event', 'categories'));
    }

    /**
     * Step 2: Input participant details for each selected ticket
     */
    public function stepParticipants(Request $request)
    {
        // Support GET method (page refresh, browser back, or validation redirect)
        if ($request->isMethod('get')) {
            $eventId = session('registration_event_id');
            $selectedTickets = session('registration_tickets');

            if (! $eventId || empty($selectedTickets)) {
                return redirect()->route('register.index')->with('info', 'Silakan pilih tiket terlebih dahulu untuk melanjutkan pendaftaran.');
            }

            $event = Event::findOrFail($eventId);
            if (! $event->canAcceptSessionRegistration(session('registration_started_at'))) {
                session()->forget(['registration_tickets', 'registration_participants', 'registration_event_id', 'registration_started_at']);

                return redirect()->route('register.event', ['slug' => $event->slug])->with('error', 'Pendaftaran untuk event ini belum dibuka atau telah ditutup.');
            }
            $totalQuantity = 0;
            foreach ($selectedTickets as $item) {
                $totalQuantity += (int) ($item['quantity'] ?? 0);
            }

            if (JerseySize::count() === 0) {
                self::ensureDefaultJerseySizes();
            }

            $sessionParticipants = session('registration_participants', []);
            $jerseySizes = JerseySize::where('is_available', true)->orderBy('sort_order')->get();

            return view('registration.step2_participants', compact('event', 'selectedTickets', 'totalQuantity', 'jerseySizes', 'sessionParticipants'));
        }

        $maxTickets = self::MAX_TICKETS_PER_ORDER;
        $request->validate([
            'event_id' => 'required|exists:events,id',
            'tickets' => 'required|array',
            'tickets.*' => "nullable|integer|min:0|max:{$maxTickets}",
        ], [
            'tickets.*.integer' => 'Jumlah tiket harus berupa angka bulat.',
            'tickets.*.min' => 'Jumlah tiket tidak boleh negatif.',
            'tickets.*.max' => "Maksimal {$maxTickets} tiket per pesanan.",
        ]);

        $event = Event::findOrFail($request->event_id);

        if ($event->isRegistrationUpcoming()) {
            $openAt = $event->registration_open_at?->format('d F Y, H:i');

            return back()->with('error', "Pendaftaran belum dibuka. Pendaftaran akan dibuka pada {$openAt} WIB.");
        }

        if (! $event->isRegistrationOpen()) {
            return back()->with('error', 'Maaf, pendaftaran untuk event ini sudah ditutup.');
        }

        // Security & Tenant Isolation: Validate that if domain is bound to an event, event_id must match
        $currentEvent = $request->attributes->get('currentEvent') ?? (app()->bound('currentEvent') ? app('currentEvent') : null);
        if ($currentEvent && (int) $request->event_id !== (int) $currentEvent->id) {
            $cleanHost = EventDomain::normalizeDomain($request->getHost());
            $isDedicatedDomain = EventDomain::where('domain', $cleanHost)->exists()
                || Event::where('custom_domain', $cleanHost)->exists();

            if ($isDedicatedDomain) {
                abort(403, 'Akses ditolak: ID Event ('.$request->event_id.') tidak sesuai dengan domain resmi event ini ('.$currentEvent->title.').');
            }
        }

        $ticketsInput = $request->tickets; // [category_id => quantity]

        $selectedTickets = [];
        $totalQuantity = 0;

        foreach ($ticketsInput as $categoryId => $qty) {
            $qty = (int) $qty;
            if ($qty > 0) {
                $category = TicketCategory::where('event_id', $event->id)->findOrFail($categoryId);

                if (! $category->is_active) {
                    return back()->with('error', "Maaf, penjualan tiket {$category->name} sudah ditutup.");
                }

                // Verify quota availability
                if ($category->remaining_quota < $qty) {
                    return back()->with('error', "Maaf, sisa kuota untuk {$category->name} hanya tersisa {$category->remaining_quota} tiket.");
                }

                $selectedTickets[] = [
                    'category_id' => $category->id,
                    'category_name' => $category->name,
                    'category_code' => $category->code,
                    'category' => [
                        'id' => $category->id,
                        'name' => $category->name,
                        'code' => $category->code,
                    ],
                    'quantity' => $qty,
                    'price' => $category->current_price,
                    'include_jersey' => (bool) ($category->include_jersey ?? true),
                ];
                $totalQuantity += $qty;
            }
        }

        if ($totalQuantity <= 0) {
            return back()->with('error', 'Silakan pilih minimal 1 tiket untuk melanjutkan.');
        }

        // Batas per kategori saja bisa diakali dengan memecah ke banyak kategori.
        if ($totalQuantity > self::MAX_TICKETS_PER_ORDER) {
            return back()->with('error', 'Maksimal '.self::MAX_TICKETS_PER_ORDER." tiket per pesanan. Anda memilih {$totalQuantity} tiket.");
        }

        // Save selected tickets and start timestamp (for 1-hour close grace period) in session
        session([
            'registration_tickets' => $selectedTickets,
            'registration_event_id' => $event->id,
            'registration_started_at' => now()->timestamp,
        ]);

        if (JerseySize::count() === 0) {
            self::ensureDefaultJerseySizes();
        }

        $sessionParticipants = session('registration_participants', []);
        $jerseySizes = JerseySize::where('is_available', true)->orderBy('sort_order')->get();

        return view('registration.step2_participants', compact('event', 'selectedTickets', 'totalQuantity', 'jerseySizes', 'sessionParticipants'));
    }

    /**
     * Ensure default standard jersey sizes exist
     */
    private static function ensureDefaultJerseySizes(): void
    {
        $defaultSizes = [
            ['size_code' => 'XS', 'label' => 'Ukuran XS', 'sort_order' => 1],
            ['size_code' => 'S', 'label' => 'Ukuran S', 'sort_order' => 2],
            ['size_code' => 'M', 'label' => 'Ukuran M', 'sort_order' => 3],
            ['size_code' => 'L', 'label' => 'Ukuran L', 'sort_order' => 4],
            ['size_code' => 'XL', 'label' => 'Ukuran XL', 'sort_order' => 5],
            ['size_code' => 'XXL', 'label' => 'Ukuran XXL', 'sort_order' => 6],
            ['size_code' => '3XL', 'label' => 'Ukuran 3XL', 'sort_order' => 7],
            ['size_code' => '4XL', 'label' => 'Ukuran 4XL', 'sort_order' => 8],
            ['size_code' => '5XL', 'label' => 'Ukuran 5XL', 'sort_order' => 9],
        ];
        foreach ($defaultSizes as $ds) {
            JerseySize::firstOrCreate(['size_code' => $ds['size_code']], [
                'label' => $ds['label'],
                'gender_cut' => 'unisex',
                'is_available' => true,
                'sort_order' => $ds['sort_order'],
            ]);
        }
    }

    /**
     * Step 3: Checkout and payment method selection
     */
    public function stepCheckout(Request $request)
    {
        $eventId = session('registration_event_id');
        $selectedTickets = session('registration_tickets');

        if (! $eventId || empty($selectedTickets)) {
            return redirect()->route('register.index')->with('error', 'Sesi pendaftaran Anda telah berakhir. Silakan pilih tiket kembali.');
        }

        $event = Event::findOrFail($eventId);

        if (! $event->canAcceptSessionRegistration(session('registration_started_at'))) {
            session()->forget(['registration_tickets', 'registration_participants', 'registration_event_id', 'registration_started_at']);

            return redirect()->route('register.event', ['slug' => $event->slug])->with('error', 'Maaf, masa pendaftaran dan batas toleransi sesi 1 jam telah berakhir.');
        }

        $hasJersey = (bool) ($event->allow_jersey_options ?? true);
        $participantNeedsJersey = $this->resolveParticipantJerseyFlags($event, $selectedTickets);

        // Support GET method (page refresh, back button, or direct return)
        if ($request->isMethod('get')) {
            $participantsData = session('registration_participants');

            if (empty($participantsData)) {
                return redirect()->route('register.step_participants')->with('info', 'Silakan lengkapi formulir data peserta terlebih dahulu.');
            }

            // Calculate totals
            $longSleevePrice = (float) ($event->long_sleeve_price ?? 20000);
            $jerseySurchargeTotal = 0;
            if ($hasJersey && ($event->allow_long_sleeve ?? true)) {
                foreach ($participantsData as $idx => $p) {
                    if (($participantNeedsJersey[$idx] ?? false) && (($p['jersey_type'] ?? 'short') === 'long')) {
                        $jerseySurchargeTotal += $longSleevePrice;
                    }
                }
            }

            $ticketsSubtotal = 0;
            foreach ($selectedTickets as $item) {
                $ticketsSubtotal += ($item['price'] * $item['quantity']);
            }
            $subtotal = $ticketsSubtotal + $jerseySurchargeTotal;

            // Get Tripay payment channels only if payment is required
            $paymentChannels = $subtotal > 0 ? $this->tripayService->getPaymentChannels() : [];

            return view('registration.step3_checkout', compact('event', 'selectedTickets', 'participantsData', 'ticketsSubtotal', 'jerseySurchargeTotal', 'subtotal', 'paymentChannels'));
        }

        // Sanitize string inputs in participants
        if ($request->has('participants') && is_array($request->participants)) {
            $cleaned = [];
            foreach ($request->participants as $idx => $p) {
                if (is_array($p)) {
                    foreach ($p as $k => $v) {
                        $p[$k] = is_string($v) ? trim($v) : $v;
                    }
                    if (! empty($p['bib_name'])) {
                        $p['bib_name'] = mb_substr($p['bib_name'], 0, 12);
                    }
                }
                $cleaned[$idx] = $p;
            }
            $request->merge(['participants' => $cleaned]);
        }

        $rules = [
            'participants' => 'required|array|min:1',
            'participants.*.full_name' => 'required|string|max:120',
            'participants.*.identity_number' => 'required|string|max:50',
            'participants.*.gender' => 'required|in:L,P',
            'participants.*.date_of_birth' => 'required|date',
            'participants.*.phone_number' => 'required|string|max:30',
            'participants.*.email' => 'required|email|max:150',
            'participants.*.jersey_type' => 'nullable|in:short,long,singlet,none',
            'participants.*.blood_type' => 'required|string',
            'participants.*.bib_name' => 'required|string|max:12',
            'participants.*.emergency_contact_name' => 'required|string|max:100',
            'participants.*.emergency_contact_phone' => 'required|string|max:30',
            'participants.*.emergency_contact_relation' => 'required|string|max:50',
        ];

        foreach ($participantNeedsJersey as $idx => $needsJersey) {
            $rules["participants.{$idx}.jersey_size_id"] = $needsJersey ? 'required|exists:jersey_sizes,id' : 'nullable|exists:jersey_sizes,id';
        }

        $request->validate($rules, [
            'participants.*.full_name.required' => 'Nama lengkap peserta wajib diisi.',
            'participants.*.identity_number.required' => 'Nomor identitas (NIK/Paspor) wajib diisi.',
            'participants.*.gender.required' => 'Pilih jenis kelamin peserta.',
            'participants.*.gender.in' => 'Pilihan jenis kelamin harus Laki-laki atau Perempuan.',
            'participants.*.date_of_birth.required' => 'Tanggal lahir peserta wajib diisi.',
            'participants.*.date_of_birth.date' => 'Format tanggal lahir tidak valid.',
            'participants.*.phone_number.required' => 'Nomor WhatsApp peserta wajib diisi.',
            'participants.*.email.required' => 'Alamat email peserta wajib diisi.',
            'participants.*.email.email' => 'Format alamat email tidak valid.',
            'participants.*.jersey_size_id.required' => 'Pilih ukuran jersey untuk setiap peserta.',
            'participants.*.jersey_size_id.exists' => 'Ukuran jersey yang dipilih tidak valid atau belum tersedia.',
            'participants.*.bib_name.required' => 'Nama dada pada nomor BIB wajib diisi.',
            'participants.*.bib_name.max' => 'Nama pada nomor BIB maksimal 12 karakter.',
            'participants.*.emergency_contact_name.required' => 'Nama kontak darurat wajib diisi.',
            'participants.*.emergency_contact_phone.required' => 'Nomor telepon kontak darurat wajib diisi.',
            'participants.*.emergency_contact_relation.required' => 'Hubungan dengan kontak darurat wajib dipilih.',
        ]);

        $participantsData = array_values($request->participants);

        // Save participant details into session
        session(['registration_participants' => $participantsData]);

        // Calculate totals
        $longSleevePrice = (float) ($event->long_sleeve_price ?? 20000);
        $jerseySurchargeTotal = 0;
        if ($hasJersey && ($event->allow_long_sleeve ?? true)) {
            foreach ($participantsData as $idx => $p) {
                if (($participantNeedsJersey[$idx] ?? false) && (($p['jersey_type'] ?? 'short') === 'long')) {
                    $jerseySurchargeTotal += $longSleevePrice;
                }
            }
        }

        $ticketsSubtotal = 0;
        foreach ($selectedTickets as $item) {
            $ticketsSubtotal += ($item['price'] * $item['quantity']);
        }
        $subtotal = $ticketsSubtotal + $jerseySurchargeTotal;

        // Get Tripay payment channels only if payment is required
        $paymentChannels = $subtotal > 0 ? $this->tripayService->getPaymentChannels() : [];

        return view('registration.step3_checkout', compact('event', 'selectedTickets', 'participantsData', 'ticketsSubtotal', 'jerseySurchargeTotal', 'subtotal', 'paymentChannels'));
    }

    /**
     * Step 4: Process transaction & redirect to Tripay
     */
    public function processPayment(Request $request)
    {
        $request->validate([
            'buyer_name' => 'required|string|max:120',
            'buyer_email' => 'required|email|max:150',
            'buyer_phone' => 'required|string|max:30',
            'payment_method' => 'nullable|string',
            'agree_terms' => 'accepted',
        ]);

        $eventId = session('registration_event_id');
        $selectedTickets = session('registration_tickets');
        $participantsData = session('registration_participants');

        if (! $eventId || empty($selectedTickets) || empty($participantsData)) {
            return redirect()->route('register.index')->with('error', 'Sesi telah kedaluwarsa. Silakan mulai kembali.');
        }

        // Cek ulang di titik kuota benar-benar dipakai: sesi yang dibuat sebelum
        // batas berlaku (atau jalur lain yang mengisi sesi) tidak boleh lolos.
        $orderQuantity = array_sum(array_map(fn ($item) => (int) ($item['quantity'] ?? 0), $selectedTickets));
        if ($orderQuantity > self::MAX_TICKETS_PER_ORDER) {
            session()->forget(['registration_tickets', 'registration_participants', 'registration_event_id', 'registration_started_at']);

            return redirect()->route('register.index')->with('error', 'Maksimal '.self::MAX_TICKETS_PER_ORDER.' tiket per pesanan. Silakan pilih ulang tiket Anda.');
        }

        $event = Event::findOrFail($eventId);

        if (! $event->canAcceptSessionRegistration(session('registration_started_at'))) {
            session()->forget(['registration_tickets', 'registration_participants', 'registration_event_id', 'registration_started_at']);

            return redirect()->route('register.event', ['slug' => $event->slug])->with('error', 'Maaf, masa pendaftaran dan batas toleransi sesi 1 jam telah berakhir.');
        }

        $hasJersey = (bool) ($event->allow_jersey_options ?? true);
        $participantNeedsJersey = $this->resolveParticipantJerseyFlags($event, $selectedTickets);

        // Execute in database transaction with pessimistic locking
        try {
            $transaction = DB::transaction(function () use ($event, $selectedTickets, $participantsData, $request, $hasJersey, $participantNeedsJersey) {
                $subtotal = 0;

                // Pre-calculate ticket subtotal and jersey surcharge to check if order is free (Rp 0)
                $longSleevePrice = (float) ($event->long_sleeve_price ?? 20000);
                $jerseySurchargeTotal = 0;
                if ($hasJersey && ($event->allow_long_sleeve ?? true)) {
                    foreach ($participantsData as $idx => $p) {
                        if (($participantNeedsJersey[$idx] ?? false) && (($p['jersey_type'] ?? 'short') === 'long')) {
                            $jerseySurchargeTotal += $longSleevePrice;
                        }
                    }
                }

                // 1. Lock categories and check quota
                $lockedCategories = [];
                foreach ($selectedTickets as $item) {
                    $catId = $item['category_id'] ?? (is_array($item['category']) ? ($item['category']['id'] ?? null) : ($item['category']->id ?? null));
                    $category = TicketCategory::where('id', $catId)
                        ->where('event_id', $event->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (! $category->is_active) {
                        throw new \Exception("Maaf, penjualan tiket {$category->name} sudah ditutup.");
                    }

                    if ($category->remaining_quota < $item['quantity']) {
                        throw new \Exception("Maaf, kuota untuk tiket {$category->name} tidak mencukupi.");
                    }

                    $lockedCategories[] = ['category' => $category, 'quantity' => $item['quantity']];
                    $subtotal += ($item['price'] * $item['quantity']);
                }

                $subtotal += $jerseySurchargeTotal;
                $isFreeOrder = $subtotal <= 0;

                if (! $isFreeOrder && empty($request->payment_method)) {
                    throw new \Exception('Silakan pilih metode pembayaran terlebih dahulu.');
                }

                foreach ($lockedCategories as $locked) {
                    if ($isFreeOrder) {
                        $locked['category']->increment('sold_count', $locked['quantity']);
                    } else {
                        $locked['category']->increment('reserved_count', $locked['quantity']);
                    }
                }

                // Estimate admin fee (default Tripay fee flat 4.500, or 0 for free orders)
                $feeAmount = $isFreeOrder ? 0 : 4500;
                $grandTotal = $subtotal + $feeAmount;

                $invoiceNumber = 'INV-'.date('Ymd').'-'.strtoupper(Str::random(5));
                $merchantRef = 'TRX-'.time().'-'.Str::random(4);

                $rawFbp = $request->input('meta_fbp') ?: $request->cookie('_fbp');
                $rawFbc = $request->input('meta_fbc') ?: $request->cookie('_fbc');
                $fbp = is_string($rawFbp) ? mb_substr(trim($rawFbp), 0, 1000) : null;
                $fbc = is_string($rawFbc) ? mb_substr(trim($rawFbc), 0, 1000) : null;

                // 2. Create Transaction
                $trx = Transaction::create([
                    'event_id' => $event->id,
                    'invoice_number' => $invoiceNumber,
                    'tripay_merchant_ref' => $merchantRef,
                    'buyer_name' => $request->buyer_name,
                    'buyer_email' => $request->buyer_email,
                    'buyer_phone' => $request->buyer_phone,
                    'subtotal' => $subtotal,
                    'fee_amount' => $feeAmount,
                    'grand_total' => $grandTotal,
                    'payment_method' => $isFreeOrder ? 'FREE' : $request->payment_method,
                    'payment_channel_code' => $isFreeOrder ? 'FREE' : $request->payment_method,
                    'status' => $isFreeOrder ? 'PAID' : 'UNPAID',
                    'paid_at' => $isFreeOrder ? now() : null,
                    'expires_at' => $isFreeOrder ? null : now()->addMinutes(60),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'meta_fbp' => $fbp,
                    'meta_fbc' => $fbc,
                ]);

                // 3. Create Transaction Items
                foreach ($selectedTickets as $item) {
                    $catId = $item['category_id'] ?? (is_array($item['category']) ? ($item['category']['id'] ?? null) : ($item['category']->id ?? null));
                    TransactionItem::create([
                        'transaction_id' => $trx->id,
                        'ticket_category_id' => $catId,
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['price'],
                        'subtotal' => $item['price'] * $item['quantity'],
                    ]);
                }

                // 4. Create Participants
                $participantIndex = 0;
                foreach ($selectedTickets as $item) {
                    $catId = $item['category_id'] ?? (is_array($item['category']) ? ($item['category']['id'] ?? null) : ($item['category']->id ?? null));
                    for ($i = 0; $i < $item['quantity']; $i++) {
                        $pData = $participantsData[$participantIndex] ?? [];
                        [$ticketCode, $qrCodeHash] = Participant::generateUniqueCodes();

                        $jSizeId = null;
                        $jType = 'none';
                        $jSurcharge = 0;

                        if ($hasJersey && ($participantNeedsJersey[$participantIndex] ?? false)) {
                            $jSizeId = $pData['jersey_size_id'] ?? null;
                            $allowedTypes = ['short'];
                            if ($event->allow_singlet ?? true) {
                                $allowedTypes[] = 'singlet';
                            }
                            if ($event->allow_long_sleeve ?? true) {
                                $allowedTypes[] = 'long';
                            }
                            $jType = isset($pData['jersey_type']) && in_array($pData['jersey_type'], $allowedTypes, true) ? $pData['jersey_type'] : 'short';
                            $jSurcharge = ($jType === 'long') ? $longSleevePrice : 0;
                        }

                        Participant::create([
                            'transaction_id' => $trx->id,
                            'ticket_category_id' => $catId,
                            'jersey_size_id' => $jSizeId,
                            'jersey_type' => $jType,
                            'jersey_surcharge' => $jSurcharge,
                            'ticket_code' => $ticketCode,
                            'full_name' => $pData['full_name'],
                            'identity_number' => $pData['identity_number'],
                            'gender' => $pData['gender'],
                            'date_of_birth' => $pData['date_of_birth'],
                            'phone_number' => $pData['phone_number'],
                            'email' => $pData['email'],
                            'blood_type' => $pData['blood_type'],
                            'bib_name' => strtoupper($pData['bib_name']),
                            'emergency_contact_name' => $pData['emergency_contact_name'],
                            'emergency_contact_phone' => $pData['emergency_contact_phone'],
                            'emergency_contact_relation' => $pData['emergency_contact_relation'],
                            'medical_notes' => $pData['medical_notes'] ?? null,
                            'running_club' => $pData['running_club'] ?? null,
                            'qr_code_hash' => $qrCodeHash,
                        ]);

                        $participantIndex++;
                    }
                }

                return $trx;
            });
        } catch (\Throwable $e) {
            Log::error('Registration processPayment DB transaction error: '.$e->getMessage(), [
                'exception' => $e,
                'event_id' => $event->id,
            ]);

            return back()->with('error', $e->getMessage() ?: 'Terjadi kendala saat memproses pendaftaran. Silakan coba kembali.');
        }

        // 5. If Free Order (Rp 0), skip Tripay and finalize immediately
        if ($transaction->status === 'PAID') {
            $shouldAutoGenerate = $event->auto_generate_bib ?? true;
            if ($shouldAutoGenerate) {
                foreach ($transaction->participants as $p) {
                    if (! $p->bib_number) {
                        $codePrefix = substr($p->ticketCategory->code, 0, 2);
                        $p->update([
                            'bib_number' => $codePrefix.str_pad((string) $p->id, 4, '0', STR_PAD_LEFT),
                        ]);
                    }
                }
            }

            try {
                SendInvoiceEmail::dispatch($transaction->id);
                foreach ($transaction->participants as $participant) {
                    SendTicketEmail::dispatch($participant->id);
                }
            } catch (\Throwable $e) {
                Log::warning('Mailketing free order email failed: '.$e->getMessage());
            }

            try {
                SendMetaPurchaseEvent::dispatch($transaction->id);
            } catch (\Throwable $e) {
                Log::warning('Meta CAPI free order purchase failed: '.$e->getMessage());
            }

            session()->forget(['registration_tickets', 'registration_participants', 'registration_event_id', 'registration_started_at']);

            return redirect()->route('order.show', ['invoice' => $transaction->invoice_number])
                ->with('success', 'Pendaftaran event gratis berhasil! E-Ticket Anda sudah aktif.');
        }

        // 6. Call Tripay to generate closed transaction
        try {
            $tripayResult = $this->tripayService->createTransaction($transaction, (string) $request->payment_method);
        } catch (\Throwable $e) {
            Log::error('Registration processPayment Tripay exception: '.$e->getMessage(), ['exception' => $e]);
            $tripayResult = ['success' => false, 'message' => $e->getMessage()];
        }

        if (empty($tripayResult['success'])) {
            // SECURITY & INVENTORY INTEGRITY: Release reserved quota immediately so tickets are not locked
            foreach ($transaction->items as $item) {
                $item->ticketCategory->decrement('reserved_count', $item->quantity);
            }
            $transaction->update(['status' => 'FAILED']);

            return back()->with('error', 'Gagal menghubungi Tripay: '.($tripayResult['message'] ?? 'Silakan coba metode pembayaran lain atau hubungi panitia.'));
        }

        $transaction->update([
            'tripay_reference' => $tripayResult['reference'] ?? null,
            'tripay_checkout_url' => $tripayResult['checkout_url'] ?? null,
            'tripay_pay_code' => $tripayResult['pay_code'] ?? null,
            'tripay_qr_url' => $tripayResult['qr_url'] ?? null,
            'fee_amount' => $tripayResult['fee'] ?? 0,
            'grand_total' => $tripayResult['amount'] ?? ($transaction->subtotal + ($tripayResult['fee'] ?? 0)),
            'expires_at' => $tripayResult['expires_at'] ?? now()->addMinutes(120),
        ]);

        // Send Pending Payment / Invoice notification email via Mailketing
        try {
            SendPendingPaymentEmail::dispatch($transaction->id);
        } catch (\Throwable $e) {
            Log::warning('Mailketing pending payment email failed: '.$e->getMessage());
        }

        // Clear registration sessions
        session()->forget(['registration_tickets', 'registration_participants', 'registration_event_id']);

        // Redirect to Tripay hosted checkout page if available
        if (! empty($tripayResult['checkout_url']) && empty($tripayResult['is_mock'])) {
            return redirect()->away($tripayResult['checkout_url']);
        }

        return redirect()->route('order.show', ['invoice' => $transaction->invoice_number]);
    }

    /**
     * Resolve per-participant whether jersey selection is required/enabled.
     *
     * @param  array<int, array<string, mixed>>  $selectedTickets
     * @return array<int, bool>
     */
    private function resolveParticipantJerseyFlags(Event $event, array $selectedTickets): array
    {
        $eventAllowsJersey = (bool) ($event->allow_jersey_options ?? true);
        $flags = [];
        $index = 0;

        foreach ($selectedTickets as $item) {
            $catIncludesJersey = $item['include_jersey'] ?? null;
            if ($catIncludesJersey === null) {
                $catId = $item['category_id'] ?? (is_array($item['category'] ?? null) ? ($item['category']['id'] ?? null) : null);
                $cat = $catId ? TicketCategory::find($catId) : null;
                $catIncludesJersey = (bool) ($cat->include_jersey ?? true);
            }

            $needsJersey = $eventAllowsJersey && (bool) $catIncludesJersey;
            $qty = (int) ($item['quantity'] ?? 0);

            for ($i = 0; $i < $qty; $i++) {
                $flags[$index] = $needsJersey;
                $index++;
            }
        }

        return $flags;
    }
}
