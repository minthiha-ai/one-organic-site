<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Resources\MarketResource\Pages\EditMarket;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\RelationManagers\VariantsRelationManager;
use App\Models\Category;
use App\Models\Market;
use App\Models\MarketVariant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingRate;
use App\Models\User;
use App\Services\PaymentStatusUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Price and stock are per market (market_variant), not on the variant. */
class MarketPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['markets.placeholder_thb_to_hkd' => null]);
        // Shipping falls back to the flat rate; nothing here reaches a real service.
        Http::fake(['*' => Http::response(['status' => false], 500)]);
    }

    protected function product(): Product
    {
        $category = Category::create(['name' => 'Food', 'slug' => 'food']);

        return Product::create(['category_id' => $category->id, 'name' => 'Oil', 'slug' => 'oil']);
    }

    /** On sale in Thailand at ฿100 with 10 in stock, and in Hong Kong at HK$30 with 5. */
    protected function variantInBothMarkets(): ProductVariant
    {
        $variant = $this->createVariant(['product_id' => $this->product()->id, 'sku' => 'OIL-1', 'option_label' => '450ml', 'price' => 100, 'stock_quantity' => 10]);
        $variant->setMarket('hk', ['price' => 30, 'stock_quantity' => 5, 'is_available' => true]);

        return $variant;
    }

    protected function checkoutPayload(ProductVariant $variant, array $extra = []): array
    {
        return [
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
            'guest_name' => 'Test Customer',
            'guest_email' => 'test@example.com',
            'shipping' => ['recipient_name' => 'Test Customer', 'phone' => '0800000000', 'line1' => '1 Test Street', 'city' => 'Bangkok', 'postal_code' => '10110'],
            ...$extra,
        ];
    }

    protected function stock(ProductVariant $variant, string $market): int
    {
        return $variant->forMarket($market)->stock_quantity;
    }

    public function test_the_two_markets_are_seeded(): void
    {
        $this->assertSame(['th', 'hk'], Market::orderBy('id')->pluck('code')->all());
        $this->assertTrue(Market::default()->is_active);
        $this->assertFalse(Market::where('code', 'hk')->sole()->is_active);
        $this->assertSame('One Organic (Thailand) Co., Ltd.', Market::default()->seller_name);
    }

    public function test_a_new_variant_gets_an_unlisted_row_in_every_market(): void
    {
        $variant = ProductVariant::create(['product_id' => $this->product()->id, 'sku' => 'NEW', 'option_label' => 'New']);

        $this->assertFalse($variant->forMarket('th')->isListed());
        $this->assertFalse($variant->forMarket('th')->price_is_placeholder);
        $this->assertTrue($variant->forMarket('hk')->price_is_placeholder);
    }

    public function test_checkout_takes_price_and_stock_from_the_thai_market_row(): void
    {
        ShippingRate::create(['name' => 'Flat', 'rate' => 50, 'is_active' => true]);
        $variant = $this->variantInBothMarkets();
        // The deprecated columns must no longer matter.
        DB::table('product_variants')->where('id', $variant->id)->update(['price' => 999, 'stock_quantity' => 0]);

        $this->postJson('/api/checkout', $this->checkoutPayload($variant))
            ->assertStatus(201)
            ->assertJsonPath('data.subtotal', 200)
            ->assertJsonPath('data.currency', 'THB');

        $this->assertSame(8, $this->stock($variant, 'th'));
        $this->assertSame(5, $this->stock($variant, 'hk'), 'Hong Kong stock is separate.');
        $order = Order::sole();
        $this->assertSame(Market::default()->id, $order->market_id);
        $this->assertSame('en', $order->locale);
    }

    public function test_checkout_refuses_more_than_the_thai_stock_even_when_another_market_has_it(): void
    {
        ShippingRate::create(['name' => 'Flat', 'rate' => 50, 'is_active' => true]);
        $variant = $this->variantInBothMarkets();
        $variant->setMarket('th', ['stock_quantity' => 1]);

        $this->postJson('/api/checkout', $this->checkoutPayload($variant))->assertStatus(422);

        $this->assertSame(1, $this->stock($variant, 'th'));
    }

    public function test_checkout_refuses_a_variant_that_is_not_available_in_thailand(): void
    {
        ShippingRate::create(['name' => 'Flat', 'rate' => 50, 'is_active' => true]);
        $variant = $this->variantInBothMarkets();
        $variant->setMarket('th', ['is_available' => false]);

        $this->postJson('/api/checkout', $this->checkoutPayload($variant))->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_checkout_is_refused_in_hong_kong_until_it_has_payments_and_delivery(): void
    {
        ShippingRate::create(['name' => 'Flat', 'rate' => 50, 'is_active' => true]);
        Market::where('code', 'hk')->update(['is_active' => true]);
        $variant = $this->variantInBothMarkets();

        $this->postJson('/api/checkout', $this->checkoutPayload($variant, ['market' => 'hk']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('market');

        $this->assertSame(0, Order::count());
        $this->assertSame(5, $this->stock($variant, 'hk'));
    }

    public function test_a_refund_returns_stock_to_the_market_the_order_was_placed_in(): void
    {
        $variant = $this->variantInBothMarkets();
        $hk = Market::where('code', 'hk')->sole();

        $order = Order::create([
            'market_id' => $hk->id, 'currency' => 'HKD', 'guest_name' => 'T', 'guest_email' => 't@example.com', 'status' => OrderStatus::Paid,
            'subtotal' => 60, 'total' => 60, 'shipping_recipient_name' => 'T', 'shipping_phone' => '1', 'shipping_line1' => '1',
            'shipping_city' => 'HK', 'shipping_postal_code' => '0',
        ]);
        $order->items()->create(['product_variant_id' => $variant->id, 'product_name' => 'Oil', 'variant_label' => '450ml', 'sku' => 'OIL-1', 'unit_price' => 30, 'quantity' => 2]);
        $payment = Payment::create(['order_id' => $order->id, 'method' => PaymentMethod::Card, 'status' => PaymentStatus::Succeeded, 'amount' => 60]);

        (new PaymentStatusUpdater)->markRefunded($order, $payment, 60, restoreStock: true);

        $this->assertSame(7, $this->stock($variant, 'hk'));
        $this->assertSame(10, $this->stock($variant, 'th'));
    }

    public function test_the_catalog_only_lists_variants_available_and_priced_in_thailand(): void
    {
        $variant = $this->variantInBothMarkets();
        $hidden = ProductVariant::create(['product_id' => $variant->product_id, 'sku' => 'UNPRICED', 'option_label' => 'Unpriced']);

        $this->getJson('/api/products/oil')
            ->assertOk()
            ->assertJsonCount(1, 'data.variants')
            ->assertJsonPath('data.variants.0.price', 100)
            ->assertJsonPath('data.price_from', 100);

        $variant->setMarket('th', ['is_available' => false]);

        $this->getJson('/api/products')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/products/oil')->assertNotFound();
        $this->assertNotNull($hidden->forMarket('th'));
    }

    public function test_hong_kong_placeholders_have_no_price_without_a_rate(): void
    {
        $variant = $this->createVariant(['product_id' => $this->product()->id, 'sku' => 'A', 'option_label' => 'A', 'price' => 390]);

        $this->artisan('markets:fill-placeholders')->assertFailed();

        $row = $variant->forMarket('hk');
        $this->assertNull($row->price);
        $this->assertFalse($row->is_available);
        $this->assertTrue($row->price_is_placeholder);
    }

    public function test_hong_kong_placeholders_are_converted_at_the_rate_and_rounded_to_whole_dollars(): void
    {
        $variant = $this->createVariant(['product_id' => $this->product()->id, 'sku' => 'A', 'option_label' => 'A', 'price' => 390, 'compare_at_price' => 450]);
        config(['markets.placeholder_thb_to_hkd' => '0.23']);

        $this->artisan('markets:fill-placeholders')->assertSuccessful();

        $row = $variant->forMarket('hk');
        $this->assertSame('90.00', $row->price); // 89.7
        $this->assertSame('104.00', $row->compare_at_price); // 103.5
        $this->assertSame(0, $row->stock_quantity);
        $this->assertTrue($row->is_available);
        $this->assertTrue($row->price_is_placeholder);
    }

    public function test_filling_placeholders_again_never_overwrites_a_real_price_or_relists_a_hidden_one(): void
    {
        $product = $this->product();
        $real = $this->createVariant(['product_id' => $product->id, 'sku' => 'REAL', 'option_label' => 'R', 'price' => 100]);
        $hidden = $this->createVariant(['product_id' => $product->id, 'sku' => 'HIDDEN', 'option_label' => 'H', 'price' => 100]);
        config(['markets.placeholder_thb_to_hkd' => '0.2']);
        $this->artisan('markets:fill-placeholders')->assertSuccessful();

        $real->setMarket('hk', ['price' => 55]);
        $hidden->setMarket('hk', ['is_available' => false]);
        config(['markets.placeholder_thb_to_hkd' => '0.3']);
        $this->artisan('markets:fill-placeholders')->assertSuccessful();

        $this->assertSame('55.00', $real->forMarket('hk')->price);
        $this->assertFalse($real->forMarket('hk')->price_is_placeholder);
        $this->assertSame('30.00', $hidden->forMarket('hk')->price);
        $this->assertFalse($hidden->forMarket('hk')->is_available);
    }

    public function test_the_backfill_copies_each_variants_price_and_stock_to_thailand(): void
    {
        $product = $this->product();
        $id = DB::table('product_variants')->insertGetId([
            'product_id' => $product->id, 'sku' => 'OLD', 'option_label' => 'Old', 'price' => 390, 'compare_at_price' => 420,
            'wholesale_price' => 273, 'stock_quantity' => 37,
        ]);
        config(['markets.placeholder_thb_to_hkd' => '0.25']);
        $backfill = require database_path('migrations/2026_12_12_000003_backfill_market_variant.php');

        $backfill->up();
        $backfill->up(); // a retried deploy must not duplicate or change anything

        $variant = ProductVariant::find($id);
        $th = $variant->forMarket('th');
        $this->assertSame(['390.00', '420.00', '273.00', 37, true, false], [$th->price, $th->compare_at_price, $th->wholesale_price, $th->stock_quantity, $th->is_available, $th->price_is_placeholder]);
        $hk = $variant->forMarket('hk');
        $this->assertSame(['98.00', 0, true, true], [$hk->price, $hk->stock_quantity, $hk->is_available, $hk->price_is_placeholder]);
        $this->assertSame(2, MarketVariant::count());
    }

    public function test_the_variant_form_edits_price_and_stock_per_market_and_clears_the_placeholder(): void
    {
        config(['markets.placeholder_thb_to_hkd' => '0.2']);
        $variant = $this->createVariant(['product_id' => $this->product()->id, 'sku' => 'A', 'option_label' => 'A', 'price' => 100, 'stock_quantity' => 4]);
        $this->artisan('markets:fill-placeholders')->assertSuccessful();
        $this->actingAs(User::factory()->create());
        $manager = fn () => Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $variant->product, 'pageClass' => EditProduct::class]);

        // Saving without touching the HK price keeps it flagged.
        $manager()->mountTableAction('edit', $variant)->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertTrue($variant->forMarket('hk')->price_is_placeholder);

        $manager()->mountTableAction('edit', $variant)
            ->assertTableActionDataSet(['markets.th.price' => '100.00', 'markets.th.stock_quantity' => 4, 'markets.hk.price' => '20.00'])
            ->setTableActionData(['markets.hk.price' => 48, 'markets.hk.stock_quantity' => 7])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $hk = $variant->forMarket('hk');
        $this->assertSame(['48.00', 7, false], [$hk->price, $hk->stock_quantity, $hk->price_is_placeholder]);
        $this->assertSame('100.00', $variant->forMarket('th')->price);
    }

    public function test_creating_a_variant_in_the_admin_saves_its_market_prices(): void
    {
        $product = $this->product();
        $this->actingAs(User::factory()->create());

        Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
            ->callTableAction('create', data: ['option_label' => '1L', 'sku' => 'OIL-1L', 'markets.th.price' => 700, 'markets.th.stock_quantity' => 3])
            ->assertHasNoTableActionErrors();

        $variant = ProductVariant::where('sku', 'OIL-1L')->sole();
        $this->assertSame('700.00', $variant->forMarket('th')->price);
        $this->assertTrue($variant->forMarket('th')->isListed());
        $this->assertFalse($variant->forMarket('hk')->isListed());
    }

    public function test_market_settings_can_be_edited_but_thailand_stays_live(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(EditMarket::class, ['record' => Market::where('code', 'hk')->value('id')])
            ->fillForm(['is_active' => true, 'contact_whatsapp' => '+852 0000 0000'])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(EditMarket::class, ['record' => Market::default()->id])
            ->assertFormFieldIsDisabled('is_active');

        $hk = Market::where('code', 'hk')->sole();
        $this->assertTrue($hk->is_active);
        $this->assertSame('+852 0000 0000', $hk->contact_whatsapp);
        $this->assertSame('HKD', $hk->currency);
    }
}
