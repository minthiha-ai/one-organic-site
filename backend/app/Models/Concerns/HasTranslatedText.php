<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Spatie\Translatable\HasTranslations;

/**
 * spatie/laravel-translatable, with two rules added for how the admin edits:
 * an empty value means "not translated" (so the English fallback applies),
 * and clearing a list in one language never wipes the other languages.
 */
trait HasTranslatedText
{
    use HasTranslations {
        getTranslation as protected spatieGetTranslation;
        setTranslation as protected spatieSetTranslation;
        setAttribute as protected spatieSetAttribute;
    }

    public function getTranslation(string $key, string $locale, bool $useFallbackLocale = true): mixed
    {
        $value = $this->spatieGetTranslation($key, $locale, $useFallbackLocale);

        return $value === '' ? null : $value;
    }

    public function setTranslation(string $key, string $locale, $value): self
    {
        return $this->spatieSetTranslation($key, $locale, $value === '' || $value === [] ? null : $value);
    }

    public function setAttribute($key, $value)
    {
        // The package reads [] as "replace all translations with nothing".
        if ($value === [] && $this->isTranslatableAttribute($key)) {
            return $this->setTranslation($key, $this->getLocale(), null);
        }

        return $this->spatieSetAttribute($key, $value);
    }

    /** Case-insensitive match against one language's text (MySQL compares JSON case-sensitively). */
    public function scopeWhereTranslationLike(Builder $query, string $column, string $search, string $locale = 'en'): void
    {
        $expression = $query->getQuery()->getGrammar()->wrap("{$column}->{$locale}");

        $query->whereRaw("lower({$expression}) like ?", ['%'.mb_strtolower($search).'%']);
    }
}
