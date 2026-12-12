<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\TranslatesText;
use App\Models\Market;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    use TranslatesText;

    public function toArray(Request $request): array
    {
        $row = $this->forMarket(Market::forRequest($request));

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'option_label' => $this->text($request, 'option_label'),
            $this->mergeWhen($request->attributes->has('translations'), fn () => [
                'name' => $this->text($request, 'name'),
                'description' => $this->text($request, 'description'),
            ]),
            'price' => (float) $row?->price,
            'compare_at_price' => $row?->compare_at_price !== null ? (float) $row->compare_at_price : null,
            'shopee_url' => $this->shopee_url,
            'in_stock' => (bool) $row?->inStock(),
            'stock_quantity' => $row?->stock_quantity ?? 0,
            'is_default' => $this->is_default,
            'image_url' => $this->image_url,
            'thumb_url' => $this->thumb_url,
            // Extra photos for this variant alone (soaps); see ProductResource::gallery for shared ones.
            'gallery' => $this->galleryPhotos(),
            'tags' => $this->text($request, 'tags') ?? [],
            'highlights' => $this->text($request, 'highlights') ?? [],
            'usage_items' => $this->text($request, 'usage_items') ?? [],
            'storage_instructions' => $this->text($request, 'storage_instructions') ?? [],
            'lather' => $this->text($request, 'lather'),
            'skin_type' => $this->text($request, 'skin_type'),
            'moisturizing_strength' => $this->text($request, 'moisturizing_strength'),
            'ingredients' => $this->text($request, 'ingredients'),
            'shelf_life_months' => $this->shelf_life_months,
            'fda_registration_number' => $this->fda_registration_number,
            'cosmetic_declaration_number' => $this->cosmetic_declaration_number,
        ];
    }
}
