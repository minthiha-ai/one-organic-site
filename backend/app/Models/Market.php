<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/**
 * A shop: it decides prices, currency, stock and cart. The language only
 * decides the words.
 */
class Market extends Model
{
    public const DEFAULT_CODE = 'th';

    /** Every language a market can offer; English is the fallback. */
    public const LOCALES = [
        'en' => 'English',
        'th' => 'Thai',
        'zh-Hant' => 'Chinese (Traditional)',
        'zh-Hans' => 'Chinese (Simplified)',
    ];

    protected $fillable = [
        'code',
        'name',
        'currency',
        'timezone',
        'default_locale',
        'enabled_locales',
        'is_active',
        'membership_enabled',
        'partners_enabled',
        'seller_name',
        'seller_address',
        'seller_registration_no',
        'contact_email',
        'contact_whatsapp',
    ];

    protected $casts = [
        'enabled_locales' => 'array',
        'is_active' => 'boolean',
        'membership_enabled' => 'boolean',
        'partners_enabled' => 'boolean',
    ];

    public static function default(): self
    {
        return static::where('code', self::DEFAULT_CODE)->firstOrFail();
    }

    /** The market this API request is about; Thailand unless a route says otherwise. */
    public static function forRequest(Request $request): self
    {
        if (! $request->attributes->has('market')) {
            $request->attributes->set('market', static::default());
        }

        return $request->attributes->get('market');
    }

    public function marketVariants(): HasMany
    {
        return $this->hasMany(MarketVariant::class);
    }
}
