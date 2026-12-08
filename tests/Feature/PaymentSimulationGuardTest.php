<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\Transaction;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentSimulationGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SystemSetting::set('tripay_mode', 'sandbox', 'tripay');
        SystemSetting::set('tripay_sandbox', '1', 'tripay');
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function productionSignals(): array
    {
        return [
            'APP_ENV=prod' => ['prod', []],
            'APP_ENV=staging' => ['staging', []],
            'APP_ENV=local tanpa izin simulasi' => ['local', []],
            'TRIPAY_MODE=production' => ['testing', ['services.tripay.mode' => 'production']],
            'TRIPAY_MODE tidak dikenal' => ['testing', ['services.tripay.mode' => 'live']],
            'TRIPAY_SANDBOX=false' => ['testing', ['services.tripay.sandbox' => false]],
            'TRIPAY_SANDBOX=off' => ['testing', ['services.tripay.sandbox' => 'off']],
            'TRIPAY_SANDBOX=production' => ['testing', ['services.tripay.sandbox' => 'production']],
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    #[DataProvider('productionSignals')]
    public function test_simulate_pay_returns_403_when_any_source_signals_production(string $environment, array $config): void
    {
        $transaction = $this->createUnpaidTransaction();
        $this->app['env'] = $environment;
        config($config);

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->post(route('order.simulate_pay', ['invoice' => $transaction->invoice_number]));

        $response->assertForbidden();
        $this->assertSame('UNPAID', $transaction->fresh()->status);
    }

    public function test_order_page_hides_simulate_button_when_app_env_is_not_allowlisted(): void
    {
        $transaction = $this->createUnpaidTransaction();
        $this->app['env'] = 'prod';

        $response = $this->get(route('order.show', ['invoice' => $transaction->invoice_number]));

        $response->assertOk();
        $response->assertDontSee('Simulasikan Bayar Lunas');
    }

    public function test_local_environment_with_explicit_opt_in_allows_simulation(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.mailketing.co.id/*' => Http::response(['status' => 'success']),
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        ]);
        $transaction = $this->createUnpaidTransaction();
        $this->app['env'] = 'local';
        config(['services.tripay.allow_simulation' => true]);

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->post(route('order.simulate_pay', ['invoice' => $transaction->invoice_number]));

        $response->assertRedirect(route('order.show', ['invoice' => $transaction->invoice_number]));
        $this->assertSame('PAID', $transaction->fresh()->status);
    }

    private function createUnpaidTransaction(): Transaction
    {
        return Transaction::create([
            'event_id' => Event::firstOrFail()->id,
            'invoice_number' => 'INV-SIMULASI-01',
            'tripay_merchant_ref' => 'TRX-SIMULASI-01',
            'buyer_name' => 'Penebak Invoice',
            'buyer_email' => 'penebak@example.com',
            'buyer_phone' => '081234567890',
            'subtotal' => 175000,
            'fee_amount' => 4500,
            'grand_total' => 179500,
            'payment_method' => 'QRIS',
            'payment_channel_code' => 'QRIS',
            'status' => 'UNPAID',
            'expires_at' => now()->addHour(),
        ]);
    }
}
