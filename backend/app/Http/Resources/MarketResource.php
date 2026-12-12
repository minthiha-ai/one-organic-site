<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'default_locale' => $this->default_locale,
            'locales' => $this->enabled_locales,
        ];
    }
}
