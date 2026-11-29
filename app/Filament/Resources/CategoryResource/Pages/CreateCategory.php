<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Concerns\ReportsCatalogValidation;
use App\Filament\Resources\CategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    use ReportsCatalogValidation;

    protected static string $resource = CategoryResource::class;
}
