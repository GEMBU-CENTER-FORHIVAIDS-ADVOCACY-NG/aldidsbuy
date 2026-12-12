<?php

namespace App\Console\Commands;

use App\Models\MessageLog;
use App\Services\Messaging\MessageChannel;
use Illuminate\Console\Command;

class RetryFailedMessages extends Command
{
    protected $signature = 'shop:retry-failed-messages {--max-attempts=3}';

    protected $description = 'Retry failed message deliveries with exponential backoff (5m, 20m, 45m...).';

    public function handle(MessageChannel $channel): int
    {
        $maxAttempts = (int) $this->option('max-attempts');
        $retried = 0;
        $sent = 0;

        $logs = MessageLog::withoutGlobalScope('shop')
            ->where('status', 'failed')
            ->where('attempts', '<', $maxAttempts)
            ->whereNotNull('to')
            ->latest()
            ->get();

        foreach ($logs as $log) {
            // Backoff: attempts² × 5 minutes since the last attempt.
            $backoffMinutes = ((int) $log->attempts) ** 2 * 5;
            if ($log->updated_at && $log->updated_at->gt(now()->subMinutes($backoffMinutes))) {
                continue;
            }

            $result = $channel->send($log->channel, $log->to, $log->body);
            $retried++;
            $log->forceFill([
                'attempts' => (int) $log->attempts + 1,
                'status' => $result['error'] ? 'failed' : 'sent',
                'provider_id' => $result['provider_id'] ?? $log->provider_id,
                'error' => $result['error'],
                'sent_at' => $result['error'] ? $log->sent_at : now(),
            ])->save();

            if (! $result['error']) {
                $sent++;
            }
        }

        $this->info("Retried {$retried} failed message(s), {$sent} now sent.");

        return self::SUCCESS;
    }
}
