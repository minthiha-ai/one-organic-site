<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Market;
use App\Models\Product;
use Closure;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $market = Market::forRequest($request);

        $products = Product::query()
            ->with($this->relations($market))
            ->where('is_active', true)
            ->whereHas('variants', $this->sellableIn($market))
            ->when($request->filled('category'), function ($query) use ($request) {
                $query->whereHas('category', fn ($q) => $q->where('slug', $request->string('category')));
            })
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(function ($q) use ($search) {
                    $q->whereTranslationLike('name', $search)
                        ->orWhere(fn ($or) => $or->whereTranslationLike('tagline', $search));
                });
            })
            ->orderBy('sort_order')
            ->get();

        return ProductResource::collection($products);
    }

    public function show(Request $request, Product $product)
    {
        $product->load($this->relations(Market::forRequest($request)));

        abort_if($product->variants->isEmpty(), 404);

        return new ProductResource($product);
    }

    /** Active variants that have a price and are available in the market. */
    private function sellableIn(Market $market): Closure
    {
        return fn ($q) => $q->where('is_active', true)
            ->whereHas('marketVariants', fn ($rows) => $rows->where('market_id', $market->id)->listed());
    }

    private function relations(Market $market): array
    {
        $sellable = $this->sellableIn($market);

        return [
            'category',
            'media',
            'variants' => fn ($q) => $sellable($q)->orderBy('sort_order'),
            'variants.media',
            'variants.marketVariants',
        ];
    }
}
