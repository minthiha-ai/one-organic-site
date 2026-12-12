<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Market;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The market-scoped catalog: each market's prices and stock, every language's text. */
class MarketApiTest extends TestCase
{
    use RefreshDatabase;

    protected ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::create(['name' => ['en' => 'Food', 'th' => 'อาหาร'], 'slug' => 'food']);
        $product = Product::create([
            'category_id' => $category->id, 'slug' => 'oil',
            'name' => ['en' => 'Coconut Oil', 'th' => 'น้ำมันมะพร้าว', 'zh-Hant' => '椰子油'],
        ]);
        $this->variant = $this->createVariant([
            'product_id' => $product->id, 'sku' => 'OIL', 'option_label' => '450ml',
            'price' => 390, 'stock_quantity' => 7, 'is_default' => true, 'tags' => ['Vegan'],
        ]);
    }

    protected function openHongKong(array $row = []): void
    {
        Market::where('code', 'hk')->update(['is_active' => true]);
        $this->variant->setMarket('hk', $row + ['price' => 98, 'stock_quantity' => 0, 'is_available' => true]);
    }

    public function test_each_market_answers_with_its_own_price_stock_and_currency(): void
    {
        $this->openHongKong();

        $this->getJson('/api/markets/th/products')->assertOk()
            ->assertJsonPath('data.0.price_from', 390)
            ->assertJsonPath('data.0.variants.0.stock_quantity', 7)
            ->assertJsonPath('data.0.variants.0.in_stock', true);

        $this->getJson('/api/markets/hk/products/oil')->assertOk()
            ->assertJsonPath('data.price_from', 98)
            ->assertJsonPath('data.default_variant.price', 98)
            ->assertJsonPath('data.default_variant.in_stock', false);

        $this->getJson('/api/markets')->assertOk()
            ->assertJsonPath('data.0.code', 'th')->assertJsonPath('data.0.currency', 'THB')
            ->assertJsonPath('data.1.code', 'hk')->assertJsonPath('data.1.currency', 'HKD')
            ->assertJsonPath('data.1.default_locale', 'zh-Hant');
    }

    public function test_text_comes_as_a_map_of_the_market_languages(): void
    {
        $data = $this->getJson('/api/markets/th/products/oil')->assertOk()->json('data');

        $this->assertSame(['en' => 'Coconut Oil', 'th' => 'น้ำมันมะพร้าว', 'zh-Hant' => '椰子油'], $data['name']);
        $this->assertSame(['en' => 'Food', 'th' => 'อาหาร'], $data['category']['name']);
        $this->assertSame(['en' => ['Vegan']], $data['variants'][0]['tags']);
        $this->assertArrayNotHasKey('name_th', $data);
        // Untranslated text is an empty object, not an empty list.
        $this->assertStringContainsString('"tagline":{}', $this->getJson('/api/markets/th/products/oil')->getContent());
        $this->getJson('/api/markets/th/categories')->assertOk()->assertJsonPath('data.0.name.th', 'อาหาร');

        // A language switched off for the market is not sent.
        Market::where('code', 'th')->update(['enabled_locales' => json_encode(['en', 'th'])]);
        $this->assertSame(['en', 'th'], array_keys($this->getJson('/api/markets/th/products/oil')->json('data.name')));
    }

    public function test_the_old_routes_still_answer_in_english_for_thailand(): void
    {
        $this->openHongKong();

        $this->getJson('/api/products/oil')->assertOk()
            ->assertJsonPath('data.name', 'Coconut Oil')
            ->assertJsonPath('data.name_th', 'น้ำมันมะพร้าว')
            ->assertJsonPath('data.price_from', 390)
            ->assertJsonPath('data.variants.0.tags', ['Vegan'])
            ->assertJsonPath('data.variants.0.highlights', []);
        $this->getJson('/api/categories')->assertOk()->assertJsonPath('data.0.name', 'Food');
    }

    public function test_a_closed_or_unknown_market_is_not_found(): void
    {
        foreach (['hk', 'us'] as $code) {
            $this->getJson("/api/markets/{$code}/products")->assertNotFound();
            $this->getJson("/api/markets/{$code}/products/oil")->assertNotFound();
            $this->getJson("/api/markets/{$code}/categories")->assertNotFound();
        }
        $this->assertSame(['th'], array_column($this->getJson('/api/markets')->json('data'), 'code'));
    }

    public function test_a_variant_without_a_price_in_the_market_is_not_listed(): void
    {
        $this->openHongKong(['price' => null]);

        $this->getJson('/api/markets/hk/products')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/markets/hk/products/oil')->assertNotFound();
    }

    public function test_market_routes_can_be_cached_by_the_cdn(): void
    {
        foreach (['/api/markets', '/api/markets/th/products', '/api/markets/th/products/oil', '/api/markets/th/categories'] as $url) {
            $this->assertStringContainsString('s-maxage=300', $this->getJson($url)->headers->get('Cache-Control'), $url);
        }
        $this->assertStringNotContainsString('s-maxage', $this->getJson('/api/markets/hk/products')->headers->get('Cache-Control'));
    }

    public function test_a_customer_can_read_and_save_their_market_and_language(): void
    {
        $this->putJson('/api/auth/me', ['preferred_market' => 'th'])->assertUnauthorized();

        Sanctum::actingAs($customer = Customer::factory()->create(['name' => 'Kept']));

        $this->putJson('/api/auth/me', ['preferred_market' => 'th', 'preferred_locale' => 'zh-Hant', 'name' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.preferred_market', 'th')
            ->assertJsonPath('data.preferred_locale', 'zh-Hant');
        $this->assertSame('Kept', $customer->fresh()->name, 'Only the two preferences can be changed here.');
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.preferred_locale', 'zh-Hant');

        $this->putJson('/api/auth/me', ['preferred_market' => 'hk'])->assertJsonValidationErrors('preferred_market');
        $this->putJson('/api/auth/me', ['preferred_locale' => 'fr'])->assertJsonValidationErrors('preferred_locale');
    }
}
