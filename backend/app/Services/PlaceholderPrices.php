<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Placeholder Hong Kong prices: the Thai price converted at the single rate in
 * PLACEHOLDER_THB_TO_HKD and rounded to whole HKD. Only rows still flagged
 * `price_is_placeholder` are touched, so a price entered in the admin is safe,
 * and running it again (for example with a new rate) is harmless.
 *
 * Plain query builder, because a migration calls it.
 */
class PlaceholderPrices
{
    /** @return int rows priced */
    public function fill(): int
    {
        $rate = config('markets.placeholder_thb_to_hkd');

        if ($rate === null || $rate === '') {
            return 0;
        }
        if (! is_numeric($rate) || (float) $rate <= 0) {
            throw new RuntimeException("PLACEHOLDER_THB_TO_HKD must be a positive number, got \"{$rate}\".");
        }
        $rate = (float) $rate;

        $thId = DB::table('markets')->where('code', 'th')->value('id');
        $rows = DB::table('market_variant as hk')
            ->join('markets', 'markets.id', '=', 'hk.market_id')
            ->join('market_variant as th', function ($join) use ($thId) {
                $join->on('th.product_variant_id', '=', 'hk.product_variant_id')->where('th.market_id', $thId);
            })
            ->where('markets.code', 'hk')
            ->where('hk.price_is_placeholder', true)
            ->whereNotNull('th.price')
            ->select('hk.id', 'hk.price as current', 'th.price', 'th.compare_at_price', 'th.wholesale_price')
            ->get();

        $convert = fn ($thb) => $thb === null ? null : round((float) $thb * $rate);

        foreach ($rows as $row) {
            $values = [
                'price' => $convert($row->price),
                'compare_at_price' => $convert($row->compare_at_price),
                'wholesale_price' => $convert($row->wholesale_price),
                'updated_at' => now(),
            ];
            // Listed the first time it gets a price; after that, availability
            // is the admin's choice.
            if ($row->current === null) {
                $values['is_available'] = true;
            }

            DB::table('market_variant')->where('id', $row->id)->update($values);
        }

        return $rows->count();
    }
}
