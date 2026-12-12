<?php

namespace Tests;

use App\Models\Market;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * A variant on sale in Thailand. Price and stock passed here go to its
     * `th` market row, which is where the application reads them.
     */
    protected function createVariant(array $attributes): ProductVariant
    {
        $market = array_intersect_key($attributes, array_flip(['price', 'compare_at_price', 'wholesale_price', 'stock_quantity']));
        $variant = ProductVariant::create(array_diff_key($attributes, $market));
        $variant->setMarket(Market::DEFAULT_CODE, $market + ['is_available' => true]);

        return $variant;
    }
}
