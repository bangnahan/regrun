<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveCategoryRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_step_rejects_inactive_category_sent_directly(): void
    {
        $category = $this->createInactiveFreeCategory();

        $response = $this->from(route('register.index'))->post(route('register.step_participants'), [
            'event_id' => $category->event_id,
            'tickets' => [$category->id => 1],
        ]);

        $response->assertRedirect(route('register.index'));
        $response->assertSessionHas('error', 'Maaf, penjualan tiket Fun Run Gratis sudah ditutup.');
        $response->assertSessionMissing('registration_tickets');
    }

    public function test_payment_step_rejects_category_deactivated_after_session_started(): void
    {
        $category = $this->createInactiveFreeCategory();

        $response = $this->from(route('register.step_checkout'))->withSession([
            'registration_event_id' => $category->event_id,
            'registration_started_at' => now()->timestamp,
            'registration_tickets' => [[
                'category_id' => $category->id,
                'quantity' => 1,
                'price' => 0,
                'include_jersey' => false,
            ]],
            'registration_participants' => [[
                'full_name' => 'Pelari Sesi Lama',
                'identity_number' => '3201010101010001',
                'gender' => 'L',
                'date_of_birth' => '1995-01-01',
                'phone_number' => '081234567890',
                'email' => 'sesi-lama@example.com',
                'blood_type' => 'O',
                'bib_name' => 'PELARI',
                'emergency_contact_name' => 'Kontak',
                'emergency_contact_phone' => '081200000000',
                'emergency_contact_relation' => 'Saudara',
            ]],
        ])->post(route('register.process_payment'), [
            'buyer_name' => 'Pelari Sesi Lama',
            'buyer_email' => 'sesi-lama@example.com',
            'buyer_phone' => '081234567890',
            'payment_method' => 'FREE',
            'agree_terms' => '1',
        ]);

        $response->assertRedirect(route('register.step_checkout'));
        $response->assertSessionHas('error', 'Maaf, penjualan tiket Fun Run Gratis sudah ditutup.');
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, $category->fresh()->sold_count);
    }

    private function createInactiveFreeCategory(): TicketCategory
    {
        $this->seed();

        return TicketCategory::create([
            'event_id' => Event::firstOrFail()->id,
            'name' => 'Fun Run Gratis',
            'code' => 'FREE5K',
            'price' => 0,
            'quota' => 500,
            'min_age' => 10,
            'is_active' => false,
            'sort_order' => 9,
        ]);
    }
}
