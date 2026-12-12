<?php

namespace App\Models;

use App\Models\Concerns\HasStorefrontPhotos;
use App\Models\Concerns\HasTranslatedText;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Product extends Model implements HasMedia
{
    use HasFactory, HasStorefrontPhotos, HasTranslatedText, InteractsWithMedia;

    /** Text held per language; reading falls back to English. */
    public array $translatable = ['name', 'script_eyebrow', 'tagline', 'description'];

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'script_eyebrow',
        'tagline',
        'description',
        'brand',
        'country_of_origin',
        'shopee_url',
        'shopee_category_id',
        'shopee_category_path',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Photos shared by every size of the product — the Shopee listing photos
     * when one listing covers the whole product (oil, syrup). Products with
     * a listing per variant (the soaps) keep theirs on each variant instead.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('gallery');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addStorefrontConversions(['gallery'], withStrip: true);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    /**
     * The variant to show on catalog/listing views: the flagged default,
     * falling back to the first variant by sort order if none is flagged.
     *
     * Deliberately searches the already-loaded `variants` collection rather
     * than the separate `defaultVariant` relation — callers always eager
     * load `variants` (and `variants.media`, for image_url), so this stays
     * a free in-memory lookup instead of an extra N+1 query per product.
     */
    public function displayVariant(): ?ProductVariant
    {
        return $this->variants->firstWhere('is_default', true) ?? $this->variants->first();
    }
}
