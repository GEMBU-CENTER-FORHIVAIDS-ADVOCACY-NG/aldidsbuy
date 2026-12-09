<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\NotificationTemplate;
use App\Models\Sale;
use App\Models\Team;
use App\Services\Messaging\MessageChannel;
use App\Support\Money;
use App\Support\Phone;

class MessageService
{
    public function __construct(private MessageChannel $channel) {}

    public function render(string $template, array $vars): string
    {
        $body = $template;
        foreach ($vars as $key => $value) {
            $body = str_replace('{'.$key.'}', (string) $value, $body);
        }

        return $body;
    }

    public function templateBody(int $shopId, string $channel, string $event): ?string
    {
        return NotificationTemplate::withoutGlobalScope('shop')
            ->where('shop_id', $shopId)->where('channel', $channel)->where('event', $event)
            ->where('is_active', true)->first()?->body;
    }

    /** Send (or log a skip). Opt-out and the daily cap are always respected. Returns the log row. */
    public function send(int $shopId, Customer $customer, string $channel, string $event, array $vars = [], ?string $explicitBody = null): MessageLog
    {
        $shop = Team::find($shopId);
        $body = $explicitBody ?? $this->templateBody($shopId, $channel, $event) ?? '';
        $body = $this->render($body, $vars + [
            'customer' => $customer->name,
            'balance' => Money::format((int) ($customer->wallet?->balance ?? 0), $shop?->currency_symbol, $shop?->currency_decimals ?? 2),
            'shop' => $shop?->name ?? '',
        ]);
        $to = Phone::normalize(
            $customer->phone,
            (string) config('shop.messaging.default_country_code', '234'),
        ) ?? $customer->phone;

        $optedIn = $channel === 'whatsapp' ? $customer->whatsapp_opt_in : $customer->sms_opt_in;
        $dailyCap = (int) config('shop.messaging.daily_cap_per_customer', 5);
        $sentToday = MessageLog::withoutGlobalScope('shop')->where('shop_id', $shopId)
            ->where('customer_id', $customer->id)->where('channel', $channel)
            ->whereDate('created_at', today())->whereIn('status', ['sent', 'queued'])->count();

        if (! $this->phoneLooksValid($to)) {
            return $this->log($shopId, $customer, $channel, $to, $body, 'skipped', 'Invalid phone number');
        }
        if (! $optedIn) {
            return $this->log($shopId, $customer, $channel, $to, $body, 'skipped', 'Customer opted out');
        }
        if ($sentToday >= $dailyCap) {
            return $this->log($shopId, $customer, $channel, $to, $body, 'skipped', 'Daily cap reached');
        }

        $result = $this->channel->send($channel, $to, $body);
        $status = $result['error'] ? 'failed' : 'sent';

        return $this->log($shopId, $customer, $channel, $to, $body, $status, $result['error'], $result['provider_id'] ?? null);
    }

    public function sendReceipt(Sale $sale, string $channel = 'whatsapp'): ?MessageLog
    {
        if (! $sale->customer_id) {
            return null;
        }
        $customer = Customer::withoutGlobalScope('shop')->with('wallet')->find($sale->customer_id);
        if (! $customer) {
            return null;
        }

        return $this->send($sale->shop_id, $customer, $channel, 'receipt', [
            'invoice' => $sale->invoice_no ?? '',
            'amount' => Money::format((int) $sale->total),
            'balance' => Money::format((int) ($customer->wallet?->balance ?? 0)),
        ]);
    }

    public function sendDebtReminder(Customer $customer, string $channel = 'sms'): MessageLog
    {
        $customer->loadMissing('wallet');

        return $this->send($customer->shop_id, $customer, $channel, 'debt_reminder', [
            'balance' => Money::format(abs((int) ($customer->wallet?->balance ?? 0))),
        ]);
    }

    public function phoneLooksValid(?string $phone): bool
    {
        return Phone::normalize(
            $phone,
            (string) config('shop.messaging.default_country_code', '234'),
        ) !== null;
    }

    private function log(int $shopId, Customer $customer, string $channel, string $to, string $body, string $status, ?string $error = null, ?string $providerId = null): MessageLog
    {
        return MessageLog::withoutGlobalScope('shop')->create([
            'shop_id' => $shopId, 'customer_id' => $customer->id, 'channel' => $channel,
            'to' => $to, 'body' => $body, 'status' => $status, 'provider_id' => $providerId,
            'error' => $error, 'sent_at' => $status === 'sent' ? now() : null,
        ]);
    }
}
