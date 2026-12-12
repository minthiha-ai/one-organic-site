<?php

namespace App\Http\Resources\Concerns;

use Illuminate\Http\Request;

trait TranslatesText
{
    /**
     * On market routes: {locale: value} for the market's languages, holding
     * only what has been translated (the storefront falls back to `en`).
     * On the old routes: the English value.
     */
    protected function text(Request $request, string $field): mixed
    {
        $locales = $request->attributes->get('translations');

        return $locales === null
            ? $this->resource->{$field}
            : (object) $this->resource->getTranslations($field, $locales);
    }
}
