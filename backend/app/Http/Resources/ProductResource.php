<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\TranslatesText;
use App\Models\Market;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    use TranslatesText;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->text($request, 'name'),
            // Old routes only; market routes carry Thai inside `name`.
            'name_th' => $this->when(! $request->attributes->has('translations'), fn () => $this->getTranslation('name', 'th', false)),
            'slug' => $this->slug,
            'script_eyebrow' => $this->text($request, 'script_eyebrow'),
            'tagline' => $this->text($request, 'tagline'),
            'description' => $this->text($request, 'description'),
            'brand' => $this->brand,
            'country_of_origin' => $this->country_of_origin,
            'shopee_url' => $this->shopee_url,
            // Photos shared by every size (oil, syrup), in display order. The page shows the
            // selected variant's own photos first, then these.
            'gallery' => $this->galleryPhotos(),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'price_from' => $this->whenLoaded('variants', fn () => (float) $this->variants->map(fn ($v) => $v->forMarket(Market::forRequest($request))?->price)->filter(fn ($price) => $price !== null)->min()),
            'default_variant' => $this->whenLoaded('variants', fn () => new ProductVariantResource($this->displayVariant())),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
        ];
    }
}
