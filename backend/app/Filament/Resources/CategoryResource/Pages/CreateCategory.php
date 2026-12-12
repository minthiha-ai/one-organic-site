<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Concerns\SavesEveryLanguage;
use App\Filament\Resources\CategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\Translatable;

class CreateCategory extends CreateRecord
{
    use SavesEveryLanguage, Translatable {
        SavesEveryLanguage::handleRecordCreation insteadof Translatable;
    }

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\LocaleSwitcher::make(),
        ];
    }
}
