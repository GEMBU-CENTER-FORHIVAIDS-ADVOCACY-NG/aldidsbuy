<?php

namespace App\Console\Commands;

use App\Models\Wallet;
use App\Services\MessageService;
use Illuminate\Console\Command;

class RemindDebtors extends Command
{
    protected $signature = 'shop:remind-debtors {--channel=sms : sms|whatsapp} {--min-days=0 : Only remind debts at least N days old}';

    protected $description = 'Send debt reminders to customers with a negative wallet balance (Phase 8.2).';

    public function handle(MessageService $messages): int
    {
        $queued = 0;
        $wallets = Wallet::withoutGlobalScope('shop')->where('balance', '<', 0)->with('customer')->get();
        foreach ($wallets as $wallet) {
            if (! $wallet->customer) {
                continue;
            }
            $messages->queueDebtReminder($wallet->customer, $this->option('channel'));
            $queued++;
        }
        $this->info("Debt reminders queued: {$queued}.");

        return self::SUCCESS;
    }
}
