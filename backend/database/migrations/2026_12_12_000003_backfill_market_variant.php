<?php

use App\Services\PlaceholderPrices;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $thId = DB::table('markets')->where('code', 'th')->value('id');
        $hkId = DB::table('markets')->where('code', 'hk')->value('id');

        DB::transaction(function () use ($thId, $hkId) {
            foreach (DB::table('product_variants')->orderBy('id')->get() as $variant) {
                $this->insertMissing($thId, $variant->id, [
                    'price' => $variant->price,
                    'compare_at_price' => $variant->compare_at_price,
                    'wholesale_price' => $variant->wholesale_price,
                    'stock_quantity' => $variant->stock_quantity,
                    'is_available' => true,
                    'price_is_placeholder' => false,
                ]);

                $this->insertMissing($hkId, $variant->id, [
                    'stock_quantity' => 0,
                    'is_available' => false,
                    'price_is_placeholder' => true,
                ]);
            }

            // Does nothing without PLACEHOLDER_THB_TO_HKD; run
            // `php artisan markets:fill-placeholders` once it is set.
            app(PlaceholderPrices::class)->fill();
        });
    }

    public function down(): void
    {
        DB::table('market_variant')->delete();
    }

    private function insertMissing(int $marketId, int $variantId, array $values): void
    {
        $key = ['market_id' => $marketId, 'product_variant_id' => $variantId];

        if (! DB::table('market_variant')->where($key)->exists()) {
            DB::table('market_variant')->insert($key + $values + ['created_at' => now(), 'updated_at' => now()]);
        }
    }
};
