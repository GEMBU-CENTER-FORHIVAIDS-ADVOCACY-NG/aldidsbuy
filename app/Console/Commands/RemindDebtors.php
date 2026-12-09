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
        $sent = 0;
        $skipped = 0;
        $wallets = Wallet::withoutGlobalScope('shop')->where('balance', '<', 0)->with('customer')->get();
        foreach ($wallets as $wallet) {
            if (! $wallet->customer) {
                continue;
            }
            $log = $messages->sendDebtReminder($wallet->customer, $this->option('channel'));
            $log->status === 'sent' ? $sent++ : $skipped++;
        }
        $this->info("Debt reminders: {$sent} sent, {$skipped} skipped.");

        return self::SUCCESS;
    }
}
