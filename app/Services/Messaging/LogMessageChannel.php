<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Default provider: logs the message and reports success. Swap the container
 * binding for MessageChannel with a Termii / Africa's Talking / Twilio /
 * WhatsApp Cloud API implementation to go live (Phase 8.2).
 */
class LogMessageChannel implements MessageChannel
{
    public function send(string $channel, string $to, string $body): array
    {
        Log::channel(config('shop.messaging.log_channel', 'stack'))->info("{$channel} message queued", [
            'to' => $to, 'body' => $body,
        ]);

        return ['provider_id' => (string) Str::uuid(), 'error' => null];
    }
}
