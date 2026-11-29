<?php

namespace App\Filament\Support;

use App\Support\Slug;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

final class NameAndSlug
{
    /**
     * @return array<int, TextInput>
     */
    public static function components(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(255)
                ->live(onBlur: true)
                ->afterStateUpdated(function (Get $get, Set $set, ?string $old, ?string $state): void {
                    $set('slug', Slug::synchronize($get('slug'), $old, $state));
                }),
            TextInput::make('slug')
                ->required()
                ->maxLength(255)
                ->regex('/^[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*$/u')
                ->unique(ignoreRecord: true)
                ->mutateStateForValidationUsing(function (Get $get, mixed $state): string {
                    return Slug::prepare(is_string($state) ? $state : null, $get('name'));
                })
                ->helperText('Filled from the name when you leave that field. You can edit it.'),
        ];
    }
}
