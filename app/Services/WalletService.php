<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Audit;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function walletFor(int $shopId, Customer|int $customer, bool $create = true): ?Wallet
    {
        $customerId = $customer instanceof Customer ? $customer->id : $customer;
        $wallet = Wallet::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('customer_id', $customerId)->first();
        if (! $wallet && $create) {
            $wallet = Wallet::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId, 'customer_id' => $customerId, 'balance' => 0,
            ]);
        }

        return $wallet;
    }

    /**
     * Apply a signed amount (+ credit to customer balance, - debit).
     * Enforces credit limit: balance may not fall below -credit_limit
     * unless $allowBeyondLimit (manager override) is true.
     */
    public function apply(
        int $shopId,
        Customer|Wallet|int $walletOrCustomer,
        int $signedAmount,
        string $type,
        ?string $method = null,
        ?Model $reference = null,
        ?User $user = null,
        ?string $note = null,
        bool $allowBeyondLimit = false,
    ): WalletTransaction {
        return DB::transaction(function () use ($shopId, $walletOrCustomer, $signedAmount, $type, $method, $reference, $user, $note, $allowBeyondLimit) {
            $wallet = $walletOrCustomer instanceof Wallet
                ? Wallet::withoutGlobalScope('shop')->whereKey($walletOrCustomer->id)->lockForUpdate()->first()
                : $this->walletFor($shopId, $walletOrCustomer instanceof Customer ? $walletOrCustomer : $walletOrCustomer);
            if ($wallet) {
                $wallet = Wallet::withoutGlobalScope('shop')->whereKey($wallet->id)->lockForUpdate()->first();
            }
            $customer = Customer::withoutGlobalScope('shop')->withTrashed()->findOrFail($wallet->customer_id);

            $balanceAfter = (int) $wallet->balance + $signedAmount;
            if (! $allowBeyondLimit && $balanceAfter < -(int) $customer->credit_limit) {
                throw new DomainException("Credit limit exceeded for {$customer->name}: limit {$customer->credit_limit}, attempted balance {$balanceAfter}.");
            }

            $wallet->forceFill(['balance' => $balanceAfter])->save();

            $tx = WalletTransaction::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId,
                'wallet_id' => $wallet->id,
                'type' => $type,
                'amount' => $signedAmount,
                'balance_after' => $balanceAfter,
                'method' => $method,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => $user?->id,
                'note' => $note,
            ]);

            Audit::log("wallet.{$type}", $tx, $user, Team::find($shopId), [
                'customer_id' => $customer->id, 'amount' => $signedAmount, 'balance_after' => $balanceAfter, 'note' => $note,
            ]);

            return $tx;
        });
    }

    public function topUp(int $shopId, Customer|Wallet|int $c, int $amount, ?string $method = 'cash', ?Model $ref = null, ?User $user = null, ?string $note = null): WalletTransaction
    {
        $this->assertPositive($amount);

        return $this->apply($shopId, $c, $amount, 'top_up', $method, $ref, $user, $note);
    }

    public function debitForSale(int $shopId, Customer|Wallet|int $c, int $amount, string $type = 'sale_payment', ?Model $ref = null, ?User $user = null, ?string $note = null, bool $allowBeyondLimit = false): WalletTransaction
    {
        $this->assertPositive($amount);

        return $this->apply($shopId, $c, -$amount, $type, null, $ref, $user, $note, $allowBeyondLimit);
    }

    public function repay(int $shopId, Customer|Wallet|int $c, int $amount, ?string $method = 'cash', ?Model $ref = null, ?User $user = null, ?string $note = null): WalletTransaction
    {
        $this->assertPositive($amount);

        return $this->apply($shopId, $c, $amount, 'repayment', $method, $ref, $user, $note);
    }

    public function refund(int $shopId, Customer|Wallet|int $c, int $amount, ?Model $ref = null, ?User $user = null, ?string $note = null): WalletTransaction
    {
        $this->assertPositive($amount);

        return $this->apply($shopId, $c, $amount, 'refund', null, $ref, $user, $note);
    }

    /** Reverse a transaction by appending an offsetting `reversal` row. Original row untouched. */
    public function reverse(WalletTransaction $tx, ?User $user = null, ?string $note = null): WalletTransaction
    {
        return $this->apply(
            $tx->shop_id, $tx->wallet, -(int) $tx->amount, 'reversal', $tx->method, $tx, $user, $note ?? "Reversal of #{$tx->id}",
            allowBeyondLimit: true,
        );
    }

    /** @return array<int,array<string,mixed>> rows where wallet balance != ledger sum */
    public function verifyLedger(int $shopId): array
    {
        $problems = [];
        foreach (Wallet::withoutGlobalScope('shop')->where('shop_id', $shopId)->get() as $wallet) {
            $sum = (int) WalletTransaction::withoutGlobalScope('shop')->where('wallet_id', $wallet->id)->sum('amount');
            if ($sum !== (int) $wallet->balance) {
                $problems[] = ['wallet_id' => $wallet->id, 'customer_id' => $wallet->customer_id, 'balance' => (int) $wallet->balance, 'ledger_sum' => $sum];
            }
        }

        return $problems;
    }

    private function assertPositive(int $amount): void
    {
        if ($amount <= 0) {
            throw new DomainException('Amount must be positive.');
        }
    }
}
