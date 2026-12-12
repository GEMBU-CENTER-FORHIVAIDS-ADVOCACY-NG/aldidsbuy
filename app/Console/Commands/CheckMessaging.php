<?php

namespace App\Console\Commands;

use App\Services\MessagingReadiness;
use Illuminate\Console\Command;

class CheckMessaging extends Command
{
    protected $signature = 'shop:check-messaging {--strict : Exit non-zero when the active provider is not fully configured}';

    protected $description = 'Show the SMS/WhatsApp go-live checklist (credentials, approvals, webhooks, queue).';

    public function handle(MessagingReadiness $readiness): int
    {
        $this->info('Messaging readiness (provider: '.config('shop.messaging.provider').')');

        $missingForActive = 0;
        foreach ($readiness->checks() as $check) {
            $marker = match ($check['status']) {
                'ok' => '✓',
                'missing' => '✗',
                'action' => '!',
                default => '·',
            };
            $line = "[{$marker}] {$check['label']} — {$check['detail']}";
            match ($check['status']) {
                'ok' => $this->info($line),
                'missing' => $this->warn($line),
                'action' => $this->warn($line),
                default => $this->line($line),
            };
            if ($check['status'] === 'missing') {
                $missingForActive++;
            }
        }

        $this->newLine();
        $this->info($readiness->ready()
            ? 'Active provider is configured. Manual approvals (Termii sender ID / Meta template) may still be pending — see items marked !.'
            : 'Active provider is NOT fully configured yet — see items marked ✗.');

        return $this->option('strict') && ! $readiness->ready() ? self::FAILURE : self::SUCCESS;
    }
}
