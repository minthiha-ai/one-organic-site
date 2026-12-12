<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One variant's price and stock in one market. */
class MarketVariant extends Model
{
    protected $table = 'market_variant';

    protected $fillable = [
        'market_id',
        'product_variant_id',
        'price',
        'compare_at_price',
        'wholesale_price',
        'stock_quantity',
        'is_available',
        'price_is_placeholder',
    ];

    protected $attributes = [
        'stock_quantity' => 0,
        'is_available' => false,
        'price_is_placeholder' => false,
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'stock_quantity' => 'integer',
        'is_available' => 'boolean',
        'price_is_placeholder' => 'boolean',
    ];

    protected static function booted(): void
    {
        // A price someone actually entered is no longer a placeholder.
        static::updating(function (MarketVariant $row) {
            if ($row->isDirty('price') && $row->price !== null) {
                $row->price_is_placeholder = false;
            }
        });
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function isListed(): bool
    {
        return $this->is_available && $this->price !== null;
    }

    public function inStock(): bool
    {
        return $this->stock_quantity > 0;
    }

    /** Rows that can be shown and sold. */
    public function scopeListed($query)
    {
        return $query->where('is_available', true)->whereNotNull('price');
    }
}
