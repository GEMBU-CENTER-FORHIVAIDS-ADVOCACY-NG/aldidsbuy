<?php

namespace App\Console\Commands;

use App\Services\ProviderBalanceService;
use Illuminate\Console\Command;

class CheckProviderBalance extends Command
{
    protected $signature = 'shop:check-provider-balance';

    protected $description = 'Show the messaging provider balance (Termii) where the provider exposes one.';

    public function handle(ProviderBalanceService $balances): int
    {
        $provider = config('shop.messaging.provider');
        $balance = $balances->balance();

        if ($balance === null) {
            $this->warn("No balance available for provider [{$provider}] (not configured, or provider exposes no balance API).");

            return self::SUCCESS;
        }

        $this->info("Provider [{$provider}] balance: {$balance}");

        return self::SUCCESS;
    }
}
