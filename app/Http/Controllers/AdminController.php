<?php

namespace App\Http\Controllers;

use App\Jobs\SendInvoiceEmail;
use App\Jobs\SendMetaPurchaseEvent;
use App\Jobs\SendTicketEmail;
use App\Models\Event;
use App\Models\EventDomain;
use App\Models\JerseySize;
use App\Models\Participant;
use App\Models\SystemSetting;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Services\MailketingService;
use App\Services\MetaCapiService;
use App\Services\TripayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    protected MailketingService $mailketingService;

    protected TripayService $tripayService;

    protected MetaCapiService $metaCapiService;

    public function __construct(MailketingService $mailketingService, TripayService $tripayService, MetaCapiService $metaCapiService)
    {
        $this->mailketingService = $mailketingService;
        $this->tripayService = $tripayService;
        $this->metaCapiService = $metaCapiService;
    }

    /**
     * Admin Dashboard Overview
     */
    public function dashboard(Request $request)
    {
        $eventId = $request->get('event_id');
        $events = Event::orderBy('race_date', 'desc')->get();

        $selectedEvent = $eventId ? Event::find($eventId) : Event::where('is_default', true)->first() ?? $events->first();

        $trxQuery = Transaction::query();
        $participantQuery = Participant::query();

        if ($selectedEvent) {
            $trxQuery->where('event_id', $selectedEvent->id);
            $participantQuery->whereHas('transaction', fn ($q) => $q->where('event_id', $selectedEvent->id));
        }

        $totalRevenue = (clone $trxQuery)->where('status', 'PAID')->sum('subtotal');
        $paidTransactionsCount = (clone $trxQuery)->where('status', 'PAID')->count();
        $unpaidTransactionsCount = (clone $trxQuery)->where('status', 'UNPAID')->count();
        $expiredTransactionsCount = (clone $trxQuery)->where('status', 'EXPIRED')->count();

        $totalParticipants = (clone $participantQuery)->whereHas('transaction', fn ($q) => $q->where('status', 'PAID'))->count();

        // Ticket Categories quota & sales breakdown
        $categories = $selectedEvent ? $selectedEvent->ticketCategories : TicketCategory::all();

        // Recent Transactions
        $recentTransactions = (clone $trxQuery)->with('items.ticketCategory')->latest()->take(8)->get();

        return view('admin.dashboard', compact(
            'events',
            'selectedEvent',
            'totalRevenue',
            'paidTransactionsCount',
            'unpaidTransactionsCount',
            'expiredTransactionsCount',
            'totalParticipants',
            'categories',
            'recentTransactions'
        ));
    }

    /**
     * Modul Rekap Produksi Jersey Pabrik (Pivot Matrix XS - 5XL & Jenis Lengan)
     */
    public function jerseyRecap(Request $request)
    {
        $eventId = $request->get('event_id');
        $jerseyType = $request->get('jersey_type', 'all');
        $events = Event::all();
        $selectedEvent = $eventId ? Event::find($eventId) : Event::where('is_default', true)->first() ?? $events->first();

        $sizes = JerseySize::orderBy('sort_order')->get();
        $categories = $selectedEvent ? $selectedEvent->ticketCategories : TicketCategory::all();

        // Calculate distribution per jersey type (short, long, singlet)
        $baseParticipantQuery = Participant::whereHas('transaction', function ($q) use ($selectedEvent) {
            $q->where('status', 'PAID');
            if ($selectedEvent) {
                $q->where('event_id', $selectedEvent->id);
            }
        });

        $typeTotals = [
            'short' => (clone $baseParticipantQuery)->where('jersey_type', 'short')->count(),
            'long' => (clone $baseParticipantQuery)->where('jersey_type', 'long')->count(),
            'singlet' => (clone $baseParticipantQuery)->where('jersey_type', 'singlet')->count(),
        ];

        // Build matrix data
        $matrix = [];
        $sizeTotals = array_fill_keys($sizes->pluck('size_code')->toArray(), 0);
        $overallTotal = 0;

        foreach ($categories as $cat) {
            $row = [
                'category_name' => $cat->name,
                'category_code' => $cat->code,
                'sizes' => [],
                'total' => 0,
            ];

            foreach ($sizes as $s) {
                $countQuery = Participant::where('ticket_category_id', $cat->id)
                    ->where('jersey_size_id', $s->id)
                    ->whereHas('transaction', fn ($q) => $q->where('status', 'PAID'));

                if (in_array($jerseyType, ['short', 'long', 'singlet'], true)) {
                    $countQuery->where('jersey_type', $jerseyType);
                }

                $count = $countQuery->count();

                $row['sizes'][$s->size_code] = $count;
                $row['total'] += $count;
                $sizeTotals[$s->size_code] += $count;
                $overallTotal += $count;
            }

            $matrix[] = $row;
        }

        return view('admin.jersey_recap', compact('events', 'selectedEvent', 'sizes', 'matrix', 'sizeTotals', 'overallTotal', 'typeTotals', 'jerseyType'));
    }

    /**
     * Export Rekap Jersey Pabrik ke file CSV (Breakdown Model Lengan)
     */
    public function exportJerseyCsv(Request $request): StreamedResponse
    {
        $eventId = $request->get('event_id');
        $jerseyType = $request->get('jersey_type', 'all');
        $event = Event::find($eventId) ?? Event::first();
        $sizes = JerseySize::orderBy('sort_order')->get();
        $categories = $event ? $event->ticketCategories : TicketCategory::all();

        $fileName = 'rekap_jersey_pabrik_'.($event ? $event->slug : 'all').'_'.date('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($categories, $sizes, $jerseyType) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            // Header
            $headers = ['Kategori Lomba', 'Model Lengan'];
            foreach ($sizes as $s) {
                $headers[] = $s->size_code;
            }
            $headers[] = 'TOTAL JERSEY';
            fputcsv($handle, $headers, ',', '"', '\\');

            $types = ($jerseyType && in_array($jerseyType, ['short', 'long', 'singlet'], true))
                ? [$jerseyType]
                : ['short', 'long', 'singlet'];

            $typeLabels = [
                'short' => 'Lengan Pendek',
                'long' => 'Lengan Panjang',
                'singlet' => 'Singlet (Tanpa Lengan)',
            ];

            $grandTotal = 0;
            $grandSizeTotals = array_fill_keys($sizes->pluck('size_code')->toArray(), 0);

            foreach ($categories as $cat) {
                foreach ($types as $t) {
                    $row = [$cat->name, $typeLabels[$t] ?? $t];
                    $subTotal = 0;
                    foreach ($sizes as $s) {
                        $count = Participant::where('ticket_category_id', $cat->id)
                            ->where('jersey_size_id', $s->id)
                            ->where('jersey_type', $t)
                            ->whereHas('transaction', fn ($q) => $q->where('status', 'PAID'))
                            ->count();

                        $row[] = $count;
                        $subTotal += $count;
                        $grandSizeTotals[$s->size_code] += $count;
                        $grandTotal += $count;
                    }
                    $row[] = $subTotal;
                    fputcsv($handle, $row, ',', '"', '\\');
                }
            }

            // Footer row
            $footer = ['TOTAL KESELURUHAN', 'SEMUA TIPE'];
            foreach ($sizes as $s) {
                $footer[] = $grandSizeTotals[$s->size_code];
            }
            $footer[] = $grandTotal;
            fputcsv($handle, $footer, ',', '"', '\\');

            fclose($handle);
        }, $fileName, ['Content-Type' => 'text/csv']);
    }

    /**
     * Transactions List
     */
    public function transactions(Request $request)
    {
        $query = Transaction::with(['event', 'items.ticketCategory', 'participants'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('event_id')) {
            $query->where('event_id', $request->event_id);
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhere('buyer_name', 'like', "%{$s}%")
                    ->orWhere('buyer_email', 'like', "%{$s}%")
                    ->orWhere('buyer_phone', 'like', "%{$s}%")
                    ->orWhere('tripay_reference', 'like', "%{$s}%");
            });
        }

        $transactions = $query->paginate(20)->withQueryString();
        $events = Event::all();

        return view('admin.transactions', compact('transactions', 'events'));
    }

    /**
     * Mark Transaction as PAID manually (by Admin)
     */
    public function markAsPaid(string $invoice)
    {
        $transaction = Transaction::where('invoice_number', $invoice)->firstOrFail();

        if ($transaction->status === 'REFUNDED') {
            return back()->with('error', "Transaksi {$invoice} sudah di-refund dan tidak dapat diubah menjadi PAID.");
        }

        if ($transaction->markAsPaid()) {
            $shouldAutoGenerate = $transaction->event?->auto_generate_bib ?? true;
            if ($shouldAutoGenerate) {
                foreach ($transaction->participants as $p) {
                    if (! $p->bib_number) {
                        $codePrefix = substr($p->ticketCategory->code, 0, 2);
                        $p->update(['bib_number' => $codePrefix.str_pad((string) $p->id, 4, '0', STR_PAD_LEFT)]);
                    }
                }
            }

            SendInvoiceEmail::dispatch($transaction->id);
            foreach ($transaction->participants as $p) {
                SendTicketEmail::dispatch($p->id);
            }

            try {
                SendMetaPurchaseEvent::dispatch($transaction->id);
            } catch (\Throwable $e) {
                // Ignore exception to not block manual status update
            }
        }

        return back()->with('success', "Transaksi {$invoice} berhasil diubah menjadi PAID dan email telah dikirim.");
    }

    /**
     * Resend E-Tickets and Invoice via Mailketing
     */
    public function resendEmail(string $invoice)
    {
        $transaction = Transaction::where('invoice_number', $invoice)->firstOrFail();

        SendInvoiceEmail::dispatch($transaction->id);
        foreach ($transaction->participants as $p) {
            SendTicketEmail::dispatch($p->id);
        }

        return back()->with('success', "Email invoice dan e-ticket untuk {$invoice} berhasil dikirim ulang ke Mailketing.");
    }

    /**
     * Refund a PAID transaction and return ticket quota (`sold_count`)
     */
    public function refundTransaction(string $invoice)
    {
        $transaction = Transaction::where('invoice_number', $invoice)->firstOrFail();

        if (! $transaction->markAsRefunded()) {
            return back()->with('error', "Transaksi {$invoice} tidak dapat di-refund karena statusnya bukan PAID.");
        }

        return back()->with('success', "Transaksi {$invoice} berhasil diubah menjadi REFUNDED dan kuota tiket telah dikembalikan.");
    }

    /**
     * Update buyer contact details (name, email, phone) on a transaction
     */
    public function updateTransactionBuyer(Request $request, string $invoice)
    {
        $transaction = Transaction::where('invoice_number', $invoice)->firstOrFail();

        $validated = $request->validate([
            'buyer_name' => 'required|string|max:120',
            'buyer_email' => 'required|email|max:150',
            'buyer_phone' => 'required|string|max:30',
        ]);

        $transaction->update([
            'buyer_name' => trim($validated['buyer_name']),
            'buyer_email' => trim($validated['buyer_email']),
            'buyer_phone' => trim($validated['buyer_phone']),
        ]);

        return back()->with('success', "Data pembeli untuk transaksi {$invoice} berhasil diperbarui.");
    }

    /**
     * Participants Master List
     */
    public function participants(Request $request)
    {
        $query = Participant::with(['transaction.event', 'ticketCategory', 'jerseySize'])->latest();

        if ($request->filled('event_id')) {
            $query->whereHas('transaction', fn ($q) => $q->where('event_id', $request->event_id));
        }

        if ($request->filled('category_id')) {
            $query->where('ticket_category_id', $request->category_id);
        }

        if ($request->filled('jersey_size_id')) {
            $query->where('jersey_size_id', $request->jersey_size_id);
        }

        if ($request->filled('jersey_type')) {
            $query->where('jersey_type', $request->jersey_type);
        }

        if ($request->filled('rpc_status')) {
            $query->where('is_racepack_collected', $request->rpc_status === '1');
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('full_name', 'like', "%{$s}%")
                    ->orWhere('ticket_code', 'like', "%{$s}%")
                    ->orWhere('qr_code_hash', 'like', "%{$s}%")
                    ->orWhere('bib_number', 'like', "%{$s}%")
                    ->orWhere('bib_name', 'like', "%{$s}%")
                    ->orWhere('identity_number', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone_number', 'like', "%{$s}%");
            });
        }

        $participants = $query->paginate(25)->withQueryString();
        $events = Event::all();
        $categories = TicketCategory::all();
        $jerseySizes = JerseySize::orderBy('sort_order')->get();
        $unassignedBibCount = Participant::whereHas('transaction', fn ($q) => $q->where('status', 'PAID'))->whereNull('bib_number')->count();

        return view('admin.participants', compact('participants', 'events', 'categories', 'jerseySizes', 'unassignedBibCount'));
    }

    /**
     * Toggle Racepack Collection status
     */
    public function toggleRacepack(int $participantId)
    {
        $participant = Participant::findOrFail($participantId);
        $newStatus = ! $participant->is_racepack_collected;

        $participant->update([
            'is_racepack_collected' => $newStatus,
            'racepack_collected_at' => $newStatus ? now() : null,
            'racepack_collected_by' => $newStatus ? Auth::id() : null,
        ]);

        return back()->with('success', "Status pengambilan racepack untuk {$participant->full_name} berhasil diperbarui.");
    }

    /**
     * Bulk generate BIB numbers for participants without a BIB number
     */
    public function generateBibs(Request $request)
    {
        $eventId = $request->input('event_id');

        $query = Participant::whereHas('transaction', function ($q) {
            $q->where('status', 'PAID');
        })->whereNull('bib_number');

        if ($eventId) {
            $query->whereHas('transaction', function ($q) use ($eventId) {
                $q->where('event_id', $eventId);
            });
        }

        $participants = $query->with('ticketCategory')->get();
        $count = 0;

        foreach ($participants as $p) {
            $codePrefix = substr($p->ticketCategory->code, 0, 2);
            $p->update([
                'bib_number' => $codePrefix.str_pad((string) $p->id, 4, '0', STR_PAD_LEFT),
            ]);
            $count++;
        }

        return back()->with('success', "Berhasil mengalokasikan nomor BIB untuk {$count} peserta.");
    }

    /**
     * Manually update a single participant's BIB number
     */
    public function updateParticipantBib(Request $request, int $id)
    {
        $participant = Participant::findOrFail($id);

        $request->validate([
            'bib_number' => 'nullable|string|max:20',
        ]);

        $bib = $request->filled('bib_number') ? strtoupper(trim($request->bib_number)) : null;
        $participant->update(['bib_number' => $bib]);

        return back()->with('success', "Nomor BIB peserta '{$participant->full_name}' berhasil disimpan: ".($bib ?: '(Dikosongkan)'));
    }

    /**
     * Update participant jersey size and sleeve model
     */
    public function updateParticipantJersey(Request $request, int $id)
    {
        $participant = Participant::with(['transaction.event', 'jerseySize'])->findOrFail($id);

        $request->validate([
            'jersey_size_id' => 'required|exists:jersey_sizes,id',
            'jersey_type' => 'required|in:short,long,singlet',
            'bib_name' => 'nullable|string|max:12',
        ]);

        $event = $participant->transaction?->event;
        $longSleevePrice = (float) ($event?->long_sleeve_price ?? 20000);

        $jType = $request->jersey_type;
        $jSurcharge = ($jType === 'long') ? $longSleevePrice : 0;

        $updates = [
            'jersey_size_id' => $request->jersey_size_id,
            'jersey_type' => $jType,
            'jersey_surcharge' => $jSurcharge,
        ];

        if ($request->filled('bib_name')) {
            $updates['bib_name'] = strtoupper(trim(mb_substr($request->bib_name, 0, 12)));
        }

        $participant->update($updates);

        $newSize = JerseySize::find($request->jersey_size_id);
        $sizeCode = $newSize?->size_code ?? '';

        return back()->with('success', "Jersey peserta '{$participant->full_name}' ({$participant->ticket_code}) berhasil diperbarui menjadi Size {$sizeCode} ({$participant->jersey_type_label}).");
    }

    /**
     * Export Participants CSV
     */
    public function exportParticipantsCsv(Request $request): StreamedResponse
    {
        $query = Participant::with(['transaction.event', 'ticketCategory', 'jerseySize'])
            ->whereHas('transaction', fn ($q) => $q->where('status', 'PAID'))
            ->latest();

        if ($request->filled('event_id')) {
            $query->whereHas('transaction', fn ($q) => $q->where('event_id', $request->event_id));
        }

        $participants = $query->get();
        $fileName = 'data_pelari_'.date('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($participants) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'No Tiket',
                'No BIB',
                'Nama di BIB',
                'Nama Lengkap',
                'NIK / Paspor',
                'Gender',
                'Tgl Lahir',
                'Kategori',
                'Ukuran Jersey',
                'Tipe Lengan',
                'Golongan Darah',
                'WhatsApp',
                'Email',
                'Kontak Darurat',
                'No HP Darurat',
                'Hubungan Darurat',
                'Catatan Medis',
                'Komunitas',
                'Status RPC',
            ], ',', '"', '\\');

            foreach ($participants as $p) {
                fputcsv($handle, [
                    $p->ticket_code,
                    $p->bib_number ?? '-',
                    $p->bib_name,
                    $p->full_name,
                    $p->identity_number,
                    $p->gender === 'L' ? 'Laki-laki' : 'Perempuan',
                    $p->date_of_birth ? $p->date_of_birth->format('Y-m-d') : '',
                    $p->ticketCategory->name ?? '',
                    $p->jerseySize?->size_code ?? '-',
                    $p->jersey_type_label,
                    $p->blood_type,
                    $p->phone_number,
                    $p->email,
                    $p->emergency_contact_name,
                    $p->emergency_contact_phone,
                    $p->emergency_contact_relation,
                    $p->medical_notes ?? '-',
                    $p->running_club ?? '-',
                    $p->is_racepack_collected ? 'Sudah Diambil' : 'Belum Diambil',
                ], ',', '"', '\\');
            }

            fclose($handle);
        }, $fileName, ['Content-Type' => 'text/csv']);
    }

    /**
     * Manage Events & Quota / Early Bird
     */
    /**
     * Manage Events & Quota / Early Bird
     */
    public function events()
    {
        $events = Event::with(['ticketCategories', 'domains'])
            ->withCount(['transactions', 'participants'])
            ->orderByDesc('is_default')
            ->latest('race_date')
            ->get();

        return view('admin.events', compact('events'));
    }

    /**
     * Create New Event
     */
    public function storeEvent(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:200',
            'slug' => 'required|string|max:100|alpha_dash|unique:events,slug',
            'race_date' => 'required|date',
            'race_start_time' => 'required|string',
            'venue_name' => 'required|string|max:200',
            'venue_address' => 'nullable|string',
            'rpc_start_date' => 'nullable|date',
            'rpc_end_date' => 'nullable|date',
            'rpc_location' => 'nullable|string',
            'custom_domain' => 'nullable|string|max:150|unique:events,custom_domain',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
            'registration_open_at' => 'nullable|date',
            'registration_close_at' => $request->filled('registration_open_at') ? 'nullable|date|after:registration_open_at' : 'nullable|date',
            'is_default' => 'nullable|boolean',
            'logo_url' => 'nullable|string|max:255',
            'primary_color' => 'nullable|string|max:20',
            'tripay_merchant_code' => 'nullable|string|max:50',
            'tripay_api_key' => 'nullable|string',
            'tripay_private_key' => 'nullable|string',
            'mailketing_api_token' => 'nullable|string',
            'meta_pixel_id' => 'nullable|string|max:50',
            'meta_capi_token' => 'nullable|string',
            'meta_capi_test_code' => 'nullable|string|max:50',
            'hero_image' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
        ]);

        $isDefault = $request->boolean('is_default');
        if ($isDefault) {
            Event::query()->update(['is_default' => false]);
        }

        $cleanDomain = $request->custom_domain ? EventDomain::normalizeDomain($request->custom_domain) : null;

        $heroImagePath = null;
        if ($request->hasFile('hero_image')) {
            $file = $request->file('hero_image');
            $uploadDir = public_path('uploads/events');
            if (! file_exists($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $filename = 'hero_'.Str::slug($request->slug).'_'.time().'.'.$file->getClientOriginalExtension();
            $file->move($uploadDir, $filename);
            $heroImagePath = 'uploads/events/'.$filename;
        }

        $event = Event::create([
            'title' => $request->title,
            'slug' => Str::slug($request->slug),
            'race_date' => $request->race_date,
            'race_start_time' => $request->race_start_time,
            'venue_name' => $request->venue_name,
            'venue_address' => $request->venue_address,
            'rpc_start_date' => $request->rpc_start_date,
            'rpc_end_date' => $request->rpc_end_date,
            'rpc_location' => $request->rpc_location,
            'custom_domain' => $cleanDomain,
            'description' => $request->description,
            'hero_image' => $heroImagePath,
            'logo_url' => $request->logo_url,
            'primary_color' => $request->primary_color ?: '#ea580c',
            'tripay_merchant_code' => $request->tripay_merchant_code,
            'tripay_api_key' => $request->tripay_api_key,
            'tripay_private_key' => $request->tripay_private_key,
            'mailketing_api_token' => $request->mailketing_api_token,
            'mailketing_sender_email' => $request->mailketing_sender_email,
            'mailketing_sender_name' => $request->mailketing_sender_name,
            'meta_pixel_id' => $request->meta_pixel_id ? trim($request->meta_pixel_id) : null,
            'meta_capi_token' => $request->meta_capi_token ? trim($request->meta_capi_token) : null,
            'meta_capi_test_code' => $request->meta_capi_test_code ? trim($request->meta_capi_test_code) : null,
            'auto_generate_bib' => $request->boolean('auto_generate_bib', true),
            'allow_jersey_options' => $request->boolean('allow_jersey_options'),
            'allow_singlet' => $request->boolean('allow_singlet'),
            'allow_long_sleeve' => $request->boolean('allow_long_sleeve'),
            'long_sleeve_price' => $request->filled('long_sleeve_price') ? $request->input('long_sleeve_price') : 20000,
            'is_active' => $request->boolean('is_active', true),
            'registration_open_at' => $request->filled('registration_open_at') ? $request->input('registration_open_at') : null,
            'registration_close_at' => $request->filled('registration_close_at') ? $request->input('registration_close_at') : null,
            'is_default' => $isDefault,
        ]);

        // Auto-register primary domain in event_domains table
        if ($cleanDomain) {
            EventDomain::updateOrCreate(
                ['domain' => $cleanDomain],
                ['event_id' => $event->id, 'is_primary' => true, 'is_active' => true]
            );
        }

        // Auto-seed starter categories if requested
        if ($request->boolean('seed_default_categories')) {
            $categories = [
                [
                    'name' => '5K Fun Run',
                    'code' => '5K',
                    'description' => 'Kategori 5K Fun Run untuk pelari pemula & keluarga.',
                    'price' => 175000,
                    'early_bird_price' => 145000,
                    'early_bird_end_date' => now()->addDays(20),
                    'quota' => 500,
                    'min_age' => 10,
                    'sort_order' => 1,
                ],
                [
                    'name' => '10K Open Category',
                    'code' => '10K',
                    'description' => 'Kategori 10K untuk pelari umum & kompetitif.',
                    'price' => 275000,
                    'early_bird_price' => 225000,
                    'early_bird_end_date' => now()->addDays(20),
                    'quota' => 350,
                    'min_age' => 14,
                    'sort_order' => 2,
                ],
            ];
            foreach ($categories as $cat) {
                $event->ticketCategories()->create($cat);
            }
        }

        return back()->with('success', "Event '{$event->title}' berhasil dibuat.");
    }

    /**
     * Update Event Details
     */
    public function updateEvent(Request $request, int $id)
    {
        $event = Event::findOrFail($id);

        $request->validate([
            'title' => 'required|string|max:200',
            'slug' => "required|string|max:100|alpha_dash|unique:events,slug,{$id}",
            'race_date' => 'required|date',
            'race_start_time' => 'required|string',
            'venue_name' => 'required|string|max:200',
            'venue_address' => 'nullable|string',
            'rpc_start_date' => 'nullable|date',
            'rpc_end_date' => 'nullable|date',
            'rpc_location' => 'nullable|string',
            'custom_domain' => "nullable|string|max:150|unique:events,custom_domain,{$id}",
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
            'registration_open_at' => 'nullable|date',
            'registration_close_at' => $request->filled('registration_open_at') ? 'nullable|date|after:registration_open_at' : 'nullable|date',
            'is_default' => 'nullable|boolean',
            'logo_url' => 'nullable|string|max:255',
            'primary_color' => 'nullable|string|max:20',
            'tripay_merchant_code' => 'nullable|string|max:50',
            'tripay_api_key' => 'nullable|string',
            'tripay_private_key' => 'nullable|string',
            'mailketing_api_token' => 'nullable|string',
            'meta_pixel_id' => 'nullable|string|max:50',
            'meta_capi_token' => 'nullable|string',
            'meta_capi_test_code' => 'nullable|string|max:50',
            'hero_image' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
        ]);

        $isDefault = $request->boolean('is_default');
        if ($isDefault) {
            Event::where('id', '!=', $id)->update(['is_default' => false]);
        }

        $cleanDomain = $request->custom_domain ? EventDomain::normalizeDomain($request->custom_domain) : null;

        $heroImagePath = $event->hero_image;

        if ($request->boolean('delete_hero_image')) {
            if ($heroImagePath && ! str_starts_with($heroImagePath, 'http') && file_exists(public_path($heroImagePath))) {
                @unlink(public_path($heroImagePath));
            }
            $heroImagePath = null;
        }

        if ($request->hasFile('hero_image')) {
            if ($heroImagePath && ! str_starts_with($heroImagePath, 'http') && file_exists(public_path($heroImagePath))) {
                @unlink(public_path($heroImagePath));
            }

            $file = $request->file('hero_image');
            $uploadDir = public_path('uploads/events');
            if (! file_exists($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $filename = 'hero_'.Str::slug($request->slug).'_'.time().'.'.$file->getClientOriginalExtension();
            $file->move($uploadDir, $filename);
            $heroImagePath = 'uploads/events/'.$filename;
        }

        $event->update([
            'title' => $request->title,
            'slug' => Str::slug($request->slug),
            'race_date' => $request->race_date,
            'race_start_time' => $request->race_start_time,
            'venue_name' => $request->venue_name,
            'venue_address' => $request->venue_address,
            'rpc_start_date' => $request->rpc_start_date,
            'rpc_end_date' => $request->rpc_end_date,
            'rpc_location' => $request->rpc_location,
            'custom_domain' => $cleanDomain,
            'description' => $request->description,
            'hero_image' => $heroImagePath,
            'logo_url' => $request->logo_url,
            'primary_color' => $request->primary_color ?: '#ea580c',
            'tripay_merchant_code' => $request->tripay_merchant_code,
            'tripay_api_key' => $request->tripay_api_key,
            'tripay_private_key' => $request->tripay_private_key,
            'mailketing_api_token' => $request->mailketing_api_token,
            'mailketing_sender_email' => $request->mailketing_sender_email,
            'mailketing_sender_name' => $request->mailketing_sender_name,
            'meta_pixel_id' => $request->meta_pixel_id ? trim($request->meta_pixel_id) : null,
            'meta_capi_token' => $request->meta_capi_token ? trim($request->meta_capi_token) : null,
            'meta_capi_test_code' => $request->meta_capi_test_code ? trim($request->meta_capi_test_code) : null,
            'auto_generate_bib' => $request->boolean('auto_generate_bib'),
            'allow_jersey_options' => $request->boolean('allow_jersey_options'),
            'allow_singlet' => $request->boolean('allow_singlet'),
            'allow_long_sleeve' => $request->boolean('allow_long_sleeve'),
            'long_sleeve_price' => $request->filled('long_sleeve_price') ? $request->input('long_sleeve_price') : 20000,
            'is_active' => $request->boolean('is_active'),
            'registration_open_at' => $request->filled('registration_open_at') ? $request->input('registration_open_at') : null,
            'registration_close_at' => $request->filled('registration_close_at') ? $request->input('registration_close_at') : null,
            'is_default' => $isDefault,
        ]);

        // Sync to event_domains
        if ($cleanDomain) {
            EventDomain::updateOrCreate(
                ['domain' => $cleanDomain],
                ['event_id' => $event->id, 'is_primary' => true, 'is_active' => true]
            );
        }

        return back()->with('success', "Pengaturan event '{$event->title}' berhasil diperbarui.");
    }

    /**
     * Store new Domain Alias for an Event (CloudPanel Multi-Domain)
     */
    public function storeDomain(Request $request, int $eventId)
    {
        $event = Event::findOrFail($eventId);

        $request->validate([
            'domain' => 'required|string|max:150',
            'is_primary' => 'nullable|boolean',
        ]);

        $cleanDomain = EventDomain::normalizeDomain($request->domain);

        if (empty($cleanDomain)) {
            return back()->with('error', 'Nama domain tidak valid.');
        }

        $existing = EventDomain::where('domain', $cleanDomain)->where('event_id', '!=', $eventId)->first();
        if ($existing) {
            return back()->with('error', "Domain '{$cleanDomain}' sudah terhubung ke event lain.");
        }

        $isPrimary = $request->boolean('is_primary');
        if ($isPrimary) {
            EventDomain::where('event_id', $eventId)->update(['is_primary' => false]);
            $event->update(['custom_domain' => $cleanDomain]);
        }

        EventDomain::updateOrCreate(
            ['domain' => $cleanDomain],
            [
                'event_id' => $eventId,
                'is_primary' => $isPrimary,
                'is_active' => true,
            ]
        );

        return back()->with('success', "Domain '{$cleanDomain}' berhasil ditambahkan ke event '{$event->title}'.");
    }

    /**
     * Delete Domain Alias
     */
    public function deleteDomain(int $domainId)
    {
        $domain = EventDomain::findOrFail($domainId);
        $name = $domain->domain;
        $domain->delete();

        return back()->with('success', "Domain alias '{$name}' berhasil dihapus.");
    }

    /**
     * Set Domain Alias as Primary
     */
    public function setPrimaryDomain(int $domainId)
    {
        $domain = EventDomain::findOrFail($domainId);
        EventDomain::where('event_id', $domain->event_id)->update(['is_primary' => false]);
        $domain->update(['is_primary' => true]);

        $domain->event->update(['custom_domain' => $domain->domain]);

        return back()->with('success', "'{$domain->domain}' sekarang menjadi domain utama event.");
    }

    /**
     * Set Event as Default
     */
    public function setDefaultEvent(int $id)
    {
        Event::query()->update(['is_default' => false]);
        $event = Event::findOrFail($id);
        $event->update(['is_default' => true]);

        return back()->with('success', "'{$event->title}' berhasil ditetapkan sebagai Event Utama (Default).");
    }

    /**
     * Delete Event
     */
    public function deleteEvent(int $id)
    {
        $event = Event::withCount('transactions')->findOrFail($id);

        if ($event->transactions_count > 0) {
            return back()->with('error', "Event '{$event->title}' tidak dapat dihapus karena sudah memiliki {$event->transactions_count} transaksi. Anda dapat mengubah status event menjadi Nonaktif.");
        }

        $eventTitle = $event->title;
        $event->delete();

        return back()->with('success', "Event '{$eventTitle}' berhasil dihapus.");
    }

    /**
     * Add Ticket Category to Event
     */
    public function storeCategory(Request $request, int $eventId)
    {
        $event = Event::findOrFail($eventId);

        $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:20',
            'quota' => 'required|integer|min:1',
            'price' => 'required|numeric|min:0',
            'early_bird_price' => 'nullable|numeric|min:0',
            'early_bird_end_date' => 'nullable|date',
            'min_age' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'sort_order' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'include_jersey' => 'nullable|boolean',
        ]);

        $event->ticketCategories()->create([
            'name' => $request->name,
            'code' => strtoupper(trim($request->code)),
            'quota' => $request->quota,
            'price' => $request->price,
            'early_bird_price' => $request->early_bird_price,
            'early_bird_end_date' => $request->early_bird_end_date,
            'min_age' => $request->input('min_age', 12),
            'description' => $request->description,
            'sort_order' => $request->input('sort_order', 0),
            'is_active' => $request->boolean('is_active', true),
            'include_jersey' => $request->boolean('include_jersey', true),
        ]);

        return back()->with('success', "Kategori tiket '{$request->name}' berhasil ditambahkan ke {$event->title}.");
    }

    /**
     * Update Category Quota and Early Bird
     */
    public function updateCategory(Request $request, int $id)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:20',
            'quota' => 'required|integer|min:0',
            'price' => 'required|numeric|min:0',
            'early_bird_price' => 'nullable|numeric|min:0',
            'early_bird_end_date' => 'nullable|date',
            'min_age' => 'nullable|integer|min:0',
            'is_active' => 'required|boolean',
            'include_jersey' => 'nullable|boolean',
        ]);

        $category = TicketCategory::findOrFail($id);
        $category->update([
            'name' => $request->name,
            'code' => strtoupper(trim($request->code)),
            'quota' => $request->quota,
            'price' => $request->price,
            'early_bird_price' => $request->early_bird_price,
            'early_bird_end_date' => $request->early_bird_end_date,
            'min_age' => $request->input('min_age', $category->min_age),
            'is_active' => (bool) $request->is_active,
            'include_jersey' => $request->has('include_jersey') ? $request->boolean('include_jersey') : $category->include_jersey,
        ]);

        return back()->with('success', "Kategori {$category->name} berhasil diperbarui.");
    }

    /**
     * Delete Ticket Category
     */
    public function deleteCategory(int $id)
    {
        $category = TicketCategory::findOrFail($id);

        if ($category->sold_count > 0 || $category->reserved_count > 0) {
            return back()->with('error', "Kategori '{$category->name}' tidak dapat dihapus karena sudah ada tiket terjual/dipesan. Anda dapat menonaktifkan status penjualan.");
        }

        $name = $category->name;
        $category->delete();

        return back()->with('success', "Kategori '{$name}' berhasil dihapus.");
    }

    /**
     * Settings Page (Tripay & Mailketing)
     */
    public function settings()
    {
        $mode = SystemSetting::get('tripay_mode');
        if ($mode === null) {
            $mode = SystemSetting::get('tripay_sandbox', true) ? 'sandbox' : 'production';
        }

        $settings = [
            'tripay_mode' => $mode,
            'tripay_sandbox' => $mode === 'sandbox',

            // Sandbox Credentials
            'tripay_sandbox_merchant_code' => SystemSetting::get('tripay_sandbox_merchant_code', SystemSetting::get('tripay_merchant_code', config('services.tripay.merchant_code', 'T39430'))),
            'tripay_sandbox_api_key' => SystemSetting::get('tripay_sandbox_api_key', SystemSetting::get('tripay_api_key', config('services.tripay.api_key', 'DEV-KTItaLxH6EY0VqEkbWrPFgkM8yunO9Btd7bMmNMi'))),
            'tripay_sandbox_private_key' => SystemSetting::get('tripay_sandbox_private_key', SystemSetting::get('tripay_private_key', config('services.tripay.sandbox_private_key', ''))),

            // Production Credentials
            'tripay_prod_merchant_code' => SystemSetting::get('tripay_prod_merchant_code', ''),
            'tripay_prod_api_key' => SystemSetting::get('tripay_prod_api_key', ''),
            'tripay_prod_private_key' => SystemSetting::get('tripay_prod_private_key', ''),

            // Legacy Fallbacks
            'tripay_merchant_code' => SystemSetting::get('tripay_merchant_code', config('services.tripay.merchant_code', 'T39430')),
            'tripay_api_key' => SystemSetting::get('tripay_api_key', config('services.tripay.api_key', '')),
            'tripay_private_key' => SystemSetting::get('tripay_private_key', config('services.tripay.private_key', '')),

            'mailketing_api_token' => SystemSetting::get('mailketing_api_token', config('services.mailketing.api_token', '')),
            'mailketing_sender_email' => SystemSetting::get('mailketing_sender_email', config('services.mailketing.sender_email', 'hi@jelatix.com')),
            'mailketing_sender_name' => SystemSetting::get('mailketing_sender_name', config('services.mailketing.sender_name', 'Panitia Event Lari')),
            'auto_generate_bib' => SystemSetting::get('auto_generate_bib', '1'),
        ];

        $tripayStatus = $this->tripayService->testConnection();
        $mailketingStatus = $this->mailketingService->checkStatus();

        return view('admin.settings', compact('settings', 'tripayStatus', 'mailketingStatus'));
    }

    /**
     * Test send email via Mailketing
     */
    public function testEmail(Request $request)
    {
        $request->validate([
            'recipient' => 'required|email|max:150',
            'sample_type' => 'nullable|string|in:pending_payment,invoice,eticket,simple',
        ]);

        $sampleType = $request->input('sample_type', 'invoice');
        $res = $this->mailketingService->sendSampleEmail($request->recipient, $sampleType);

        if (! empty($res['connected'])) {
            $typeName = $res['type_name'] ?? 'Transaksi';

            return back()->with('success', "Email contoh '{$typeName}' berhasil dikirim ke {$request->recipient} via Mailketing API.");
        }

        return back()->with('error', 'Gagal mengirim email: '.($res['error'] ?? 'Terjadi kesalahan pada server Mailketing.'));
    }

    /**
     * Save Settings
     */
    public function saveSettings(Request $request)
    {
        $keys = [
            'tripay_mode',
            'tripay_sandbox',
            'tripay_sandbox_merchant_code',
            'tripay_sandbox_api_key',
            'tripay_sandbox_private_key',
            'tripay_prod_merchant_code',
            'tripay_prod_api_key',
            'tripay_prod_private_key',
            'tripay_merchant_code',
            'tripay_api_key',
            'tripay_private_key',
            'mailketing_api_token',
            'mailketing_sender_email',
            'mailketing_sender_name',
            'auto_generate_bib',
        ];

        // 1. Handle mode synchronization
        if ($request->has('tripay_mode')) {
            $mode = $request->input('tripay_mode') === 'production' ? 'production' : 'sandbox';
            SystemSetting::set('tripay_mode', $mode, 'tripay');
            SystemSetting::set('tripay_sandbox', $mode === 'sandbox' ? '1' : '0', 'tripay');
        } elseif ($request->has('tripay_sandbox')) {
            $isSandbox = (bool) $request->input('tripay_sandbox');
            SystemSetting::set('tripay_sandbox', $isSandbox ? '1' : '0', 'tripay');
            SystemSetting::set('tripay_mode', $isSandbox ? 'sandbox' : 'production', 'tripay');
        }

        // 2. Save remaining settings
        foreach ($keys as $k) {
            if ($request->has($k) && ! in_array($k, ['tripay_mode', 'tripay_sandbox'])) {
                $group = str_starts_with($k, 'tripay') ? 'tripay' : (str_starts_with($k, 'mailketing') ? 'mailketing' : 'general');
                SystemSetting::set($k, $request->input($k), $group);
            }
        }

        // Invalidate payment channel cache so changes apply immediately
        cache()->flush();

        return back()->with('success', 'Pengaturan sistem berhasil disimpan.');
    }

    /**
     * Show visual E-Ticket background & layout editor for an event
     */
    public function eticketEditor(int $id)
    {
        $event = Event::with('ticketCategories')->findOrFail($id);
        $layout = $event->getResolvedEticketLayout();

        return view('admin.eticket_editor', compact('event', 'layout'));
    }

    /**
     * Save E-Ticket background image and element layout coordinates
     */
    public function saveEticketEditor(Request $request, int $id)
    {
        $event = Event::findOrFail($id);

        $request->validate([
            'eticket_template_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'eticket_layout_json' => 'nullable|string',
            'delete_template_image' => 'nullable|boolean',
        ]);

        $templatePath = $event->eticket_template_image;

        if ($request->boolean('delete_template_image')) {
            if ($templatePath && ! str_starts_with($templatePath, 'http') && file_exists(public_path($templatePath))) {
                @unlink(public_path($templatePath));
            }
            $templatePath = null;
        }

        if ($request->hasFile('eticket_template_image')) {
            if ($templatePath && ! str_starts_with($templatePath, 'http') && file_exists(public_path($templatePath))) {
                @unlink(public_path($templatePath));
            }

            $file = $request->file('eticket_template_image');
            $uploadDir = public_path('uploads/events');
            if (! file_exists($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $filename = 'eticket_'.Str::slug($event->slug).'_'.time().'.'.$file->getClientOriginalExtension();
            $file->move($uploadDir, $filename);
            $templatePath = 'uploads/events/'.$filename;
        }

        $resolvedLayout = $event->getResolvedEticketLayout();

        if ($request->filled('eticket_layout_json')) {
            $decoded = json_decode((string) $request->input('eticket_layout_json'), true);
            if (is_array($decoded)) {
                foreach ($resolvedLayout as $key => $defaults) {
                    if (isset($decoded[$key]) && is_array($decoded[$key])) {
                        $item = $decoded[$key];
                        $resolvedLayout[$key]['enabled'] = (bool) ($item['enabled'] ?? true);
                        $resolvedLayout[$key]['x'] = max(0, min(100, (float) ($item['x'] ?? $defaults['x'])));
                        $resolvedLayout[$key]['y'] = max(0, min(100, (float) ($item['y'] ?? $defaults['y'])));

                        if ($key === 'qr_code') {
                            $resolvedLayout[$key]['size'] = max(8, min(60, (int) ($item['size'] ?? $defaults['size'])));
                            $resolvedLayout[$key]['bg_white'] = (bool) ($item['bg_white'] ?? true);
                        } else {
                            $resolvedLayout[$key]['font_size'] = max(12, min(120, (int) ($item['font_size'] ?? $defaults['font_size'])));
                            $resolvedLayout[$key]['color'] = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($item['color'] ?? ''))
                                ? $item['color']
                                : $defaults['color'];
                            $resolvedLayout[$key]['align'] = in_array($item['align'] ?? '', ['left', 'center', 'right'], true)
                                ? $item['align']
                                : $defaults['align'];
                            $resolvedLayout[$key]['bold'] = (bool) ($item['bold'] ?? $defaults['bold']);
                        }
                    }
                }
            }
        }

        $event->update([
            'eticket_template_image' => $templatePath,
            'eticket_layout' => $resolvedLayout,
        ]);

        return back()->with('success', "Desain & tata letak E-Ticket untuk '{$event->title}' berhasil disimpan.");
    }
}
