<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\JerseySize;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreeEventAndJerseyVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_unchecking_singlet_and_long_sleeve_saves_false_and_hides_options_on_registration(): void
    {
        $admin = User::first();

        // Create event with jersey enabled, but singlet and long sleeve UNCHECKED (omitted from POST)
        $response = $this->actingAs($admin)->post(route('admin.events.store'), [
            'title' => 'Short Sleeve Only Run',
            'slug' => 'short-sleeve-only-run',
            'race_date' => '2026-12-20',
            'race_start_time' => '06:00:00',
            'venue_name' => 'Lapangan Merdeka',
            'allow_jersey_options' => '1',
            'seed_default_categories' => '1',
            'is_active' => '1',
        ]);

        $response->assertSessionHasNoErrors();

        $event = Event::where('slug', 'short-sleeve-only-run')->firstOrFail();
        $this->assertTrue($event->allow_jersey_options);
        $this->assertFalse($event->allow_singlet);
        $this->assertFalse($event->allow_long_sleeve);

        $category = $event->ticketCategories()->firstOrFail();

        // Step 1 -> Step 2
        $step2 = $this->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [$category->id => 1],
        ]);

        $step2->assertStatus(200);
        $step2->assertSee('Lengan Pendek');
        $step2->assertDontSee('Singlet / Tanpa Lengan');
        $step2->assertDontSee('Lengan Panjang (+Rp');
    }

    public function test_event_without_jersey_hides_jersey_fields_and_registers_cleanly(): void
    {
        $admin = User::first();
        $event = Event::first();

        // Update event with allow_jersey_options UNCHECKED
        $this->actingAs($admin)->post(route('admin.events.update', ['id' => $event->id]), [
            'title' => $event->title,
            'slug' => $event->slug,
            'race_date' => $event->race_date->format('Y-m-d'),
            'race_start_time' => '06:00:00',
            'venue_name' => $event->venue_name,
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertFalse($event->allow_jersey_options);

        $category = TicketCategory::where('event_id', $event->id)->firstOrFail();

        // Step 1 -> Step 2
        $step2 = $this->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [$category->id => 1],
        ]);
        $step2->assertStatus(200);
        $step2->assertDontSee('Ukuran Jersey Event');
        $step2->assertDontSee('Model Lengan Jersey');

        // Step 2 -> Step 3 without jersey fields
        $step3 = $this->post(route('register.step_checkout'), [
            'participants' => [
                [
                    'full_name' => 'Pelari Tanpa Jersey',
                    'identity_number' => '3201010101010077',
                    'gender' => 'L',
                    'date_of_birth' => '1994-03-10',
                    'phone_number' => '081234567890',
                    'email' => 'no_jersey@example.com',
                    'blood_type' => 'O',
                    'bib_name' => 'NOJERSEY',
                    'emergency_contact_name' => 'Kontak',
                    'emergency_contact_phone' => '081299990001',
                    'emergency_contact_relation' => 'Kerabat',
                ],
            ],
        ]);
        $step3->assertStatus(200);

        $this->post(route('register.process_payment'), [
            'buyer_name' => 'Pelari Tanpa Jersey',
            'buyer_email' => 'no_jersey@example.com',
            'buyer_phone' => '081234567890',
            'payment_method' => 'QRIS',
            'agree_terms' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('participants', [
            'full_name' => 'Pelari Tanpa Jersey',
            'jersey_size_id' => null,
            'jersey_type' => 'none',
            'jersey_surcharge' => 0,
        ]);

        $trx = Transaction::where('buyer_email', 'no_jersey@example.com')->firstOrFail();
        $orderView = $this->get(route('order.show', ['invoice' => $trx->invoice_number]));
        $orderView->assertStatus(200);
    }

    public function test_free_event_skips_tripay_and_marks_paid_immediately(): void
    {
        Http::fake();

        $event = Event::first();
        $event->update([
            'allow_jersey_options' => false,
            'allow_singlet' => false,
            'allow_long_sleeve' => false,
            'auto_generate_bib' => true,
        ]);

        $freeCategory = TicketCategory::create([
            'event_id' => $event->id,
            'name' => 'Fun Run Gratis 5K',
            'code' => 'FREE5K',
            'price' => 0,
            'quota' => 100,
            'min_age' => 10,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Step 1 -> Step 2
        $this->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [$freeCategory->id => 1],
        ])->assertStatus(200);

        // Step 2 -> Step 3
        $step3 = $this->post(route('register.step_checkout'), [
            'participants' => [
                [
                    'full_name' => 'Peserta Event Gratis',
                    'identity_number' => '3201010101010088',
                    'gender' => 'P',
                    'date_of_birth' => '1998-07-20',
                    'phone_number' => '081234567899',
                    'email' => 'gratis@example.com',
                    'blood_type' => 'A',
                    'bib_name' => 'GRATIS',
                    'emergency_contact_name' => 'Kontak',
                    'emergency_contact_phone' => '081299990002',
                    'emergency_contact_relation' => 'Orang Tua',
                ],
            ],
        ]);
        $step3->assertStatus(200);
        $step3->assertSee('Pendaftaran Event Gratis (Rp 0)');
        $step3->assertSee('Selesaikan Pendaftaran Gratis');
        $step3->assertDontSee('Lanjut Pembayaran Tripay');

        // Step 3 -> Process free registration
        $payResponse = $this->post(route('register.process_payment'), [
            'buyer_name' => 'Peserta Event Gratis',
            'buyer_email' => 'gratis@example.com',
            'buyer_phone' => '081234567899',
            'payment_method' => 'FREE',
            'agree_terms' => '1',
        ]);

        $trx = Transaction::where('buyer_email', 'gratis@example.com')->firstOrFail();
        $payResponse->assertRedirect(route('order.show', ['invoice' => $trx->invoice_number]));

        $this->assertSame('PAID', $trx->status);
        $this->assertSame('FREE', $trx->payment_method);
        $this->assertEquals(0, (float) $trx->subtotal);
        $this->assertEquals(0, (float) $trx->fee_amount);
        $this->assertEquals(0, (float) $trx->grand_total);
        $this->assertNotNull($trx->paid_at);

        $freeCategory->refresh();
        $this->assertSame(1, $freeCategory->sold_count);
        $this->assertSame(0, $freeCategory->reserved_count);

        $participant = $trx->participants()->firstOrFail();
        $this->assertNotNull($participant->bib_number);

        // Tripay HTTP must NEVER be called for free events
        Http::assertNothingSent();
    }

    public function test_category_include_jersey_allows_mixed_free_no_jersey_and_paid_with_jersey(): void
    {
        $admin = User::first();
        $event = Event::first();
        $event->update([
            'allow_jersey_options' => true,
            'allow_singlet' => true,
            'allow_long_sleeve' => true,
            'long_sleeve_price' => 20000,
        ]);

        // Admin creates a free category WITHOUT jersey
        $this->actingAs($admin)->post(route('admin.events.categories.store', ['id' => $event->id]), [
            'name' => '5K Gratis Tanpa Jersey',
            'code' => 'FREE5K',
            'quota' => 200,
            'price' => 0,
            'include_jersey' => '0',
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $freeCat = TicketCategory::where('event_id', $event->id)->where('code', 'FREE5K')->firstOrFail();
        $this->assertFalse($freeCat->include_jersey);

        // Paid category WITH jersey
        $paidCat = TicketCategory::where('event_id', $event->id)->where('price', '>', 0)->firstOrFail();
        $this->assertTrue($paidCat->include_jersey);

        $sizeL = JerseySize::where('size_code', 'L')->firstOrFail();

        // Select 1 free (no jersey) + 1 paid (with jersey)
        $step2 = $this->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [
                $freeCat->id => 1,
                $paidCat->id => 1,
            ],
        ]);
        $step2->assertStatus(200);
        $step2->assertSee('tidak menyertakan jersey');
        $step2->assertSee('Ukuran Jersey Event');

        // Submit step 2: participant 0 (free) has NO jersey fields, participant 1 (paid) selects L Long
        $step3 = $this->post(route('register.step_checkout'), [
            'participants' => [
                [
                    'full_name' => 'Peserta Gratis',
                    'identity_number' => '3201010101010111',
                    'gender' => 'L',
                    'date_of_birth' => '1995-01-01',
                    'phone_number' => '081234567801',
                    'email' => 'p1gratis@example.com',
                    'blood_type' => 'O',
                    'bib_name' => 'GRATIS1',
                    'emergency_contact_name' => 'Kontak',
                    'emergency_contact_phone' => '081299990001',
                    'emergency_contact_relation' => 'Kerabat',
                ],
                [
                    'full_name' => 'Peserta Pakai Jersey',
                    'identity_number' => '3201010101010222',
                    'gender' => 'P',
                    'date_of_birth' => '1996-02-02',
                    'phone_number' => '081234567802',
                    'email' => 'p2jersey@example.com',
                    'jersey_size_id' => $sizeL->id,
                    'jersey_type' => 'long',
                    'blood_type' => 'A',
                    'bib_name' => 'JERSEY2',
                    'emergency_contact_name' => 'Kontak',
                    'emergency_contact_phone' => '081299990002',
                    'emergency_contact_relation' => 'Teman',
                ],
            ],
        ]);

        $step3->assertStatus(200);
        $step3->assertSee('Tambahan Lengan Panjang');

        $this->post(route('register.process_payment'), [
            'buyer_name' => 'Pembeli Campur',
            'buyer_email' => 'campur@example.com',
            'buyer_phone' => '081234567890',
            'payment_method' => 'QRIS',
            'agree_terms' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('participants', [
            'full_name' => 'Peserta Gratis',
            'jersey_size_id' => null,
            'jersey_type' => 'none',
            'jersey_surcharge' => 0,
        ]);

        $this->assertDatabaseHas('participants', [
            'full_name' => 'Peserta Pakai Jersey',
            'jersey_size_id' => $sizeL->id,
            'jersey_type' => 'long',
            'jersey_surcharge' => 20000,
        ]);
    }
}
