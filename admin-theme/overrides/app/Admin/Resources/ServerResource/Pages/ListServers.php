<?php

// Paywarr Admin Theme: preserve upstream actions and permission gates.

namespace App\Admin\Resources\ServerResource\Pages;

use App\Admin\Support\PaywarrCatalog;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use App\Admin\Resources\ServerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListServers extends ListRecords
{
    protected static string $resource = ServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function table(Table $table): Table
    {
        $da = app()->getLocale() === 'da';
        // Never load the API key or the actual endpoint into the list.
        $table->modifyQueryUsing(fn ($query) => $query
            ->with(['settings' => fn ($q) => $q->whereIn('key', ['connection_type', 'backend', 'media_type'])])
            ->withExists([
                'settings as has_address' => fn ($q) => $q->where('key', 'host')->whereNotNull('value')->where('value', '!=', ''),
                'settings as has_key' => fn ($q) => $q->where('key', 'api_key')->whereNotNull('value')->where('value', '!=', ''),
            ]));
        $provider = fn ($record) => PaywarrCatalog::provider((string) $record->extension, $record->settings->pluck('value', 'key')->all());
        $table->getColumn('name')->weight('bold')->wrap()->sortable()
            ->description(fn ($record) => ($provider($record) ?? ($da ? 'Vælg forbindelse' : 'Choose connection')) . ' · #' . $record->id);

        return $table->recordClasses('wa-catalog-row wa-server-row')->pushColumns([
            TextColumn::make('setup')->label($da ? 'Opsætning' : 'Setup')->badge()
                ->state(function ($record) use ($da, $provider) {
                    if (!$record->enabled) {
                        return $da ? 'Deaktiveret' : 'Disabled';
                    }
                    if ($record->extension !== 'Paywarr') {
                        return $da ? 'Aktiveret' : 'Enabled';
                    }

                    return $provider($record) && $record->has_address && $record->has_key
                        ? ($da ? 'Ikke testet' : 'Not tested')
                        : ($da ? 'Kræver opsætning' : 'Setup needed');
                })
                ->color(fn ($state) => in_array($state, ['Setup needed', 'Kræver opsætning'], true) ? 'warning' : 'gray'),
        ])->emptyStateHeading($da ? 'Ingen servere fundet' : 'No servers found');
    }
}
