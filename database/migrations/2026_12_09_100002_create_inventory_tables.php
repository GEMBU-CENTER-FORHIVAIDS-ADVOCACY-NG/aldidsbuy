<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedInteger('payment_terms_days')->default(30);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['shop_id', 'name']);
            $t->index('shop_id');
        });

        Schema::create('stock_levels', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 3)->default(0);
            $t->bigInteger('avg_cost')->default(0); // minor units, weighted average
            $t->timestamps();
            $t->unique(['shop_id', 'product_id']);
        });

        Schema::create('batches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('batch_no')->nullable();
            $t->date('expiry_date')->nullable();
            $t->decimal('quantity', 14, 3)->default(0);
            $t->timestamps();
            $t->index(['shop_id', 'expiry_date']);
        });

        // Append-only ledger. Never update/delete rows here.
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('type', 32); // purchase|sale|sale_return|purchase_return|adjustment|transfer_in|transfer_out|opening|damage|expiry
            $t->decimal('quantity', 14, 3); // signed
            $t->bigInteger('unit_cost')->default(0);
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['shop_id', 'product_id']);
            $t->index(['shop_id', 'type']);
            $t->index(['reference_type', 'reference_id']);
        });

        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->string('po_number');
            $t->string('status', 16)->default('draft'); // draft|ordered|received|cancelled
            $t->date('ordered_at')->nullable();
            $t->date('expected_at')->nullable();
            $t->bigInteger('total')->default(0);
            $t->string('currency', 3)->default('NGN');
            $t->bigInteger('exchange_rate_micro')->nullable();
            $t->bigInteger('base_total')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['shop_id', 'po_number']);
        });

        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->decimal('quantity_received', 14, 3)->default(0);
            $t->bigInteger('unit_cost')->default(0);
            $t->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->string('status', 16)->default('received');
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('reason'); // damage|theft|count_correction|expiry|other
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 3); // signed delta
            $t->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id'); // source shop
            $t->unsignedBigInteger('destination_shop_id');
            $t->string('status', 16)->default('pending'); // pending|in_transit|received|cancelled
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('shop_id');
            $t->index('destination_shop_id');
        });

        Schema::create('stock_transfer_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->timestamps();
        });

        Schema::create('stock_takes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('status', 16)->default('open'); // open|review|approved
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_take_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('stock_take_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->decimal('system_quantity', 14, 3)->default(0);
            $t->decimal('counted_quantity', 14, 3)->nullable();
            $t->timestamps();
            $t->unique(['stock_take_id', 'product_id']);
        });
    }

    public function down(): void
    {
        foreach (['stock_take_items', 'stock_takes', 'stock_transfer_items', 'stock_transfers', 'stock_adjustment_items', 'stock_adjustments', 'goods_receipts', 'purchase_order_items', 'purchase_orders', 'stock_movements', 'batches', 'stock_levels', 'suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
