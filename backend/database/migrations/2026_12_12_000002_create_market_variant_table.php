<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('market_variant')) {
            return;
        }

        Schema::create('market_variant', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            // Null price = not priced in this market yet, so not for sale there.
            $table->decimal('price', 10, 2)->nullable();
            $table->decimal('compare_at_price', 10, 2)->nullable();
            $table->decimal('wholesale_price', 10, 2)->nullable();
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->boolean('is_available')->default(false);
            $table->boolean('price_is_placeholder')->default(false);
            $table->timestamps();

            $table->unique(['market_id', 'product_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_variant');
    }
};
