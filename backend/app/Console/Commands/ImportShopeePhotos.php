<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Downloads the Shopee listing photos named in database/data/shopee_catalog_*.json
 * into each product's / variant's `gallery` media collection, in Shopee's order.
 *
 *   php artisan shopee:import-photos             dry run: lists what would be downloaded, writes nothing
 *   php artisan shopee:import-photos --commit    downloads and attaches, then re-checks
 *
 * Rules (decided 26.11.19):
 *  - All photos of every "primary" listing, nothing hand-picked.
 *  - One listing for the whole product (oil, syrup) -> the photos go on the
 *    product, shared by every size. Several listings for one product (the four
 *    soaps) -> each listing's photos go on its own variant. Same placement rule
 *    as shopee:import uses for the Thai text.
 *  - Each attached photo remembers the Shopee URL it came from (custom property
 *    `source_url`), so running it again downloads only what is missing and never
 *    duplicates. Photos with no source_url (uploaded by hand in the admin) are
 *    never touched.
 *  - Only https://cf.shopee.co.th/file/... URLs are fetched, and only if they
 *    really are images.
 */
class ImportShopeePhotos extends Command
{
    private const ALLOWED_PREFIX = 'https://cf.shopee.co.th/file/';

    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const MAX_BYTES = 10 * 1024 * 1024;

    protected $signature = 'shopee:import-photos
        {file=database/data/shopee_catalog_26.11.19.json : Path to the catalog JSON, relative to the backend folder}
        {--commit : Download and attach the photos (without it this is a dry run)}';

    protected $description = 'Download the Shopee listing photos into the product galleries (dry run unless --commit).';

    public function handle(): int
    {
        $path = base_path($this->argument('file'));
        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        try {
            $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $plan = $this->buildPlan($data);
        } catch (RuntimeException|\JsonException $e) {
            $this->error($e->getMessage());
            $this->line('Nothing was downloaded.');

            return self::FAILURE;
        }

        foreach ($plan as $target) {
            $this->line(sprintf('%-40s %d photo(s) on Shopee, %d already here, %d to download', $target['label'], count($target['urls']), count($target['urls']) - count($target['missing']), count($target['missing'])));
        }
        $toDownload = collect($plan)->sum(fn ($t) => count($t['missing']));

        if (! $this->option('commit')) {
            $this->newLine();
            $this->warn("DRY RUN: {$toDownload} photo(s) to download, nothing written. Re-run with --commit to download them.");

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($plan as $target) {
            foreach ($target['missing'] as $url) {
                try {
                    $this->attach($target['model'], $url);
                    $this->line("  attached {$url}");
                } catch (RuntimeException $e) {
                    $failed++;
                    $this->error("  FAILED {$url}: ".$e->getMessage());
                }
            }
        }

        // Re-plan from the database: anything still missing means an attach didn't stick.
        $remaining = collect($this->buildPlan($data))->sum(fn ($t) => count($t['missing']));
        if ($remaining > 0) {
            $this->error("{$remaining} photo(s) are still missing ({$failed} failed to download). Re-run to retry the missing ones; photos already attached are kept.");

            return self::FAILURE;
        }
        $this->info("Imported {$toDownload} photo(s). Verified: every Shopee photo is now attached, 0 missing.");

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{label: string, model: Model, urls: string[], missing: string[]}>
     */
    protected function buildPlan(array $data): array
    {
        $primary = collect($data['listings'])->where('role', 'primary');
        $plan = [];

        foreach ($primary->groupBy('product_slug') as $slug => $listings) {
            $product = Product::where('slug', $slug)->first()
                ?? throw new RuntimeException("Product \"{$slug}\" does not exist in the database.");

            if ($listings->count() === 1) {
                $plan[] = $this->target("product {$slug}", $product, $listings[0]['image_urls']);

                continue;
            }

            foreach ($listings as $listing) {
                foreach ($listing['variations'] as $variation) {
                    $sku = $variation['maps_to_sku'] ?? throw new RuntimeException("Listing {$listing['shopee_item_id']} variation \"{$variation['name']}\" has no maps_to_sku.");
                    $variant = ProductVariant::where('sku', $sku)->where('product_id', $product->id)->first()
                        ?? throw new RuntimeException("Variant {$sku} does not exist under product \"{$slug}\".");
                    $plan[] = $this->target("variant {$sku}", $variant, $listing['image_urls']);
                }
            }
        }

        return $plan;
    }

    protected function target(string $label, Model $model, array $urls): array
    {
        foreach ($urls as $url) {
            if (! str_starts_with($url, self::ALLOWED_PREFIX)) {
                throw new RuntimeException("Refusing {$url}: only {$this->allowedPrefixLabel()} photos are downloaded.");
            }
        }

        $have = $model->getMedia('gallery')->map(fn ($m) => $m->getCustomProperty('source_url'))->filter()->all();

        return [
            'label' => $label,
            'model' => $model,
            'urls' => array_values($urls),
            'missing' => array_values(array_diff($urls, $have)),
        ];
    }

    private function allowedPrefixLabel(): string
    {
        return self::ALLOWED_PREFIX.'…';
    }

    protected function attach(Model $model, string $url): void
    {
        $response = Http::timeout(30)->retry(2, 500, throw: false)->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status());
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_BYTES) {
            throw new RuntimeException('larger than '.(self::MAX_BYTES / 1024 / 1024).' MB');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body);
        $extension = self::EXTENSIONS[$mime] ?? throw new RuntimeException("not a JPEG, PNG or WebP image ({$mime})");

        $name = basename($url);
        $temp = tempnam(sys_get_temp_dir(), 'shopee-photo-');
        try {
            file_put_contents($temp, $body);
            $model->addMedia($temp)
                ->usingFileName("{$name}.{$extension}")
                ->usingName($name)
                ->withCustomProperties(['source_url' => $url])
                ->toMediaCollection('gallery');
        } finally {
            File::delete($temp);
        }
    }
}
