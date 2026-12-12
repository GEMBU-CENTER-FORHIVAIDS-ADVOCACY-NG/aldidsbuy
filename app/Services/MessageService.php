<?php

namespace App\Services;

use App\Jobs\SendCustomerMessage;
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

    /**
     * Send (or log a skip). Opt-out and the daily cap are always respected.
     * When $existingLog is given (queued sends), that row is updated in
     * place from `queued` to its terminal status so the UI can poll it by id.
     */
    public function send(int $shopId, Customer $customer, string $channel, string $event, array $vars = [], ?string $explicitBody = null, ?MessageLog $existingLog = null, ?string $referenceType = null, ?int $referenceId = null): MessageLog
    {
        $body = $this->renderBody($shopId, $customer, $channel, $event, $vars, $explicitBody);
        $to = $this->normalizedTo($customer);
        $referenceType ??= $existingLog?->reference_type;
        $referenceId ??= $existingLog?->reference_id !== null ? (int) $existingLog->reference_id : null;

        $optedIn = $channel === 'whatsapp' ? $customer->whatsapp_opt_in : $customer->sms_opt_in;
        $dailyCap = (int) config('shop.messaging.daily_cap_per_customer', 5);
        $sentToday = MessageLog::withoutGlobalScope('shop')->where('shop_id', $shopId)
            ->where('customer_id', $customer->id)->where('channel', $channel)
            ->whereDate('created_at', today())->whereIn('status', ['sent', 'queued'])->count();

        if (! $this->phoneLooksValid($to)) {
            return $this->persist($existingLog, $shopId, $customer, $channel, $to, $body, 'skipped', 'Invalid phone number', null, $referenceType, $referenceId, (int) ($existingLog?->attempts ?? 0));
        }
        if (! $optedIn) {
            return $this->persist($existingLog, $shopId, $customer, $channel, $to, $body, 'skipped', 'Customer opted out', null, $referenceType, $referenceId, (int) ($existingLog?->attempts ?? 0));
        }
        // The queued row itself counts toward today's cap; don't double-count it.
        if ($existingLog && $existingLog->created_at?->isToday()) {
            $sentToday = max(0, $sentToday - 1);
        }
        if ($sentToday >= $dailyCap) {
            return $this->persist($existingLog, $shopId, $customer, $channel, $to, $body, 'skipped', 'Daily cap reached', null, $referenceType, $referenceId, (int) ($existingLog?->attempts ?? 0));
        }

        $result = $this->channel->send($channel, $to, $body);
        $status = $result['error'] ? 'failed' : 'sent';

        return $this->persist($existingLog, $shopId, $customer, $channel, $to, $body, $status, $result['error'], $result['provider_id'] ?? null, $referenceType, $referenceId, (int) ($existingLog?->attempts ?? 0) + 1);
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
        ], null, null, Sale::class, (int) $sale->id);
    }

    public function sendDebtReminder(Customer $customer, string $channel = 'sms', ?MessageLog $existingLog = null): MessageLog
    {
        $customer->loadMissing('wallet');

        return $this->send($customer->shop_id, $customer, $channel, 'debt_reminder', [
            'balance' => Money::format(abs((int) ($customer->wallet?->balance ?? 0))),
        ], null, $existingLog, Customer::class, (int) $customer->id);
    }

    /**
     * Queue a message for the worker instead of sending inline (checkout stays fast).
     * A `queued` message_logs row is created immediately and returned, so the
     * React UI can poll its status by id until the worker finishes it.
     */
    public function queueSend(int $shopId, Customer $customer, string $channel, string $event, array $vars = [], ?string $explicitBody = null, ?string $referenceType = null, ?int $referenceId = null): MessageLog
    {
        $log = $this->persist(null, $shopId, $customer, $channel, $this->normalizedTo($customer),
            $this->renderBody($shopId, $customer, $channel, $event, $vars, $explicitBody),
            'queued', null, null, $referenceType, $referenceId, 0);

        SendCustomerMessage::dispatch($shopId, $customer->id, $channel, $event, $vars, $explicitBody, (int) $log->id);

        return $log;
    }

    public function queueReceipt(Sale $sale, string $channel = 'whatsapp'): ?MessageLog
    {
        if (! $sale->customer_id) {
            return null;
        }
        $customer = Customer::withoutGlobalScope('shop')->with('wallet')->find($sale->customer_id);
        if (! $customer) {
            return null;
        }

        return $this->queueSend((int) $sale->shop_id, $customer, $channel, 'receipt', [
            'invoice' => $sale->invoice_no ?? '',
            'amount' => Money::format((int) $sale->total),
            'balance' => Money::format((int) ($customer->wallet?->balance ?? 0)),
        ], null, Sale::class, (int) $sale->id);
    }

    public function queueDebtReminder(Customer $customer, string $channel = 'sms'): MessageLog
    {
        $customer->loadMissing('wallet');

        return $this->queueSend((int) $customer->shop_id, $customer, $channel, 'debt_reminder', [
            'balance' => Money::format(abs((int) ($customer->wallet?->balance ?? 0))),
        ], null, Customer::class, (int) $customer->id);
    }

    /** Latest message log for a polymorphic reference (backs the React status polls). */
    public function latestForReference(int $shopId, string $referenceType, int $referenceId, ?string $channel = null): ?MessageLog
    {
        return MessageLog::withoutGlobalScope('shop')->where('shop_id', $shopId)
            ->where('reference_type', $referenceType)->where('reference_id', $referenceId)
            ->when($channel, fn ($q) => $q->where('channel', $channel))
            ->latest()->first();
    }

    public function phoneLooksValid(?string $phone): bool
    {
        return Phone::normalize(
            $phone,
            (string) config('shop.messaging.default_country_code', '234'),
        ) !== null;
    }

    private function renderBody(int $shopId, Customer $customer, string $channel, string $event, array $vars, ?string $explicitBody): string
    {
        $shop = Team::find($shopId);
        $body = $explicitBody ?? $this->templateBody($shopId, $channel, $event) ?? '';

        return $this->render($body, $vars + [
            'customer' => $customer->name,
            'balance' => Money::format((int) ($customer->wallet?->balance ?? 0), $shop?->currency_symbol, $shop?->currency_decimals ?? 2),
            'shop' => $shop?->name ?? '',
        ]);
    }

    private function normalizedTo(Customer $customer): string
    {
        return Phone::normalize(
            $customer->phone,
            (string) config('shop.messaging.default_country_code', '234'),
        ) ?? $customer->phone;
    }

    private function persist(?MessageLog $existing, int $shopId, Customer $customer, string $channel, string $to, string $body, string $status, ?string $error = null, ?string $providerId = null, ?string $referenceType = null, ?int $referenceId = null, int $attempts = 0): MessageLog
    {
        $attributes = [
            'shop_id' => $shopId, 'customer_id' => $customer->id, 'channel' => $channel,
            'to' => $to, 'body' => $body, 'status' => $status, 'provider_id' => $providerId,
            'error' => $error, 'sent_at' => $status === 'sent' ? now() : ($existing?->sent_at ?? null),
            'reference_type' => $referenceType, 'reference_id' => $referenceId, 'attempts' => $attempts,
        ];

        if ($existing) {
            $existing->forceFill($attributes)->save();

            return $existing;
        }

        return MessageLog::withoutGlobalScope('shop')->create($attributes);
    }
}
