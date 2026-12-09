<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\PayableService;
use Illuminate\Console\Command;

class RefreshOverdueBills extends Command
{
    protected $signature = 'shop:refresh-overdue-bills';

    protected $description = 'Mark supplier bills past their due date as overdue (Phase 8.1).';

    public function handle(PayableService $payables): int
    {
        $count = 0;
        foreach (Team::pluck('id') as $shopId) {
            $count += $payables->refreshOverdue($shopId);
        }
        $this->info("Marked {$count} bill(s) overdue.");

        return self::SUCCESS;
    }
}
