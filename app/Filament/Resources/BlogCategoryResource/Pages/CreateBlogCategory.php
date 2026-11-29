<?php

namespace App\Filament\Resources\BlogCategoryResource\Pages;

use App\Filament\Concerns\ReportsCatalogValidation;
use App\Filament\Resources\BlogCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBlogCategory extends CreateRecord
{
    use ReportsCatalogValidation;

    protected static string $resource = BlogCategoryResource::class;
}
