<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    private const LEGACY_REPO_KEY = 'yNQJm-Ozybz-wRDDa-ncqiY-PZ280';

    public function test_seeding_twice_does_not_plant_tripay_private_keys(): void
    {
        config([
            'services.tripay.private_key' => null,
            'services.tripay.sandbox_private_key' => null,
        ]);

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertSame('', SystemSetting::get('tripay_private_key'));
        $this->assertSame('', SystemSetting::get('tripay_sandbox_private_key'));
        $this->assertNull(SystemSetting::get('tripay_prod_private_key'));
        $this->assertDatabaseMissing('system_settings', ['key_value' => self::LEGACY_REPO_KEY]);
    }

    public function test_seeding_takes_tripay_private_keys_from_config(): void
    {
        config([
            'services.tripay.private_key' => 'kunci-dari-env',
            'services.tripay.sandbox_private_key' => 'kunci-sandbox-dari-env',
        ]);

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertSame('kunci-dari-env', SystemSetting::get('tripay_private_key'));
        $this->assertSame('kunci-sandbox-dari-env', SystemSetting::get('tripay_sandbox_private_key'));
    }
}
