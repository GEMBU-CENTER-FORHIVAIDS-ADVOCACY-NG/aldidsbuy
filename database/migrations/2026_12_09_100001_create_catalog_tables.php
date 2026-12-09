<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('name');
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'name']);
            $t->index(['shop_id', 'parent_id']);
        });

        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('name');
            $t->timestamps();
            $t->unique(['shop_id', 'name']);
        });

        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('name'); // piece, kg, litre, carton
            $t->string('symbol', 16)->nullable();
            $t->unsignedBigInteger('base_unit_id')->nullable(); // conversion target
            $t->unsignedInteger('conversion_factor')->default(1); // 1 unit = factor base units
            $t->timestamps();
            $t->unique(['shop_id', 'name']);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->string('name');
            $t->string('sku');
            $t->string('barcode')->nullable();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $t->bigInteger('cost_price')->default(0); // minor units
            $t->bigInteger('selling_price')->default(0); // minor units
            $t->unsignedInteger('tax_rate_bps')->default(750);
            $t->decimal('reorder_level', 12, 3)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('track_stock')->default(true);
            $t->string('image_path')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['shop_id', 'sku']);
            $t->unique(['shop_id', 'barcode']);
            $t->index(['shop_id', 'name']);
            $t->index(['shop_id', 'is_active']);
        });

        Schema::create('product_barcodes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('barcode');
            $t->timestamps();
            $t->unique(['shop_id', 'barcode']);
        });

        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('sku')->nullable();
            $t->bigInteger('selling_price')->default(0);
            $t->bigInteger('cost_price')->default(0);
            $t->timestamps();
            $t->index(['shop_id', 'product_id']);
        });

        Schema::create('price_tiers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id');
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('name'); // wholesale, retail
            $t->bigInteger('price')->default(0);
            $t->decimal('min_quantity', 12, 3)->default(1);
            $t->timestamps();
            $t->index(['shop_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tiers');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('units');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
