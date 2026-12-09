<?php

namespace App\Services;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Collection;

/**
 * FIFO aging of outstanding credit: credit_sale debits form a queue;
 * repayments/refunds/top-ups consume the oldest first. Whatever remains
 * is aged by its original credit-sale date.
 */
class DebtAgingService
{
    /**
     * @return Collection<int,array{amount:int, date:mixed}>
     */
    public function outstandingLots(Wallet $wallet): Collection
    {
        $queue = [];
        $txs = WalletTransaction::withoutGlobalScope('shop')
            ->where('wallet_id', $wallet->id)->orderBy('id')->get();
        foreach ($txs as $tx) {
            if ($tx->type === 'credit_sale') {
                $queue[] = ['amount' => (int) abs($tx->amount), 'date' => $tx->created_at];
            } elseif (in_array($tx->type, ['repayment', 'refund', 'top_up', 'reversal'], true) && (int) $tx->amount > 0) {
                $remainingCredit = (int) $tx->amount;
                while ($remainingCredit > 0 && ! empty($queue)) {
                    $lot = $queue[0];
                    $applied = min($remainingCredit, $lot['amount']);
                    $lot['amount'] -= $applied;
                    $remainingCredit -= $applied;
                    if ($lot['amount'] <= 0) {
                        array_shift($queue);
                    } else {
                        $queue[0] = $lot;
                    }
                }
            }
        }

        return collect($queue);
    }

    public function bucketsForWallet(Wallet $wallet): array
    {
        $buckets = ['0-30' => 0, '31-60' => 0, '61-90' => 0, '90+' => 0];
        foreach ($this->outstandingLots($wallet) as $lot) {
            $days = $lot['date'] ? (int) $lot['date']->diffInDays(now()) : 0;
            $key = $days <= 30 ? '0-30' : ($days <= 60 ? '31-60' : ($days <= 90 ? '61-90' : '90+'));
            $buckets[$key] += $lot['amount'];
        }
        $buckets['_total'] = array_sum($buckets);

        return $buckets;
    }
}
