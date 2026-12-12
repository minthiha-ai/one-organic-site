<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Concerns\SavesEveryLanguage;
use App\Filament\Resources\CategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\EditRecord\Concerns\Translatable;

class EditCategory extends EditRecord
{
    use SavesEveryLanguage, Translatable {
        SavesEveryLanguage::handleRecordUpdate insteadof Translatable;
    }

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\LocaleSwitcher::make(),
            Actions\DeleteAction::make(),
        ];
    }
}
