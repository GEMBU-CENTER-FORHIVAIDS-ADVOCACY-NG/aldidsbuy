<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\MessageLog;
use App\Services\MessageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendCustomerMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $vars
     */
    public function __construct(
        public int $shopId,
        public int $customerId,
        public string $channel,
        public string $event,
        public array $vars = [],
        public ?string $explicitBody = null,
        public ?int $messageLogId = null,
    ) {}

    public function handle(MessageService $messages): void
    {
        $log = $this->messageLogId
            ? MessageLog::withoutGlobalScope('shop')->where('shop_id', $this->shopId)->find($this->messageLogId)
            : null;

        $customer = Customer::withoutGlobalScope('shop')->withTrashed()->with('wallet')
            ->where('shop_id', $this->shopId)
            ->find($this->customerId);
        if (! $customer || $customer->trashed()) {
            // Terminate the poll: a queued row must never stay `queued` forever.
            $log?->forceFill([
                'status' => 'skipped',
                'error' => 'Customer unavailable.',
            ])->save();

            return;
        }

        if ($this->event === 'debt_reminder') {
            $messages->sendDebtReminder($customer, $this->channel, $log);

            return;
        }

        $messages->send($this->shopId, $customer, $this->channel, $this->event, $this->vars, $this->explicitBody, $log);
    }

    /** Mark the pollable log row failed so the UI stops waiting. */
    public function failed(Throwable $exception): void
    {
        if (! $this->messageLogId) {
            return;
        }

        $log = MessageLog::withoutGlobalScope('shop')->where('shop_id', $this->shopId)->find($this->messageLogId);
        $log?->forceFill([
            'status' => 'failed',
            'error' => str($exception->getMessage())->limit(500)->value(),
            'attempts' => (int) $log->attempts + 1,
        ])->save();
    }
}
