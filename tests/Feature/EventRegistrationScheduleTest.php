<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\JerseySize;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventRegistrationScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_set_and_extend_registration_schedule(): void
    {
        $admin = User::first();
        $event = Event::first();

        $openAt = now()->addDays(2)->format('Y-m-d\TH:i');
        $closeAt = now()->addDays(10)->format('Y-m-d\TH:i');

        $response = $this->actingAs($admin)->post(route('admin.events.update', ['id' => $event->id]), [
            'title' => $event->title,
            'slug' => $event->slug,
            'race_date' => $event->race_date->format('Y-m-d'),
            'race_start_time' => '06:00:00',
            'venue_name' => $event->venue_name,
            'is_active' => '1',
            'registration_open_at' => $openAt,
            'registration_close_at' => $closeAt,
        ]);

        $response->assertSessionHasNoErrors();
        $event->refresh();

        $this->assertNotNull($event->registration_open_at);
        $this->assertNotNull($event->registration_close_at);
        $this->assertTrue($event->isRegistrationUpcoming());

        // Now accelerate opening (set open_at to past) -> immediately opens
        $this->actingAs($admin)->post(route('admin.events.update', ['id' => $event->id]), [
            'title' => $event->title,
            'slug' => $event->slug,
            'race_date' => $event->race_date->format('Y-m-d'),
            'race_start_time' => '06:00:00',
            'venue_name' => $event->venue_name,
            'is_active' => '1',
            'registration_open_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'registration_close_at' => $closeAt,
        ])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertTrue($event->isRegistrationOpen());
    }

    public function test_upcoming_event_shows_countdown_on_page_and_blocks_post(): void
    {
        $event = Event::first();
        $event->update([
            'registration_open_at' => now()->addHours(3),
            'registration_close_at' => now()->addDays(5),
        ]);
        $category = TicketCategory::where('event_id', $event->id)->first();

        // Homepage shows upcoming badge
        $home = $this->get(route('register.index'));
        $home->assertStatus(200);
        $home->assertSee('Segera Dibuka');

        // Event page is accessible and shows countdown
        $eventPage = $this->get(route('register.event', ['slug' => $event->slug]));
        $eventPage->assertStatus(200);
        $eventPage->assertSee('SEGERA DIBUKA');
        $eventPage->assertSee('Muat Ulang Halaman');

        // Direct POST to step_participants is blocked
        $post = $this->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [$category->id => 1],
        ]);
        $post->assertSessionHas('error');
        $this->assertNull(session('registration_tickets'));
    }

    public function test_closed_event_blocks_new_registrations_but_allows_1_hour_grace_period(): void
    {
        $event = Event::first();
        $category = TicketCategory::where('event_id', $event->id)->first();
        $size = JerseySize::first();

        // Close event 30 minutes ago (within 60-min grace period)
        $closeTime = now()->subMinutes(30);
        $event->update([
            'registration_open_at' => now()->subDays(5),
            'registration_close_at' => $closeTime,
        ]);

        // 1. Homepage shows closed badge
        $home = $this->get(route('register.index'));
        $home->assertStatus(200);
        $home->assertSee('Pendaftaran Ditutup');

        // 2. New user trying to start registration is blocked
        $newAttempt = $this->post(route('register.step_participants'), [
            'event_id' => $event->id,
            'tickets' => [$category->id => 1],
        ]);
        $newAttempt->assertSessionHas('error');

        // 3. Existing user who started 40 minutes ago (before close) IS allowed within 1-hour grace period
        $startedBeforeClose = $closeTime->copy()->subMinutes(10)->timestamp;
        $this->assertTrue($event->canAcceptSessionRegistration($startedBeforeClose));

        $step3 = $this->withSession([
            'registration_event_id' => $event->id,
            'registration_started_at' => $startedBeforeClose,
            'registration_tickets' => [[
                'category_id' => $category->id,
                'category_name' => $category->name,
                'category_code' => $category->code,
                'category' => ['id' => $category->id, 'name' => $category->name, 'code' => $category->code],
                'quantity' => 1,
                'price' => $category->current_price,
            ]],
        ])->post(route('register.step_checkout'), [
            'participants' => [[
                'full_name' => 'Pelari Toleransi',
                'identity_number' => '3201010101010055',
                'gender' => 'L',
                'date_of_birth' => '1995-01-01',
                'phone_number' => '08123456789',
                'email' => 'toleransi@example.com',
                'jersey_size_id' => $size->id,
                'jersey_type' => 'short',
                'blood_type' => 'O',
                'bib_name' => 'TOLERANSI',
                'emergency_contact_name' => 'Kontak',
                'emergency_contact_phone' => '081299990001',
                'emergency_contact_relation' => 'Kerabat',
            ]],
        ]);

        $step3->assertStatus(200);

        // 4. Past 60-minute grace period (closed 65 mins ago) -> rejected
        $event->update(['registration_close_at' => now()->subMinutes(65)]);
        $this->assertFalse($event->canAcceptSessionRegistration(now()->subMinutes(70)->timestamp));

        $expiredAttempt = $this->post(route('register.step_checkout'), [
            'participants' => [[
                'full_name' => 'Pelari Terlambat',
                'identity_number' => '3201010101010056',
                'gender' => 'L',
                'date_of_birth' => '1995-01-01',
                'phone_number' => '08123456789',
                'email' => 'telat@example.com',
                'jersey_size_id' => $size->id,
                'jersey_type' => 'short',
                'blood_type' => 'O',
                'bib_name' => 'TELAT',
                'emergency_contact_name' => 'Kontak',
                'emergency_contact_phone' => '081299990001',
                'emergency_contact_relation' => 'Kerabat',
            ]],
        ]);
        $expiredAttempt->assertRedirect(route('register.event', ['slug' => $event->slug]));
        $expiredAttempt->assertSessionHas('error');
    }
}
