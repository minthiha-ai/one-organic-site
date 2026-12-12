<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Concerns\SavesEveryLanguage;
use App\Filament\Resources\ProductResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\Translatable;

class CreateProduct extends CreateRecord
{
    use SavesEveryLanguage, Translatable {
        SavesEveryLanguage::handleRecordCreation insteadof Translatable;
    }

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\LocaleSwitcher::make(),
        ];
    }
}
