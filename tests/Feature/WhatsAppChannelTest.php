<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\MessageService;
use App\Services\Messaging\MessageChannel;
use App\Services\Messaging\MetaWhatsAppChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppChannelTest extends TestCase
{
    use RefreshDatabase;

    private function bindMetaChannel(): MetaWhatsAppChannel
    {
        config(['shop.messaging.whatsapp.phone_number_id' => '1234567890']);
        config(['shop.messaging.whatsapp.access_token' => 'test-access-token']);
        config(['shop.messaging.whatsapp.template_name' => null]);

        $channel = new MetaWhatsAppChannel(app(MessageChannel::class));
        $this->app->instance(MessageChannel::class, $channel);

        return $channel;
    }

    public function test_whatsapp_send_normalizes_local_number_and_posts_to_meta_api(): void
    {
        [$user, $team] = $this->makeShopUser();
        $this->bindMetaChannel();
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test123']]], 200),
        ]);

        $customer = Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'WhatsApp Tester', 'phone' => '08061559532',
            'whatsapp_opt_in' => true,
        ]);
        // Stored E.164 on save.
        $this->assertSame('+2348061559532', $customer->fresh()->phone);

        $log = app(MessageService::class)->send($team->id, $customer, 'whatsapp', 'receipt', ['invoice' => 'INV-1'], 'Your receipt INV-1 is ready.');

        $this->assertSame('sent', $log->status);
        $this->assertSame('wamid.test123', $log->provider_id);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'graph.facebook.com/v22.0/1234567890/messages')
                && $request->data()['to'] === '2348061559532'
                && $request->data()['type'] === 'text'
                && $request->hasHeader('Authorization', 'Bearer test-access-token');
        });
    }

    public function test_missing_credentials_fail_cleanly_with_clear_error(): void
    {
        [$user, $team] = $this->makeShopUser();
        config(['shop.messaging.whatsapp.phone_number_id' => null]);
        config(['shop.messaging.whatsapp.access_token' => null]);
        $this->app->instance(MessageChannel::class, new MetaWhatsAppChannel);

        $customer = Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'No Creds', 'phone' => '08061559532',
            'whatsapp_opt_in' => true,
        ]);

        $log = app(MessageService::class)->send($team->id, $customer, 'whatsapp', 'receipt', [], 'Hello');

        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('WHATSAPP_PHONE_NUMBER_ID', (string) $log->error);
    }

    public function test_template_mode_when_configured(): void
    {
        $this->bindMetaChannel();
        config(['shop.messaging.whatsapp.template_name' => 'receipt_ready']);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.tpl1']]], 200),
        ]);

        $result = app(MessageChannel::class)->send('whatsapp', '08061559532', 'Your receipt is ready');

        $this->assertNull($result['error']);
        Http::assertSent(fn ($request) => $request->data()['type'] === 'template'
            && $request->data()['template']['name'] === 'receipt_ready');
    }
}
