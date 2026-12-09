<?php

namespace Tests\Feature;

use App\Enums\ShopRole;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\User;
use App\Services\DebtAgingService;
use App\Services\WalletService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer($team, int $creditLimit = 1000_00): Customer
    {
        return Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'Wallet Owner', 'phone' => '+2348022222222',
            'credit_limit' => $creditLimit,
        ]);
    }

    public function test_top_up_repay_and_balance_after_sequence(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);
        $wallets = app(WalletService::class);

        $wallets->topUp($team->id, $customer, 500_00, 'cash', null, $user);
        $wallets->debitForSale($team->id, $customer, 200_00, 'sale_payment', null, $user);
        $wallets->repay($team->id, $customer, 50_00, 'transfer', null, $user);

        $wallet = $wallets->walletFor($team->id, $customer, false);
        $this->assertSame(350_00, (int) $wallet->balance);
        $balances = $wallet->walletTransactions()->withoutGlobalScope('shop')->orderBy('id')->pluck('balance_after')->map(fn ($v) => (int) $v)->all();
        $this->assertSame([500_00, 300_00, 350_00], $balances);
        $this->assertSame([], $wallets->verifyLedger($team->id));
    }

    public function test_credit_limit_is_enforced_and_override_bypasses_it(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team, 100_00);
        $wallets = app(WalletService::class);

        $wallets->debitForSale($team->id, $customer, 100_00, 'credit_sale', null, $user);
        try {
            $wallets->debitForSale($team->id, $customer, 1, 'credit_sale', null, $user);
            $this->fail('Expected credit limit breach.');
        } catch (DomainException) {
            $this->assertSame(-100_00, (int) $wallets->walletFor($team->id, $customer, false)->balance);
        }

        $wallets->debitForSale($team->id, $customer, 50_00, 'credit_sale', null, $user, null, allowBeyondLimit: true);
        $this->assertSame(-150_00, (int) $wallets->walletFor($team->id, $customer, false)->balance);
    }

    public function test_reversal_appends_offsetting_entry_without_editing_original(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);
        $wallets = app(WalletService::class);

        $topup = $wallets->topUp($team->id, $customer, 300_00, 'cash', null, $user);
        $wallets->debitForSale($team->id, $customer, 120_00, 'sale_payment', null, $user);
        $reversal = $wallets->reverse($topup, $user);

        $this->assertSame(-300_00, (int) $reversal->amount);
        $this->assertSame('reversal', $reversal->type);
        $this->assertSame(300_00, (int) $topup->fresh()->amount); // untouched
        $this->assertSame(-120_00, (int) $wallets->walletFor($team->id, $customer, false)->balance);
        $this->assertSame([], $wallets->verifyLedger($team->id));
    }

    public function test_wallet_adjustment_http_is_manager_only_and_requires_reason(): void
    {
        [$owner, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);

        $cashier = User::factory()->create();
        Membership::create(['team_id' => $team->id, 'user_id' => $cashier->id, 'role' => ShopRole::Cashier->value]);
        $cashier->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($cashier)->post("/customers/{$customer->id}/wallet/adjust", [
            'amount' => 100, 'note' => 'trying',
        ])->assertForbidden();

        $this->actingAs($owner)->post("/customers/{$customer->id}/wallet/adjust", [
            'amount' => 100,
        ])->assertSessionHasErrors('note');

        $this->actingAs($owner)->post("/customers/{$customer->id}/wallet/adjust", [
            'amount' => 250_00, 'note' => 'Goodwill correction',
        ])->assertRedirect();
        $this->assertSame(250_00, (int) app(WalletService::class)->walletFor($team->id, $customer, false)->balance);
    }

    public function test_aging_allocates_repayments_fifo_oldest_first(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team, 1_000_000_00);
        $wallets = app(WalletService::class);

        $old = $wallets->debitForSale($team->id, $customer, 1000_00, 'credit_sale', null, $user);
        $old->forceFill(['created_at' => now()->subDays(45)])->save();
        $wallets->debitForSale($team->id, $customer, 500_00, 'credit_sale', null, $user);
        $wallets->repay($team->id, $customer, 1200_00, 'cash', null, $user);

        $buckets = app(DebtAgingService::class)->bucketsForWallet($wallets->walletFor($team->id, $customer, false));
        $this->assertSame(0, $buckets['31-60']); // oldest (45d) fully repaid first
        $this->assertSame(300_00, $buckets['0-30']);
        $this->assertSame(300_00, $buckets['_total']);
    }

    public function test_topup_and_repay_over_http(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);

        $this->actingAs($user)->post("/customers/{$customer->id}/wallet/top-up", [
            'amount' => 400_00, 'method' => 'cash',
        ])->assertRedirect();

        $this->actingAs($user)->post("/customers/{$customer->id}/wallet/repay", [
            'amount' => 100_00, 'method' => 'transfer',
        ])->assertRedirect();

        $this->assertSame(500_00, (int) app(WalletService::class)->walletFor($team->id, $customer, false)->balance);
    }
}
