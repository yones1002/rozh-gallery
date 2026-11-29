<?php

namespace App\Filament\Resources\TagResource\Pages;

use App\Filament\Concerns\ReportsCatalogValidation;
use App\Filament\Resources\TagResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTag extends EditRecord
{
    use ReportsCatalogValidation;

    protected static string $resource = TagResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
