<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('currency_code', 3)->default('NGN');
            $table->string('currency_symbol', 8)->default('₦');
            $table->unsignedTinyInteger('currency_decimals')->default(2);
            $table->boolean('tax_inclusive')->default(true);
            $table->unsignedInteger('tax_rate_bps')->default(750); // 7.5% VAT
            $table->boolean('allow_negative_stock')->default(false);
            $table->string('receipt_header')->nullable();
            $table->string('receipt_footer')->nullable();
            $table->string('receipt_paper')->default('80mm');
            $table->json('enabled_payment_methods')->nullable();
            $table->unsignedBigInteger('invoice_counter')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('team_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32)->default('cashier'); // owner|manager|cashier|stock_keeper
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('team_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 32)->default('cashier');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['team_id', 'email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_team_id')->nullable()->after('email')
                ->constrained('teams')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('current_team_id'));
        Schema::dropIfExists('team_invitations');
        Schema::dropIfExists('team_user');
        Schema::dropIfExists('teams');
    }
};
