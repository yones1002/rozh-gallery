<?php

namespace App\Filament\Resources\TagResource\Pages;

use App\Filament\Concerns\ReportsCatalogValidation;
use App\Filament\Resources\TagResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTag extends CreateRecord
{
    use ReportsCatalogValidation;

    protected static string $resource = TagResource::class;
}
