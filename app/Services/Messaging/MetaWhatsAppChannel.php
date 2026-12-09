<?php

namespace App\Services\Messaging;

use App\Support\Phone;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Cloud API (Meta) sender.
 *
 * Requires WHATSAPP_PHONE_NUMBER_ID + WHATSAPP_ACCESS_TOKEN (see
 * config/shop.php). Business-initiated messages outside the 24h customer
 * service window must use an approved template: set WHATSAPP_TEMPLATE_NAME
 * and the body is sent as the template's first {{1}} parameter.
 * Non-WhatsApp channels delegate to the fallback (log) channel.
 */
class MetaWhatsAppChannel implements MessageChannel
{
    public function __construct(private ?MessageChannel $fallback = null)
    {
        $this->fallback ??= new LogMessageChannel;
    }

    public function send(string $channel, string $to, string $body): array
    {
        if ($channel !== 'whatsapp') {
            return $this->fallback->send($channel, $to, $body);
        }

        $phoneNumberId = config('shop.messaging.whatsapp.phone_number_id');
        $accessToken = config('shop.messaging.whatsapp.access_token');
        if (! $phoneNumberId || ! $accessToken) {
            return [
                'provider_id' => null,
                'error' => 'WhatsApp is not configured: set WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_ACCESS_TOKEN in .env.',
            ];
        }

        $digits = Phone::digits($to, (string) config('shop.messaging.default_country_code', '234'));
        if ($digits === null) {
            return ['provider_id' => null, 'error' => "Invalid phone number: {$to}"];
        }

        $templateName = config('shop.messaging.whatsapp.template_name');
        $payload = $templateName
            ? [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $digits,
                'type' => 'template',
                'template' => [
                    'name' => $templateName,
                    'language' => ['code' => config('shop.messaging.whatsapp.template_language', 'en')],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => [['type' => 'text', 'text' => $body]],
                    ]],
                ],
            ]
            : [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $digits,
                'type' => 'text',
                'text' => ['body' => $body, 'preview_url' => false],
            ];

        $version = config('shop.messaging.whatsapp.api_version', 'v22.0');

        try {
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", $payload);
        } catch (\Throwable $e) {
            return ['provider_id' => null, 'error' => 'WhatsApp API request failed: '.$e->getMessage()];
        }

        if ($response->successful()) {
            return [
                'provider_id' => $response->json('messages.0.id'),
                'error' => null,
            ];
        }

        return [
            'provider_id' => null,
            'error' => 'WhatsApp API '.$response->status().': '.$response->json('error.message', $response->body()),
        ];
    }
}
