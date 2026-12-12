<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CheckoutClosedTest extends TestCase
{
    use RefreshDatabase;

    public function test_closed_checkout_creates_no_order_keeps_stock_and_sends_no_mail(): void
    {
        config(['shop.checkout_enabled' => false]);
        Mail::fake();

        $category = Category::create(['name' => 'Test', 'slug' => 'test']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Test Product', 'slug' => 'test-product']);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'TEST-1',
            'option_label' => 'Default',
            'price' => 100,
            'stock_quantity' => 10,
        ]);

        $this->postJson('/api/checkout', [
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
            'guest_name' => 'Test Customer',
            'guest_email' => 'test@example.com',
            'payment_method' => 'cod',
            'shipping' => [
                'recipient_name' => 'Test Customer',
                'phone' => '0800000000',
                'line1' => '123 Test Street',
                'city' => 'Bangkok',
                'postal_code' => '10110',
            ],
        ])->assertForbidden();

        $this->assertSame(0, Order::count());
        $this->assertSame(10, $variant->fresh()->stock_quantity);
        Mail::assertNothingOutgoing();
    }

    public function test_closed_checkout_refuses_new_payments(): void
    {
        config(['shop.checkout_enabled' => false]);

        $order = Order::create([
            'guest_name' => 'Test Customer',
            'guest_email' => 'test@example.com',
            'status' => 'pending',
            'currency' => 'THB',
            'subtotal' => 100,
            'total' => 100,
            'shipping_recipient_name' => 'Test Customer',
            'shipping_phone' => '0800000000',
            'shipping_line1' => '123 Test Street',
            'shipping_city' => 'Bangkok',
            'shipping_postal_code' => '10110',
            'shipping_country' => 'TH',
            'payment_method' => 'card',
        ]);

        foreach (['card', 'promptpay'] as $method) {
            $this->postJson("/api/orders/{$order->order_number}/payments/{$method}", ['email' => 'test@example.com'])
                ->assertForbidden();
        }
    }
}
