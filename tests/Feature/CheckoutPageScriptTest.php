<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\TicketCategory;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutPageScriptTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tanda kutip mentah dari json_encode pernah menutup atribut x-data lebih awal,
     * sehingga total dan biaya layanan di halaman checkout tidak pernah tampil.
     */
    public function test_checkout_alpine_component_stays_intact_with_participant_data(): void
    {
        $this->seed();
        $event = Event::firstOrFail();
        $category = TicketCategory::where('event_id', $event->id)->firstOrFail();

        $response = $this->withSession([
            'registration_event_id' => $event->id,
            'registration_started_at' => now()->timestamp,
            'registration_tickets' => [[
                'category_id' => $category->id,
                'category_name' => $category->name,
                'category_code' => $category->code,
                'quantity' => 1,
                'price' => 0,
                'include_jersey' => false,
            ]],
            'registration_participants' => [[
                'full_name' => 'Budi "Bo\'im" &quot;Santoso',
                'email' => 'budi@example.com',
                'phone_number' => '081234567890',
                'bib_name' => 'BUDI',
            ]],
        ])->get(route('register.step_checkout'));

        $response->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $component = $document->querySelector('[x-data*="fillFromParticipant1"]')?->getAttribute('x-data');

        $this->assertNotNull($component);
        $this->assertStringContainsString('formatRupiah(num)', $component);
        $this->assertStringEndsWith('}', $component);
        $this->assertSame(1, preg_match('/let p1Name = (".*");/', $component, $matches));
        $this->assertSame('Budi "Bo\'im" &quot;Santoso', json_decode($matches[1]));
    }
}
