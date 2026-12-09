<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Team;
use App\Services\Messaging\MessageChannel;
use App\Support\Phone;
use Illuminate\Console\Command;

class TestWhatsAppMessage extends Command
{
    protected $signature = 'shop:test-whatsapp {phone : Phone number (local or E.164 format)} {--message= : Message body} {--customer= : Existing customer id to log against}';

    protected $description = 'Send a test WhatsApp message via the configured messaging provider and log it.';

    public function handle(MessageChannel $channel): int
    {
        $raw = $this->argument('phone');
        $to = Phone::normalize($raw, (string) config('shop.messaging.default_country_code', '234'));
        if ($to === null) {
            $this->error("Invalid phone number: {$raw}");

            return self::FAILURE;
        }

        $customer = $this->option('customer')
            ? Customer::withoutGlobalScope('shop')->find($this->option('customer'))
            : null;
        $shopId = $customer?->shop_id ?? Team::value('id');
        if ($shopId === null) {
            $this->error('No shop exists to log this test message against.');

            return self::FAILURE;
        }

        $body = $this->option('message')
            ?: 'Hello from AldidsBuy — this is a test WhatsApp message from your supermarket management system.';

        $this->info('Provider: '.config('shop.messaging.provider'));
        $this->info("Normalized {$raw} -> {$to}");

        $result = $channel->send('whatsapp', $to, $body);
        $status = $result['error'] ? 'failed' : 'sent';

        $log = MessageLog::withoutGlobalScope('shop')->create([
            'shop_id' => $shopId,
            'customer_id' => $customer?->id,
            'channel' => 'whatsapp',
            'to' => $to,
            'body' => $body,
            'status' => $status,
            'provider_id' => $result['provider_id'] ?? null,
            'error' => $result['error'],
            'sent_at' => $status === 'sent' ? now() : null,
        ]);

        if ($status === 'sent') {
            $this->info("Sent (message log #{$log->id}".($result['provider_id'] ? ", provider id {$result['provider_id']}" : '').').');
            if (config('shop.messaging.provider') === 'log') {
                $this->warn('Provider is "log" — the message was written to the application log only, not delivered. Set MESSAGE_PROVIDER=whatsapp with Meta credentials to deliver for real.');
            }

            return self::SUCCESS;
        }

        $this->error("Failed (message log #{$log->id}): {$result['error']}");

        return self::FAILURE;
    }
}
