<?php

// Paywarr Admin Theme: preserve upstream actions and permission gates.

namespace App\Admin\Resources\ExtensionResource\Pages;

use App\Admin\Support\PaywarrCatalog;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Tables\Filters\TernaryFilter;
use App\Admin\Resources\ExtensionResource;
use Filament\Resources\Pages\ListRecords;

class ListExtensions extends ListRecords
{
    protected static string $resource = ExtensionResource::class;

    public function table(Table $table): Table
    {
        $da = app()->getLocale() === 'da';
        $module = fn ($record) => PaywarrCatalog::module((string) $record->extension, $da);
        $table->getColumn('name')->weight('bold')->wrap()
            ->formatStateUsing(fn ($state, $record) => $module($record)[0] ?? $state)
            ->description(fn ($record) => $module($record)[1] ?? $record->extension);
        $table->getColumn('type')->badge()->color('gray')
            ->formatStateUsing(fn ($state, $record) => $module($record) ? 'Paywarr' : $state);

        // Replace the icon with readable state, keeping the stored field sortable.
        return $table->recordClasses('wa-catalog-row')
            ->searchPlaceholder($da ? 'Søg efter navn eller type' : 'Search by name or type')
            ->pushFilters([
                TernaryFilter::make('enabled')->label('Status')
                    ->placeholder($da ? 'Alle' : 'All')
                    ->trueLabel($da ? 'Aktiveret' : 'Enabled')
                    ->falseLabel($da ? 'Deaktiveret' : 'Disabled'),
            ])
            ->pushColumns([
                TextColumn::make('enabled')->label('Status')->sortable()->badge()
                    ->formatStateUsing(fn ($state) => $state ? ($da ? 'Aktiveret' : 'Enabled') : ($da ? 'Deaktiveret' : 'Disabled'))
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ]);
    }
}
