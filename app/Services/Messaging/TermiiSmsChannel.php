<?php

namespace App\Services\Messaging;

use App\Support\Phone;
use Illuminate\Support\Facades\Http;

/**
 * Termii SMS sender (https://api.ng.termii.com/api/sms/send).
 *
 * Requires TERMII_API_KEY (and optionally TERMII_SENDER_ID / TERMII_CHANNEL
 * via config/shop.php). Non-SMS channels delegate to the fallback (log)
 * channel. The API key is only ever read from config/env, never logged.
 */
class TermiiSmsChannel implements MessageChannel
{
    public function __construct(private ?MessageChannel $fallback = null)
    {
        $this->fallback ??= new LogMessageChannel;
    }

    public function send(string $channel, string $to, string $body): array
    {
        if ($channel !== 'sms') {
            return $this->fallback->send($channel, $to, $body);
        }

        $apiKey = config('shop.messaging.termii.api_key');
        if (! $apiKey) {
            return [
                'provider_id' => null,
                'error' => 'Termii is not configured: set TERMII_API_KEY in .env.',
            ];
        }

        $digits = Phone::digits($to, (string) config('shop.messaging.default_country_code', '234'));
        if ($digits === null) {
            return ['provider_id' => null, 'error' => "Invalid phone number: {$to}"];
        }

        try {
            $response = Http::timeout(20)
                ->post('https://api.ng.termii.com/api/sms/send', [
                    'api_key' => $apiKey,
                    'to' => $digits,
                    'from' => config('shop.messaging.termii.sender_id', 'AldidsBuy'),
                    'sms' => $body,
                    'type' => 'plain',
                    'channel' => config('shop.messaging.termii.channel', 'generic'),
                ]);
        } catch (\Throwable $e) {
            return ['provider_id' => null, 'error' => 'Termii request failed: '.$e->getMessage()];
        }

        if ($response->successful()) {
            return [
                'provider_id' => $response->json('message_id'),
                'error' => null,
            ];
        }

        return [
            'provider_id' => null,
            'error' => 'Termii API '.$response->status().': '.$response->json('message', $response->body()),
        ];
    }
}
