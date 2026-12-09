<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 8.1 Supplier payables
        Schema::create('supplier_bills', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('bill_no');
            $t->bigInteger('total')->default(0);
            $t->bigInteger('paid_amount')->default(0);
            $t->bigInteger('due_amount')->default(0);
            $t->date('due_date')->nullable();
            $t->string('status', 16)->default('unpaid'); // unpaid|partial|paid|overdue
            $t->string('currency', 3)->default('NGN');
            $t->bigInteger('exchange_rate_micro')->nullable();
            $t->bigInteger('base_total')->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'bill_no']);
        });

        Schema::create('supplier_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $t->bigInteger('amount')->default(0); // positive = paid to supplier, negative = advance reversal/credit note handling uses bills
            $t->string('method', 16)->default('cash');
            $t->string('reference')->nullable();
            $t->string('currency', 3)->default('NGN');
            $t->bigInteger('exchange_rate_micro')->nullable();
            $t->bigInteger('base_amount')->nullable();
            $t->timestamp('paid_at');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $t->bigInteger('amount')->default(0);
            $t->timestamps();
        });

        Schema::create('supplier_returns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $t->bigInteger('total')->default(0); // credit note value
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Phase 8.2 Messaging
        Schema::create('notification_templates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('channel', 16); // sms|whatsapp
            $t->string('event', 32); // receipt|top_up|repayment|debt_reminder
            $t->text('body');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['shop_id', 'channel', 'event']);
        });

        Schema::create('message_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('channel', 16);
            $t->string('to');
            $t->text('body');
            $t->string('status', 16)->default('queued'); // queued|sent|failed|skipped
            $t->string('provider_id')->nullable();
            $t->string('error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index(['shop_id', 'customer_id']);
        });

        // Phase 8.4 Multi-currency
        Schema::create('currencies', function (Blueprint $t) {
            $t->id();
            $t->string('code', 3)->unique();
            $t->string('name');
            $t->string('symbol', 8);
            $t->unsignedTinyInteger('decimals')->default(2);
            $t->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('from_currency', 3);
            $t->string('to_currency', 3);
            $t->bigInteger('rate_micro'); // rate * 1_000_000, integer math only
            $t->date('effective_date');
            $t->string('source')->default('manual'); // manual|api
            $t->timestamps();
            $t->index(['shop_id', 'from_currency', 'to_currency', 'effective_date'], 'exchange_rates_lookup_idx');
        });
    }

    public function down(): void
    {
        foreach (['exchange_rates', 'currencies', 'message_logs', 'notification_templates', 'supplier_returns', 'supplier_payment_allocations', 'supplier_payments', 'supplier_bills'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
