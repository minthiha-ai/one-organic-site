<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Concerns\SavesEveryLanguage;
use App\Filament\Resources\ProductResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\EditRecord\Concerns\Translatable;

class EditProduct extends EditRecord
{
    use SavesEveryLanguage, Translatable {
        SavesEveryLanguage::handleRecordUpdate insteadof Translatable;
    }

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\LocaleSwitcher::make(),
            Actions\DeleteAction::make(),
        ];
    }
}
