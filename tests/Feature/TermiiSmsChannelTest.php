<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\MessageService;
use App\Services\Messaging\MessageChannel;
use App\Services\Messaging\TermiiSmsChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TermiiSmsChannelTest extends TestCase
{
    use RefreshDatabase;

    private function bindTermii(array $overrides = []): TermiiSmsChannel
    {
        config(['shop.messaging.termii.api_key' => 'test-termii-key']);
        config(['shop.messaging.termii.sender_id' => 'AldidsBuy']);
        config(['shop.messaging.termii.channel' => 'generic']);
        foreach ($overrides as $key => $value) {
            config(['shop.messaging.termii.'.$key => $value]);
        }

        $channel = new TermiiSmsChannel;
        $this->app->instance(MessageChannel::class, $channel);

        return $channel;
    }

    public function test_sms_send_posts_to_termii_with_normalized_number(): void
    {
        [$user, $team] = $this->makeShopUser();
        $this->bindTermii();
        Http::fake([
            'api.ng.termii.com/*' => Http::response(['message_id' => 'termii-msg-1', 'status' => 'ok'], 200),
        ]);

        $customer = Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'Sms Tester', 'phone' => '08061559532',
            'sms_opt_in' => true,
        ]);

        $log = app(MessageService::class)->send($team->id, $customer, 'sms', 'receipt', [], 'Your receipt is ready.');

        $this->assertSame('sent', $log->status);
        $this->assertSame('termii-msg-1', $log->provider_id);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.ng.termii.com/api/sms/send')
                && $request->data()['api_key'] === 'test-termii-key'
                && $request->data()['to'] === '2348061559532'
                && $request->data()['from'] === 'AldidsBuy'
                && $request->data()['type'] === 'plain'
                && $request->data()['channel'] === 'generic';
        });
    }

    public function test_missing_termii_key_fails_cleanly(): void
    {
        [$user, $team] = $this->makeShopUser();
        config(['shop.messaging.termii.api_key' => null]);
        $this->app->instance(MessageChannel::class, new TermiiSmsChannel);

        $result = app(MessageChannel::class)->send('sms', '08061559532', 'Hello');

        $this->assertNotNull($result['error']);
        $this->assertStringContainsString('TERMII_API_KEY', $result['error']);
    }

    public function test_termii_api_error_is_captured(): void
    {
        $this->bindTermii();
        Http::fake([
            'api.ng.termii.com/*' => Http::response(['message' => 'Invalid sender id'], 400),
        ]);

        $result = app(MessageChannel::class)->send('sms', '+2348061559532', 'Hello');

        $this->assertNotNull($result['error']);
        $this->assertStringContainsString('Invalid sender id', $result['error']);
    }
}
