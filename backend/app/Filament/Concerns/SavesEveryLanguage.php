<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Replaces the translatable plugin's save on create and edit pages. The plugin
 * re-validates each other language's text against the whole form and, when
 * that fails, drops that language's edits without saying anything.
 */
trait SavesEveryLanguage
{
    protected function handleRecordCreation(array $data): Model
    {
        return $this->saveEveryLanguage(app(static::getModel()), $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->saveEveryLanguage($record, $data);
    }

    private function saveEveryLanguage(Model $record, array $data): Model
    {
        $translatable = static::getResource()::getTranslatableAttributes();

        $record->fill(Arr::except($data, $translatable));

        // The language on screen, then the ones switched away from.
        foreach ([$this->activeLocale => $data] + $this->otherLocaleData as $locale => $values) {
            foreach (Arr::only($values, $translatable) as $key => $value) {
                $record->setTranslation($key, $locale, $value);
            }
        }

        // English is what every other language falls back to.
        if (blank($record->getTranslation('name', 'en', false))) {
            throw ValidationException::withMessages(['data.name' => 'The English name is required.']);
        }

        $record->save();

        return $record;
    }
}
