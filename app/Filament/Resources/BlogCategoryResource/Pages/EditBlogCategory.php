<?php

namespace App\Filament\Resources\BlogCategoryResource\Pages;

use App\Filament\Concerns\ReportsCatalogValidation;
use App\Filament\Resources\BlogCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBlogCategory extends EditRecord
{
    use ReportsCatalogValidation;

    protected static string $resource = BlogCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
