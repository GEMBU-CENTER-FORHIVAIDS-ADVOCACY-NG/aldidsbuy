<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id'); // customers are per-shop
            $t->string('name');
            $t->string('phone'); // E.164 when messaging enabled
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->bigInteger('credit_limit')->default(0); // minor units; wallet may go to -limit
            $t->unsignedInteger('credit_terms_days')->default(30);
            $t->boolean('whatsapp_opt_in')->default(false);
            $t->boolean('sms_opt_in')->default(false);
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['shop_id', 'phone']);
            $t->index('shop_id');
        });

        Schema::create('wallets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->bigInteger('balance')->default(0); // minor units; negative = owes, positive = prepaid
            $t->timestamps();
            $t->unique(['shop_id', 'customer_id']);
        });

        // Append-only.
        Schema::create('wallet_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $t->string('type', 24); // top_up|sale_payment|credit_sale|repayment|refund|adjustment|reversal
            $t->bigInteger('amount'); // signed: + credit to customer, - debit
            $t->bigInteger('balance_after');
            $t->string('method', 16)->nullable(); // cash|card|transfer|pos
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['shop_id', 'wallet_id']);
            $t->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('customers');
    }
};
