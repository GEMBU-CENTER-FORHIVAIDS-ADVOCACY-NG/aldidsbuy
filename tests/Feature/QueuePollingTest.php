<?php

namespace Tests\Feature;

use App\Enums\ShopRole;
use App\Jobs\ImportProducts;
use App\Jobs\SendCustomerMessage;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Sale;
use App\Models\Wallet;
use App\Services\MessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueuePollingTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer($team, array $overrides = []): Customer
    {
        return Customer::withoutGlobalScope('shop')->create(array_merge([
            'shop_id' => $team->id,
            'name' => 'Poll Tester',
            'phone' => '08061559532',
            'whatsapp_opt_in' => true,
            'sms_opt_in' => true,
            'credit_limit' => 1000_00,
        ], $overrides));
    }

    /** Run the captured queued job the way a worker would. */
    private function runPushedMessageJob(): void
    {
        $captured = null;
        Queue::assertPushed(SendCustomerMessage::class, function ($job) use (&$captured) {
            $captured = $job;

            return true;
        });
        $this->assertNotNull($captured, 'Expected a SendCustomerMessage job to be pushed.');
        $captured->handle(app(MessageService::class));
    }

    public function test_checkout_receipt_is_queued_with_pollable_log_then_sent_in_place(): void
    {
        Queue::fake();
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);
        $product = $this->makeProduct($team, [], 5);

        $response = $this->actingAs($user)->post('/pos/sales', [
            'customer_id' => $customer->id,
            'send_receipt' => true,
            'receipt_channel' => 'whatsapp',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150_00]],
            'idempotency_key' => 'poll-receipt-1',
        ])->assertRedirect();

        $sale = Sale::query()->firstOrFail();
        $response->assertSessionHas('receipt_log_id');
        $logId = session('receipt_log_id');
        $this->assertNotNull($logId);
        $log = MessageLog::withoutGlobalScope('shop')->findOrFail($logId);
        $this->assertSame('queued', $log->status);
        $this->assertSame(Sale::class, $log->reference_type);
        $this->assertSame($sale->id, (int) $log->reference_id);
        Queue::assertPushed(SendCustomerMessage::class, fn ($job) => $job->messageLogId === (int) $log->id);

        $this->actingAs($user)->getJson("/sales/{$sale->id}/receipt-status?log_id={$log->id}")
            ->assertOk()->assertJsonPath('status', 'queued')
            ->assertJsonPath('receipt_log.id', $log->id);

        $this->runPushedMessageJob();

        $this->actingAs($user)->getJson("/sales/{$sale->id}/receipt-status?log_id={$log->id}")
            ->assertOk()->assertJsonPath('status', 'sent')
            ->assertJsonPath('receipt_log.attempts', 1);
        // Same row updated in place — polling never depended on a second log.
        $this->assertSame(1, MessageLog::withoutGlobalScope('shop')->where('reference_type', Sale::class)->where('reference_id', $sale->id)->count());
    }

    public function test_manual_receipt_send_is_queued_not_synchronous(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);
        $product = $this->makeProduct($team, [], 5);
        $this->actingAs($user)->post('/pos/sales', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150_00]],
            'idempotency_key' => 'poll-receipt-2',
        ])->assertRedirect();
        $sale = Sale::query()->firstOrFail();

        Queue::fake();
        $response = $this->actingAs($user)->post("/sales/{$sale->id}/send-receipt", ['channel' => 'sms'])
            ->assertRedirect();
        $log = MessageLog::withoutGlobalScope('shop')->findOrFail(session('receipt_log_id'));
        $this->assertSame('queued', $log->status);
        $this->assertSame('sms', $log->channel);
        $response->assertSessionHas('success', 'Receipt queued — sending in the background.');
    }

    public function test_wallet_topup_confirmation_is_pollable_by_customer(): void
    {
        Queue::fake();
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);

        $this->actingAs($user)->post("/customers/{$customer->id}/wallet/top-up", [
            'amount' => 50_00, 'method' => 'cash',
        ])->assertRedirect()->assertSessionHas('message_log_id');

        $log = MessageLog::withoutGlobalScope('shop')->findOrFail(session('message_log_id'));
        $this->assertSame('queued', $log->status);
        $this->assertSame('whatsapp', $log->channel);

        $this->actingAs($user)->getJson("/customers/{$customer->id}/message-status?log_id={$log->id}")
            ->assertOk()->assertJsonPath('status', 'queued');

        $this->runPushedMessageJob();

        $this->actingAs($user)->getJson("/customers/{$customer->id}/message-status?log_id={$log->id}")
            ->assertOk()->assertJsonPath('status', 'sent');
    }

    public function test_bulk_debt_reminders_are_pollable_per_customer(): void
    {
        Queue::fake();
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team, ['phone' => '08060000001']);
        Wallet::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'customer_id' => $customer->id, 'balance' => -75_00,
        ]);

        $this->actingAs($user)->post('/customers/reminders', [
            'customer_ids' => [$customer->id], 'channel' => 'sms',
        ])->assertRedirect()->assertSessionHas('message_log_ids');

        $log = MessageLog::withoutGlobalScope('shop')->where('customer_id', $customer->id)->latest()->firstOrFail();
        $this->assertSame('queued', $log->status);
        $this->assertSame(Customer::class, $log->reference_type);

        $this->actingAs($user)->getJson("/customers/reminders/status?ids={$customer->id}")
            ->assertOk()->assertJsonPath("reminders.{$customer->id}.status", 'queued');

        $this->runPushedMessageJob();

        $this->actingAs($user)->getJson("/customers/reminders/status?ids={$customer->id}")
            ->assertOk()->assertJsonPath("reminders.{$customer->id}.status", 'sent');
    }

    public function test_import_status_polls_queued_processing_then_done(): void
    {
        Queue::fake();
        Storage::fake('local');
        [$user, $team] = $this->makeShopUser();
        $csv = "name,sku,cost_price,selling_price\nPolled Widget,POLL-1,100.00,150.00\n";

        $this->actingAs($user)->post('/products/import', [
            'file' => UploadedFile::fake()->createWithContent('products.csv', $csv),
        ])->assertRedirect('/products/import')->assertSessionHas('import_queued', true);

        $queued = $this->actingAs($user)->getJson('/products/import/status')
            ->assertOk()->assertJsonPath('status', 'queued')->json('report');
        $this->assertNotEmpty($queued['token']);

        $captured = null;
        Queue::assertPushed(ImportProducts::class, function ($job) use (&$captured) {
            $captured = $job;

            return true;
        });
        $captured->handle();

        $done = $this->actingAs($user)->getJson('/products/import/status')
            ->assertOk()->assertJsonPath('status', 'done')->json('report');
        $this->assertSame(1, $done['imported']);
        $this->assertSame(1, $done['processed']);
        $this->assertSame($queued['token'], $done['token']);
    }

    public function test_queue_monitor_lists_jobs_and_forgets_failed_for_this_shop_only(): void
    {
        [$user, $team] = $this->makeShopUser();
        $uuid = (string) Str::uuid();
        $job = new SendCustomerMessage((int) $team->id, 1, 'sms', 'receipt');
        $payload = json_encode([
            'uuid' => (string) Str::uuid(),
            'displayName' => SendCustomerMessage::class,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => null,
            'data' => ['commandName' => SendCustomerMessage::class, 'command' => serialize($job)],
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default',
            'payload' => $payload, 'exception' => "RuntimeException: boom\n#0 ...", 'failed_at' => now(),
        ]);

        $this->actingAs($user)->get('/queues')->assertOk();
        $status = $this->actingAs($user)->getJson('/queues/status')->assertOk()->json();
        $this->assertGreaterThanOrEqual(1, $status['counts']['failed']);
        $failed = collect($status['failed_jobs'])->firstWhere('uuid', $uuid);
        $this->assertNotNull($failed);
        $this->assertSame('SendCustomerMessage', $failed['type']);
        $this->assertStringContainsString('boom', $failed['exception']);
        $this->assertSame((int) $team->id, $failed['shop_id']);

        $this->actingAs($user)->deleteJson("/queues/failed/{$uuid}")
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(0, DB::table('failed_jobs')->where('uuid', $uuid)->count());
    }

    public function test_queue_monitor_is_hidden_from_cashiers_and_other_shops(): void
    {
        [$owner, $team] = $this->makeShopUser();
        $otherUuid = (string) Str::uuid();
        $otherJob = new SendCustomerMessage((int) $team->id + 999, 1, 'sms', 'receipt');
        DB::table('failed_jobs')->insert([
            'uuid' => $otherUuid, 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode([
                'displayName' => SendCustomerMessage::class,
                'data' => ['commandName' => SendCustomerMessage::class, 'command' => serialize($otherJob)],
            ]),
            'exception' => 'RuntimeException: other shop', 'failed_at' => now(),
        ]);

        $this->actingAs($owner)->getJson('/queues/status')->assertOk()
            ->assertJsonMissing(['uuid' => $otherUuid]);
        $this->actingAs($owner)->deleteJson("/queues/failed/{$otherUuid}")->assertNotFound();
        $this->assertSame(1, DB::table('failed_jobs')->where('uuid', $otherUuid)->count());

        [$cashier] = $this->makeShopUser(ShopRole::Cashier);
        $this->actingAs($cashier)->getJson('/queues/status')->assertForbidden();
    }
}
