<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Concerns\ReportsCatalogValidation;
use App\Filament\Resources\CategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCategory extends EditRecord
{
    use ReportsCatalogValidation;

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
