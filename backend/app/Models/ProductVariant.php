<?php

namespace App\Models;

use App\Models\Concerns\HasStorefrontPhotos;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ProductVariant extends Model implements HasMedia
{
    use HasFactory, HasStorefrontPhotos, InteractsWithMedia;

    protected $fillable = [
        'product_id',
        'sku',
        'option_label',
        'name_th',
        'description_th',
        'price',
        'compare_at_price',
        'shopee_url',
        'shopee_item_id',
        'shopee_model_id',
        'shopee_attributes',
        'wholesale_price',
        'barcode',
        'fda_registration_number',
        'cosmetic_declaration_number',
        'weight_grams',
        'length_cm',
        'width_cm',
        'height_cm',
        'stock_quantity',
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

    protected $casts = [
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'tags' => 'array',
        'highlights' => 'array',
        'usage_items' => 'array',
        'storage_instructions' => 'array',
        'shopee_attributes' => 'array',
    ];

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

    public function inStock(): bool
    {
        return $this->stock_quantity > 0;
    }
}
