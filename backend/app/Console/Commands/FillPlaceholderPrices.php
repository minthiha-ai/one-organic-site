<?php

namespace App\Console\Commands;

use App\Services\PlaceholderPrices;
use Illuminate\Console\Command;
use RuntimeException;

class FillPlaceholderPrices extends Command
{
    protected $signature = 'markets:fill-placeholders';

    protected $description = 'Set placeholder Hong Kong prices from the Thai prices and PLACEHOLDER_THB_TO_HKD (safe to repeat).';

    public function handle(PlaceholderPrices $placeholders): int
    {
        if (blank(config('markets.placeholder_thb_to_hkd'))) {
            $this->error('PLACEHOLDER_THB_TO_HKD is not set. Add it to .env (then `php artisan optimize` if config is cached).');

            return self::FAILURE;
        }

        try {
            $count = $placeholders->fill();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Priced {$count} placeholder row(s).");

        return self::SUCCESS;
    }
}
