<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('name')->default('Main');
            $t->timestamps();
            $t->unique(['shop_id', 'name']);
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $t->string('status', 16)->default('open'); // open|closed
            $t->bigInteger('opening_float')->default(0);
            $t->bigInteger('closing_counted')->nullable();
            $t->bigInteger('expected_cash')->nullable();
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['shop_id', 'status']);
        });

        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('invoice_no')->nullable(); // sequential per shop, assigned on completion
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $t->bigInteger('subtotal')->default(0);
            $t->bigInteger('discount')->default(0);
            $t->bigInteger('tax')->default(0);
            $t->bigInteger('total')->default(0);
            $t->bigInteger('paid_amount')->default(0);
            $t->bigInteger('due_amount')->default(0);
            $t->string('status', 16)->default('draft'); // draft|held|completed|void|refunded
            $t->string('idempotency_key', 64)->nullable();
            $t->string('currency', 3)->default('NGN');
            $t->bigInteger('exchange_rate_micro')->nullable();
            $t->bigInteger('base_total')->nullable();
            $t->timestamp('sold_at')->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'invoice_no']);
            $t->unique(['shop_id', 'idempotency_key']);
            $t->index(['shop_id', 'sold_at']);
            $t->index(['shop_id', 'status']);
        });

        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('product_name'); // snapshot
            $t->decimal('quantity', 14, 3);
            $t->bigInteger('unit_price')->default(0); // snapshot
            $t->bigInteger('cost_price')->default(0); // snapshot
            $t->bigInteger('discount')->default(0);
            $t->bigInteger('tax')->default(0);
            $t->bigInteger('line_total')->default(0);
            $t->timestamps();
            $t->index(['shop_id', 'sale_id']);
        });

        Schema::create('sale_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->string('method', 16); // cash|card|transfer|wallet|credit
            $t->bigInteger('amount')->default(0);
            $t->string('reference')->nullable();
            $t->string('currency', 3)->default('NGN');
            $t->bigInteger('exchange_rate_micro')->nullable();
            $t->bigInteger('base_amount')->nullable();
            $t->timestamps();
        });

        Schema::create('sale_returns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->string('reason')->nullable();
            $t->bigInteger('total')->default(0);
            $t->string('refund_method', 16)->default('wallet'); // wallet|cash
            $t->boolean('restock')->default(true);
            $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->bigInteger('amount')->default(0);
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('title');
            $t->bigInteger('amount')->default(0);
            $t->string('method', 16)->default('cash');
            $t->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->date('spent_on')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['expenses', 'sale_return_items', 'sale_returns', 'sale_payments', 'sale_items', 'sales', 'shifts', 'cash_registers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
