<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('sku')->nullable()->unique();
            $table->string('code')->nullable();
            $table->bigInteger('price')->default(0);
            $table->string('currency', 3)->default('VES');
            $table->bigInteger('promotional_price')->nullable();
            $table->dateTime('promo_starts_at')->nullable();
            $table->dateTime('promo_ends_at')->nullable();
            $table->bigInteger('cost')->default(0);
            $table->bigInteger('average_cost')->default(0);
            $table->bigInteger('tax_rate')->default(1600);
            $table->string('inventory_type')->default('compound_product'); // raw_material, simple_product, compound_product
            $table->string('station')->default('kitchen'); // kitchen, bar
            $table->time('available_from')->nullable();
            $table->time('available_to')->nullable();
            $table->string('unit_of_measure')->nullable()->default('pza');
            $table->bigInteger('current_stock')->default(0);
            $table->bigInteger('minimum_stock')->default(0);
            $table->string('image_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('allow_notes')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
