<?php

namespace App\Models;

use App\Models\Concerns\HasStorefrontPhotos;
use App\Models\Concerns\HasTranslatedText;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ProductVariant extends Model implements HasMedia
{
    use HasFactory, HasStorefrontPhotos, HasTranslatedText, InteractsWithMedia;

    /**
     * Text held per language; reading falls back to English. `name` and
     * `description` are the Shopee listing title and text, so far Thai only.
     */
    public array $translatable = [
        'name', 'description', 'option_label', 'tags', 'highlights', 'usage_items', 'storage_instructions',
        'lather', 'skin_type', 'moisturizing_strength', 'ingredients',
    ];

    protected $fillable = [
        'product_id',
        'sku',
        'option_label',
        'name',
        'description',
        'shopee_url',
        'shopee_item_id',
        'shopee_model_id',
        'shopee_attributes',
        'barcode',
        'fda_registration_number',
        'cosmetic_declaration_number',
        'weight_grams',
        'length_cm',
        'width_cm',
        'height_cm',
        'is_default',
        'sort_order',
        'tags',
        'highlights',
        'usage_items',
        'storage_instructions',
        'lather',
        'skin_type',
        'moisturizing_strength',
        'ingredients',
        'shelf_life_months',
        'is_active',
    ];

    /**
     * DEPRECATED columns: `price`, `compare_at_price`, `wholesale_price` and
     * `stock_quantity` on product_variants are no longer read or written. Price
     * and stock are per market (see MarketVariant). They are kept until
     * production has run on market_variant, then dropped. The default below
     * only satisfies the old NOT NULL on `price`.
     */
    protected $attributes = [
        'price' => 0,
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'shopee_attributes' => 'array',
    ];

    protected static function booted(): void
    {
        // Every variant has a row in every market, unpriced and unavailable
        // until someone sets it up.
        static::created(function (ProductVariant $variant) {
            foreach (Market::all() as $market) {
                $variant->marketVariants()->firstOrCreate(
                    ['market_id' => $market->id],
                    ['price_is_placeholder' => $market->code !== Market::DEFAULT_CODE],
                );
            }
        });
    }

    public function marketVariants(): HasMany
    {
        return $this->hasMany(MarketVariant::class);
    }

    /** This variant's row in a market; uses eager-loaded rows when present. */
    public function forMarket(Market|string $market = Market::DEFAULT_CODE): ?MarketVariant
    {
        $id = $market instanceof Market ? $market->id : Market::where('code', $market)->value('id');

        return $this->relationLoaded('marketVariants')
            ? $this->marketVariants->firstWhere('market_id', $id)
            : $this->marketVariants()->where('market_id', $id)->first();
    }

    /** Create or change this variant's price and stock in one market. */
    public function setMarket(Market|string $market, array $values): MarketVariant
    {
        $id = $market instanceof Market ? $market->id : Market::where('code', $market)->firstOrFail()->id;

        $row = $this->marketVariants()->firstOrNew(['market_id' => $id]);
        $row->fill($values)->save();
        $this->unsetRelation('marketVariants');

        return $row;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile();
        // Extra photos under the main picture (Shopee listing photos, or uploaded in the admin).
        $this->addMediaCollection('gallery');
    }

    /**
     * `image` is the variant's main picture. The resized copies (see
     * HasStorefrontPhotos) exist so the storefront never ships a full-size
     * camera photo; the live soap shots are 6240px wide, ~1.9 MB each.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addStorefrontConversions(['image', 'gallery'], withStrip: true);
    }

    // Detail-size copy; the full original if it hasn't been generated yet.
    public function getImageUrlAttribute(): ?string
    {
        return $this->getFirstMediaUrl('image', 'detail') ?: null;
    }

    public function getThumbUrlAttribute(): ?string
    {
        return $this->getFirstMediaUrl('image', 'thumb') ?: null;
    }
}
