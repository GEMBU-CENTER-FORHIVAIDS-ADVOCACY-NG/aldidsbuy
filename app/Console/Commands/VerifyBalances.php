<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\StockService;
use App\Services\WalletService;
use Illuminate\Console\Command;

class VerifyBalances extends Command
{
    protected $signature = 'shop:verify-balances {--shop= : Limit to one shop id}';

    protected $description = 'Verify wallet and stock ledger integrity for every shop (scheduled integrity check).';

    public function handle(WalletService $wallets, StockService $stock): int
    {
        $teams = Team::when($this->option('shop'), fn ($q) => $q->whereKey($this->option('shop')))->get();
        $failed = false;
        foreach ($teams as $team) {
            foreach ($wallets->verifyLedger($team->id) as $problem) {
                $this->error("[shop {$team->id}] wallet mismatch: ".json_encode($problem));
                $failed = true;
            }
            foreach ($stock->verifyLedger($team->id) as $problem) {
                $this->error("[shop {$team->id}] stock mismatch: ".json_encode($problem));
                $failed = true;
            }
            $this->info("[shop {$team->id}] {$team->name}: ledgers OK");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
