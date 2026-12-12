<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Mail\OrderConfirmationMail;
use App\Models\Address;
use App\Models\Market;
use App\Models\MarketVariant;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\ShippingQuoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function store(CheckoutRequest $request)
    {
        $customer = $request->user('sanctum');

        $market = $this->resolveMarket($request);

        $shipping = $this->resolveShippingAddress($request, $customer);

        // Computed before the transaction, deliberately — this calls out to
        // SHIPPOP over HTTP (up to a 15s timeout), and that must never
        // happen while holding the row locks the transaction takes on
        // market_variant below.
        $shippingCost = (new ShippingQuoteService)->quote($request->input('items'), $shipping);

        $order = DB::transaction(function () use ($request, $market, $customer, $shipping, $shippingCost) {
            // Lock this market's price and stock rows for the duration of the
            // transaction so two concurrent checkouts can't both oversell the
            // last unit in stock.
            $variantIds = collect($request->input('items'))->pluck('product_variant_id');
            $rows = MarketVariant::query()
                ->where('market_id', $market->id)
                ->whereIn('product_variant_id', $variantIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('product_variant_id');
            $variants = ProductVariant::query()
                ->whereIn('id', $variantIds)
                ->with('product')
                ->get()
                ->keyBy('id');

            $subtotal = 0;
            $lineItems = [];

            foreach ($request->input('items') as $line) {
                $variant = $variants->get($line['product_variant_id']);
                $row = $rows->get($line['product_variant_id']);
                $quantity = (int) $line['quantity'];

                if (! $variant || ! $variant->is_active || ! $row?->isListed()) {
                    throw ValidationException::withMessages([
                        'items' => 'One of the items in your cart is no longer available.',
                    ]);
                }

                if ($row->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Only {$row->stock_quantity} left of {$variant->product->name} ({$variant->option_label}).",
                    ]);
                }

                $lineTotal = $row->price * $quantity;
                $subtotal += $lineTotal;

                $lineItems[] = [
                    'variant' => $variant,
                    'row' => $row,
                    'quantity' => $quantity,
                    'line_total' => $lineTotal,
                ];
            }

            $discountTotal = 0;

            $order = Order::create([
                'customer_id' => $customer?->id,
                'guest_name' => $customer?->name ?? $request->input('guest_name'),
                'guest_email' => $customer?->email ?? $request->input('guest_email'),
                'guest_phone' => $customer?->phone ?? $request->input('guest_phone'),
                'status' => 'pending',
                'market_id' => $market->id,
                'currency' => $market->currency,
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'discount_total' => $discountTotal,
                'total' => $subtotal + $shippingCost - $discountTotal,
                'shipping_recipient_name' => $shipping['recipient_name'],
                'shipping_phone' => $shipping['phone'],
                'shipping_line1' => $shipping['line1'],
                'shipping_line2' => $shipping['line2'] ?? null,
                'shipping_city' => $shipping['city'],
                'shipping_state' => $shipping['state'] ?? null,
                'shipping_postal_code' => $shipping['postal_code'],
                'shipping_country' => $shipping['country'] ?? 'TH',
                'payment_method' => $request->input('payment_method'),
                'notes' => $request->input('notes'),
            ]);

            foreach ($lineItems as $line) {
                $variant = $line['variant'];

                $order->items()->create([
                    'product_variant_id' => $variant->id,
                    'product_name' => $variant->product->getTranslation('name', 'en'),
                    'variant_label' => $variant->getTranslation('option_label', 'en'),
                    'sku' => $variant->sku,
                    'unit_price' => $line['row']->price,
                    'quantity' => $line['quantity'],
                    'line_total' => $line['line_total'],
                ]);

                $line['row']->decrement('stock_quantity', $line['quantity']);
            }

            return $order;
        });

        // Cash on Delivery has no "payment succeeded" moment to hook a
        // confirmation off of — it's already the order — so it sends here
        // rather than from PaymentStatusUpdater::markSucceeded(), which a
        // COD order never reaches. Card/PromptPay orders confirm there
        // instead, once payment actually completes.
        if ($order->payment_method === 'cod') {
            Mail::to($order->guest_email)->queue(new OrderConfirmationMail($order));
        }

        return new OrderResource($order->load('items'));
    }

    /**
     * The shipping quote and Xendit are both THB-only, so a market in another
     * currency can't check out until it has its own payments and delivery.
     */
    protected function resolveMarket(CheckoutRequest $request): Market
    {
        $market = Market::where('code', $request->input('market', Market::DEFAULT_CODE))->firstOrFail();

        if (! $market->is_active || $market->currency !== 'THB') {
            throw ValidationException::withMessages([
                'market' => "Online checkout isn't available in this market yet.",
            ]);
        }

        return $market;
    }

    protected function resolveShippingAddress(CheckoutRequest $request, $customer): array
    {
        if ($request->filled('address_id')) {
            $address = Address::findOrFail($request->integer('address_id'));

            if (! $customer || $address->customer_id !== $customer->id) {
                throw ValidationException::withMessages([
                    'address_id' => 'That address does not belong to you.',
                ]);
            }

            return [
                'recipient_name' => $address->recipient_name,
                'phone' => $address->phone,
                'line1' => $address->line1,
                'line2' => $address->line2,
                'city' => $address->city,
                'state' => $address->state,
                'postal_code' => $address->postal_code,
                'country' => $address->country,
            ];
        }

        return $request->input('shipping');
    }
}
