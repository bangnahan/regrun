<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\JerseySize;
use App\Models\SystemSetting;
use App\Models\TicketCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_reseeding_keeps_manually_changed_settings_and_catalog(): void
    {
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        SystemSetting::set('mailketing_api_token', 'token-milik-panitia', 'mailketing');
        SystemSetting::set('tripay_private_key', 'kunci-produksi-asli', 'tripay');
        SystemSetting::set('tripay_sandbox', '0', 'tripay');
        $event = Event::where('slug', 'nusantara-run-2026')->firstOrFail();
        $event->update(['title' => 'Judul Diubah Admin', 'is_default' => false]);
        $category = TicketCategory::where('event_id', $event->id)->where('code', '5K')->firstOrFail();
        $category->update(['price' => 999999, 'quota' => 7]);
        JerseySize::where('size_code', 'XS')->update(['is_available' => false]);

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertSame('token-milik-panitia', SystemSetting::get('mailketing_api_token'));
        $this->assertSame('kunci-produksi-asli', SystemSetting::get('tripay_private_key'));
        $this->assertSame('0', SystemSetting::get('tripay_sandbox'));
        $this->assertSame(1, SystemSetting::where('key_name', 'tripay_sandbox')->count());

        $event->refresh();
        $this->assertSame('Judul Diubah Admin', $event->title);
        $this->assertFalse((bool) $event->is_default);

        $category->refresh();
        $this->assertSame(999999.0, (float) $category->price);
        $this->assertSame(7, $category->quota);
        $this->assertSame(3, TicketCategory::where('event_id', $event->id)->count());

        $this->assertFalse((bool) JerseySize::where('size_code', 'XS')->value('is_available'));
    }

    public function test_seeding_empty_database_creates_demo_data(): void
    {
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertSame('1', SystemSetting::get('tripay_sandbox'));
        $this->assertSame(9, JerseySize::count());
        $this->assertSame(3, TicketCategory::count());
        $this->assertSame(175000.0, (float) TicketCategory::where('code', '5K')->value('price'));
    }
}
