<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TicketOrderLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_rejects_one_hundred_tickets_in_a_single_category(): void
    {
        $event = Event::first();
        $category = $this->createFreeCategory($event);

        $response = $this->from(route('register.index'))->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [$category->id => 100],
        ]);

        $response->assertRedirect(route('register.index'));
        $response->assertSessionHasErrors(["tickets.{$category->id}" => 'Maksimal 10 tiket per pesanan.']);
        $response->assertSessionMissing('registration_tickets');
    }

    public function test_rejects_total_above_limit_split_across_categories(): void
    {
        $event = Event::first();
        $categoryIds = TicketCategory::where('event_id', $event->id)->pluck('id');
        $this->assertCount(3, $categoryIds);

        $response = $this->from(route('register.index'))->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => $categoryIds->mapWithKeys(fn ($id) => [$id => 10])->all(),
        ]);

        $response->assertRedirect(route('register.index'));
        $response->assertSessionHas('error', 'Maksimal 10 tiket per pesanan. Anda memilih 30 tiket.');
        $response->assertSessionMissing('registration_tickets');
    }

    public function test_payment_step_rejects_oversized_order_left_in_session(): void
    {
        $event = Event::first();
        $category = $this->createFreeCategory($event);

        $response = $this->withSession([
            'registration_event_id' => $event->id,
            'registration_tickets' => [[
                'category_id' => $category->id,
                'quantity' => 100,
                'price' => 0,
            ]],
            'registration_participants' => array_fill(0, 100, $this->participantPayload('sesi-lama')),
        ])->post(route('register.process_payment'), $this->buyerPayload('sesi-lama@example.com'));

        $response->assertRedirect(route('register.index'));
        $response->assertSessionHas('error', 'Maksimal 10 tiket per pesanan. Silakan pilih ulang tiket Anda.');
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, $category->fresh()->sold_count);
    }

    public function test_accepts_ten_tickets_and_registers_all_participants(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.mailketing.co.id/*' => Http::response(['status' => 'success'])]);

        $event = Event::first();
        $event->update(['allow_jersey_options' => false]);
        $category = $this->createFreeCategory($event);

        $this->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [$category->id => 10],
        ])->assertOk();

        $participants = [];
        for ($i = 0; $i < 10; $i++) {
            $participants[] = $this->participantPayload("peserta{$i}");
        }
        $this->post(route('register.step_checkout'), ['participants' => $participants])->assertOk();

        $response = $this->post(route('register.process_payment'), $this->buyerPayload('rombongan@example.com'));

        $transaction = Transaction::where('buyer_email', 'rombongan@example.com')->firstOrFail();
        $response->assertRedirect(route('order.show', ['invoice' => $transaction->invoice_number]));
        $this->assertSame('PAID', $transaction->status);
        $this->assertSame(10, $transaction->participants()->count());
        $this->assertSame(10, $category->fresh()->sold_count);
    }

    private function createFreeCategory(Event $event): TicketCategory
    {
        return TicketCategory::create([
            'event_id' => $event->id,
            'name' => 'Fun Run Gratis',
            'code' => 'FREE5K',
            'price' => 0,
            'quota' => 500,
            'min_age' => 10,
            'is_active' => true,
            'sort_order' => 9,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function participantPayload(string $name): array
    {
        return [
            'full_name' => "Pelari {$name}",
            'identity_number' => '3201010101010001',
            'gender' => 'L',
            'date_of_birth' => '1995-01-01',
            'phone_number' => '081234567890',
            'email' => "{$name}@example.com",
            'blood_type' => 'O',
            'bib_name' => 'PELARI',
            'emergency_contact_name' => 'Kontak',
            'emergency_contact_phone' => '081200000000',
            'emergency_contact_relation' => 'Saudara',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buyerPayload(string $email): array
    {
        return [
            'buyer_name' => 'Ketua Rombongan',
            'buyer_email' => $email,
            'buyer_phone' => '081234567890',
            'payment_method' => 'FREE',
            'agree_terms' => '1',
        ];
    }
}
