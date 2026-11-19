<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\RelationManagers\VariantsRelationManager;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * shopee:import-photos and the gallery the API serves, against the real
 * captured catalog file (database/data/shopee_catalog_26.11.19.json):
 * 7 oil photos, 8 syrup photos, 2 photos for each of the four soaps.
 */
class ShopeePhotoGalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function seedCatalog(): void
    {
        $food = Category::create(['name' => 'Food', 'slug' => 'food']);
        $body = Category::create(['name' => 'Bath & Body', 'slug' => 'bath-body']);

        $oil = Product::create(['category_id' => $food->id, 'name' => 'Virgin Coconut Oil', 'slug' => 'virgin-coconut-oil']);
        foreach (['125', '450', '900'] as $ml) {
            $this->variant($oil, "OO-VCO-{$ml}");
        }
        $syrup = Product::create(['category_id' => $food->id, 'name' => 'Coconut Syrup', 'slug' => 'coconut-syrup']);
        $this->variant($syrup, 'OO-SYR-600');
        $soap = Product::create(['category_id' => $body->id, 'name' => 'Coconut Oil Soap', 'slug' => 'coconut-oil-soap']);
        foreach (['PLAIN', 'CASTOR', 'SHEA', 'CHARCOAL'] as $kind) {
            $this->variant($soap, "OO-SOAP-{$kind}");
        }
    }

    private function variant(Product $product, string $sku): ProductVariant
    {
        return ProductVariant::create(['product_id' => $product->id, 'sku' => $sku, 'option_label' => $sku, 'price' => 100, 'stock_quantity' => 10]);
    }

    private function jpeg(int $size = 400): string
    {
        $img = imagecreatetruecolor($size, $size);
        imagefill($img, 0, 0, imagecolorallocate($img, 220, 180, 90));
        ob_start();
        imagejpeg($img);
        $bytes = ob_get_clean();
        unset($img);

        return $bytes;
    }

    private function fakeShopee(): void
    {
        Http::fake(['cf.shopee.co.th/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg'])]);
    }

    public function test_dry_run_lists_every_photo_and_downloads_nothing(): void
    {
        $this->seedCatalog();
        Http::fake();

        $this->artisan('shopee:import-photos')
            ->expectsOutputToContain('DRY RUN: 23 photo(s) to download')
            ->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, \Spatie\MediaLibrary\MediaCollections\Models\Media::count());
    }

    public function test_commit_puts_shared_photos_on_the_product_and_soap_photos_on_each_variant(): void
    {
        $this->seedCatalog();
        $this->fakeShopee();

        $this->artisan('shopee:import-photos --commit')->expectsOutputToContain('0 missing')->assertSuccessful();

        // Oil (7) and syrup (8): one listing for the whole product -> on the product, nothing on the variants.
        $this->assertCount(7, Product::where('slug', 'virgin-coconut-oil')->first()->getMedia('gallery'));
        $this->assertCount(8, Product::where('slug', 'coconut-syrup')->first()->getMedia('gallery'));
        $this->assertCount(0, ProductVariant::where('sku', 'OO-VCO-450')->first()->getMedia('gallery'));

        // Soaps: a listing per variant, 2 photos each, nothing on the soap product itself.
        $this->assertCount(0, Product::where('slug', 'coconut-oil-soap')->first()->getMedia('gallery'));
        foreach (['PLAIN', 'CASTOR', 'SHEA', 'CHARCOAL'] as $kind) {
            $this->assertCount(2, ProductVariant::where('sku', "OO-SOAP-{$kind}")->first()->getMedia('gallery'), $kind);
        }
    }

    public function test_photos_keep_shopees_order_and_remember_their_source_url(): void
    {
        $this->seedCatalog();
        $this->fakeShopee();
        $this->artisan('shopee:import-photos --commit')->assertSuccessful();

        $listing = collect(json_decode(file_get_contents(base_path('database/data/shopee_catalog_26.11.19.json')), true)['listings'])
            ->firstWhere('shopee_item_id', 24240988538);
        $stored = Product::where('slug', 'virgin-coconut-oil')->first()->getMedia('gallery')->map(fn ($m) => $m->getCustomProperty('source_url'))->all();

        $this->assertSame($listing['image_urls'], $stored);
    }

    public function test_running_it_again_downloads_nothing_and_creates_no_duplicates(): void
    {
        $this->seedCatalog();
        $this->fakeShopee();
        $this->artisan('shopee:import-photos --commit')->assertSuccessful();
        $before = \Spatie\MediaLibrary\MediaCollections\Models\Media::count();

        Http::fake();
        $this->artisan('shopee:import-photos --commit')->expectsOutputToContain('Imported 0 photo(s)')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame($before, \Spatie\MediaLibrary\MediaCollections\Models\Media::count());
    }

    public function test_photos_uploaded_by_hand_are_never_touched(): void
    {
        $this->seedCatalog();
        $this->fakeShopee();
        $oil = Product::where('slug', 'virgin-coconut-oil')->first();
        $path = sys_get_temp_dir().'/hand-'.uniqid().'.jpg';
        file_put_contents($path, $this->jpeg());
        $oil->addMedia($path)->toMediaCollection('gallery');

        $this->artisan('shopee:import-photos --commit')->assertSuccessful();

        $media = $oil->fresh()->getMedia('gallery');
        $this->assertCount(8, $media);
        $this->assertNull($media->first()->getCustomProperty('source_url'));
    }

    public function test_a_failed_download_is_reported_and_a_rerun_fetches_only_what_is_missing(): void
    {
        $this->seedCatalog();
        $jpeg = $this->jpeg();
        $shopeeIsUp = false;
        Http::fake(function ($request) use (&$shopeeIsUp, $jpeg) {
            return ! $shopeeIsUp && str_ends_with($request->url(), 'mvn3fmlbltl6d7')
                ? Http::response('gone', 404)
                : Http::response($jpeg, 200);
        });

        $this->artisan('shopee:import-photos --commit')->expectsOutputToContain('1 photo(s) are still missing')->assertFailed();
        $this->assertCount(6, Product::where('slug', 'virgin-coconut-oil')->first()->getMedia('gallery'));

        $shopeeIsUp = true;
        $this->artisan('shopee:import-photos --commit')->expectsOutputToContain('Imported 1 photo(s)')->assertSuccessful();
        $this->assertCount(7, Product::where('slug', 'virgin-coconut-oil')->first()->getMedia('gallery'));
    }

    public function test_something_that_is_not_an_image_is_refused(): void
    {
        $this->seedCatalog();
        Http::fake(['cf.shopee.co.th/*' => Http::response('<html>blocked</html>', 200, ['Content-Type' => 'text/html'])]);

        $this->artisan('shopee:import-photos --commit')->expectsOutputToContain('not a JPEG, PNG or WebP image')->assertFailed();

        $this->assertSame(0, \Spatie\MediaLibrary\MediaCollections\Models\Media::count());
    }

    public function test_only_shopee_urls_are_ever_fetched(): void
    {
        $this->seedCatalog();
        Http::fake();
        $data = json_decode(file_get_contents(base_path('database/data/shopee_catalog_26.11.19.json')), true);
        $data['listings'][0]['image_urls'][0] = 'https://evil.example.com/file/x';
        $file = 'storage/framework/testing/catalog-'.uniqid().'.json';
        @mkdir(dirname(base_path($file)), 0777, true);
        file_put_contents(base_path($file), json_encode($data));

        $this->artisan("shopee:import-photos {$file} --commit")->expectsOutputToContain('Refusing https://evil.example.com')->assertFailed();

        Http::assertNothingSent();
        @unlink(base_path($file));
    }

    public function test_the_api_serves_the_gallery_in_order_with_small_strip_copies(): void
    {
        $this->seedCatalog();
        $this->fakeShopee();
        $this->artisan('shopee:import-photos --commit')->assertSuccessful();

        $oil = $this->getJson('/api/products/virgin-coconut-oil')->assertOk()->json('data');
        $this->assertCount(7, $oil['gallery']);
        $this->assertSame([], $oil['variants'][0]['gallery']);

        $first = Product::where('slug', 'virgin-coconut-oil')->first()->getFirstMedia('gallery');
        $this->assertTrue($first->hasGeneratedConversion('detail'));
        $this->assertTrue($first->hasGeneratedConversion('strip'));
        $this->assertFalse($first->hasGeneratedConversion('thumb'), 'Gallery photos don\'t need the shop-card copy.');
        $this->assertSame($first->getUrl('detail'), $oil['gallery'][0]['url']);
        $this->assertSame($first->getUrl('strip'), $oil['gallery'][0]['thumb_url']);
        [$stripWidth] = getimagesize($first->getPath('strip'));
        $this->assertSame(160, $stripWidth);

        $soap = $this->getJson('/api/products/coconut-oil-soap')->assertOk()->json('data');
        $this->assertSame([], $soap['gallery']);
        $this->assertCount(2, $soap['variants'][0]['gallery']);
    }

    public function test_a_product_with_no_photos_has_empty_galleries_and_the_list_endpoint_carries_them_too(): void
    {
        $this->seedCatalog();

        $this->getJson('/api/products/virgin-coconut-oil')->assertOk()->assertJsonPath('data.gallery', []);

        $this->fakeShopee();
        $this->artisan('shopee:import-photos --commit')->assertSuccessful();
        $list = collect($this->getJson('/api/products')->assertOk()->json('data'))->keyBy('slug');
        $this->assertCount(8, $list['coconut-syrup']['gallery']);
    }

    public function test_the_product_list_does_not_query_media_per_product(): void
    {
        $this->seedCatalog();
        $this->fakeShopee();
        $this->artisan('shopee:import-photos --commit')->assertSuccessful();

        $queries = 0;
        \DB::listen(function ($q) use (&$queries) {
            if (str_contains($q->sql, 'from "media"') || str_contains($q->sql, 'from `media`')) {
                $queries++;
            }
        });
        $this->getJson('/api/products')->assertOk();

        // One for products' media, one for variants' media — not one per product or variant.
        $this->assertLessThanOrEqual(2, $queries);
    }

    public function test_the_product_and_variant_admin_forms_have_a_gallery_field_and_still_save(): void
    {
        $this->seedCatalog();
        $this->fakeShopee();
        $this->artisan('shopee:import-photos --commit')->assertSuccessful();
        $this->actingAs(User::factory()->create());

        $oil = Product::where('slug', 'virgin-coconut-oil')->first();
        Livewire::test(EditProduct::class, ['record' => $oil->getRouteKey()])
            ->assertFormFieldExists('gallery')
            ->fillForm(['tagline' => 'Edited'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Edited', $oil->fresh()->tagline);
        $this->assertCount(7, $oil->fresh()->getMedia('gallery'), 'Saving the form must not drop the photos.');

        $soap = Product::where('slug', 'coconut-oil-soap')->first();
        $variant = $soap->variants->first();
        Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $soap, 'pageClass' => EditProduct::class])
            ->mountTableAction('edit', $variant)
            ->setTableActionData(['price' => 190])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $this->assertSame('190.00', $variant->fresh()->price);
        $this->assertCount(2, $variant->fresh()->getMedia('gallery'));
    }
}
