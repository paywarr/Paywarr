<?php

// Paywarr Admin Theme: preserve omitted settings and check destructive actions.

namespace App\Admin\Resources\ServerResource\Pages;

use App\Admin\Resources\ServerResource;
use App\Admin\Support\PaywarrCatalog;
use App\Helpers\ExtensionHelper;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditServer extends EditRecord
{
    protected static string $resource = ServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Model $record) {
                    abort_unless(ServerResource::canDelete($record), 403);
                    $products = \App\Models\Product::where('server_id', $record->id)->pluck('name');
                    if ($products->isNotEmpty()) {
                        \Filament\Notifications\Notification::make()->warning()
                            ->title(app()->getLocale() === 'da' ? 'Flyt først de tilknyttede produkter.' : 'Move linked products to another server first.')
                            ->body(e($products->take(10)->implode(', ') . ($products->count() > 10 ? ' …' : '')))
                            ->send();
                        $action->halt();
                    }
                    ExtensionHelper::call($record, 'disabled', [$record], mayFail: true);
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach ($this->record->settings as $setting) {
            $data['settings'][$setting->key] = $setting->value;
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update(Arr::except($data, ['settings']));

        if (!isset($data['settings'])) {
            return $record;
        }

        $config = ExtensionHelper::getConfig($record->type, $record->extension);

        foreach ($config as $option) {
            if (!PaywarrCatalog::writeSetting($record->extension, $data['settings'], $option['name'])) {
                continue;
            }
            $record->settings()->updateOrCreate([
                'key' => $option['name'],
                'settingable_id' => $record->id,
                'settingable_type' => $record->getMorphClass(),
            ], [
                'type' => $option['database_type'] ?? 'string',
                'value' => isset($data['settings'][$option['name']]) ? (is_array($data['settings'][$option['name']]) ? json_encode($data['settings'][$option['name']]) : $data['settings'][$option['name']]) : null,
                'encrypted' => $option['encrypted'] ?? false,
            ]);
        }

        ExtensionHelper::call($record, 'updated', [$record], mayFail: true);

        // Maybe the extension changed the record, so we need to refresh it
        return $record->refresh();
    }
}
