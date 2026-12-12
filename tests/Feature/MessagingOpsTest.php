<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MessageLog;
use App\Services\MessagingReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MessagingOpsTest extends TestCase
{
    use RefreshDatabase;

    private function failedLog(array $overrides = []): MessageLog
    {
        [$user, $team] = $this->makeShopUser();
        $customer = Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'Ops Tester', 'phone' => '08061559532',
            'whatsapp_opt_in' => true, 'sms_opt_in' => true,
        ]);

        return MessageLog::withoutGlobalScope('shop')->create(array_merge([
            'shop_id' => $team->id, 'customer_id' => $customer->id, 'channel' => 'sms',
            'to' => '+2348061559532', 'body' => 'Hello', 'status' => 'failed',
            'provider_id' => 'prov-123', 'error' => 'Temporary failure',
        ], $overrides));
    }

    public function test_termii_webhook_updates_delivery_status(): void
    {
        $log = $this->failedLog(['status' => 'sent', 'error' => null]);

        $this->postJson('/webhooks/termii', [
            'message_id' => 'prov-123', 'status' => 'failed', 'message' => 'handset unreachable',
        ])->assertOk()->assertJson(['received' => true]);

        $this->assertSame('failed', $log->fresh()->status);
        $this->assertSame('handset unreachable', $log->fresh()->error);
    }

    public function test_whatsapp_webhook_verify_handshake_and_status_update(): void
    {
        config(['shop.messaging.whatsapp.verify_token' => 'verify-me']);
        $log = $this->failedLog(['channel' => 'whatsapp', 'provider_id' => 'wamid.1', 'status' => 'sent', 'error' => null]);

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=challenge42')
            ->assertOk()->assertSeeText('challenge42');

        $this->postJson('/webhooks/whatsapp', [
            'entry' => [[
                'changes' => [[
                    'value' => ['statuses' => [[
                        'id' => 'wamid.1', 'status' => 'failed',
                        'errors' => [['title' => 'Undeliverable']],
                    ]]],
                ]],
            ]],
        ])->assertOk();

        $this->assertSame('failed', $log->fresh()->status);
        $this->assertSame('Undeliverable', $log->fresh()->error);
    }

    public function test_retry_command_resends_failed_messages_with_backoff(): void
    {
        $log = $this->failedLog();
        // Backdate so the (0² × 5m) initial backoff has elapsed.
        $log->forceFill(['updated_at' => now()->subMinutes(10)])->save();

        $this->artisan('shop:retry-failed-messages')->assertSuccessful();

        $log->refresh();
        $this->assertSame(1, (int) $log->attempts);
        $this->assertSame('sent', $log->status); // log provider in tests resolves ok
    }

    public function test_provider_balance_command_reads_termii_balance(): void
    {
        config(['shop.messaging.provider' => 'termii']);
        config(['shop.messaging.termii.api_key' => 'test-key']);
        Http::fake([
            'api.ng.termii.com/api/check-balance*' => Http::response(['balance' => 1234.5], 200),
        ]);

        $this->artisan('shop:check-provider-balance')
            ->assertSuccessful()
            ->expectsOutputToContain('1,234.50');
    }

    public function test_backup_command_writes_gzipped_sqlite_dump(): void
    {
        Storage::fake('local');
        $tmp = tempnam(sys_get_temp_dir(), 'backup-test-');
        // Isolated connection so purging it cannot disturb the test transaction.
        config(['database.connections.backup_test' => [
            'driver' => 'sqlite',
            'database' => $tmp,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        config(['database.default' => 'backup_test']);
        Schema::connection('backup_test')->create('probe_table', fn ($t) => $t->increments('id'));

        try {
            $this->artisan('shop:backup')->assertSuccessful();

            $files = Storage::disk('local')->files('backups');
            $this->assertNotEmpty($files);
            $contents = gzdecode(Storage::disk('local')->get($files[0]));
            $this->assertStringContainsString('probe_table', $contents);
        } finally {
            @unlink($tmp);
            config(['database.default' => 'sqlite']);
            DB::purge('backup_test');
        }
    }

    public function test_messaging_readiness_reports_missing_credentials_and_manual_approvals(): void
    {
        config(['shop.messaging.provider' => 'whatsapp']);
        config(['shop.messaging.whatsapp.phone_number_id' => null]);
        config(['shop.messaging.whatsapp.access_token' => null]);
        config(['shop.messaging.whatsapp.template_name' => null]);

        $checks = collect(app(MessagingReadiness::class)->checks())
            ->keyBy('key');
        $this->assertSame('ok', $checks['provider']['status']);
        $this->assertSame('missing', $checks['whatsapp_credentials']['status']);
        $this->assertStringContainsString('WHATSAPP_PHONE_NUMBER_ID', $checks['whatsapp_credentials']['detail']);
        $this->assertSame('action', $checks['whatsapp_template']['status']);
        $this->assertStringContainsString('Meta', $checks['whatsapp_template']['detail']);
        $this->assertFalse(app(MessagingReadiness::class)->ready());

        config(['shop.messaging.whatsapp.phone_number_id' => '123', 'shop.messaging.whatsapp.access_token' => 'tok']);
        $this->assertTrue(app(MessagingReadiness::class)->ready());
    }

    public function test_check_messaging_command_lists_checklist(): void
    {
        config(['shop.messaging.provider' => 'termii']);
        config(['shop.messaging.termii.api_key' => 'test-key']);

        $this->artisan('shop:check-messaging')
            ->assertSuccessful()
            ->expectsOutputToContain('Messaging readiness')
            ->expectsOutputToContain('Termii API key')
            ->expectsOutputToContain('sender ID');

        config(['shop.messaging.provider' => 'log']);
        $this->artisan('shop:check-messaging', ['--strict' => true])
            ->assertFailed();
    }

    public function test_sentry_config_is_published_and_disabled_without_dsn(): void
    {
        $this->assertFileExists(config_path('sentry.php'));
        $this->assertArrayHasKey('dsn', config('sentry'));
        $this->assertEmpty(config('sentry.dsn')); // no DSN in test env => SDK disabled, app unaffected
    }
}
