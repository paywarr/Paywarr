<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Classes\FilamentInput;
use App\Exceptions\DisplayException;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Exceptions\Halt;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Connection;
use Paymenter\Extensions\Servers\Paywarr\Connections;

/** What is missing is added where it is missed: a panel beside the page, and what is filled in there stays. */
final class Quick
{
    /** @param Closure $then given the new connection's ID and Filament's $set */
    public static function connection(string $type, Closure $then): Action
    {
        $about = Connections::types()[$type];
        $fields = array_intersect_key(Connections::fields($type), array_flip($about['start']));

        return Action::make('add-' . $type)->label(__('Connect :name', ['name' => __($about['name'])]))->icon('ri-add-line')->slideOver()->modalWidth('lg')->visible(fn () => Connection::canAccess())
            ->modalHeading(__('Connect :name', ['name' => __($about['name'])]))->modalDescription(__($about['about']))->modalSubmitActionLabel(__('Test and save'))
            ->schema([TextInput::make('name')->label('Name')->required()->maxLength(60)->default(__($about['name'])),
                ...array_map(fn (string $key, array $field) => FilamentInput::convert(['name' => $key, 'required' => true] + $field), array_keys($fields), $fields)])
            ->action(function (array $data, Set $set) use ($type, $then): void {
                abort_unless(Connection::canAccess(), 403);
                $values = array_diff_key($data, ['name' => 1]);
                $answer = Connections::test($type, $values);
                if (!$answer['ok']) {
                    Notification::make()->danger()->title(__($answer['text'], $answer['with']))->send();
                    throw new Halt();
                }
                try {
                    $id = Connections::save($type, null, ['name' => $data['name'], 'on' => true, 'values' => $values]);
                } catch (DisplayException $e) {
                    Notification::make()->danger()->title(__($e->getMessage()))->send();
                    throw new Halt();
                }
                Connections::remember($id, $answer);
                $then($id, $set);
                Notification::make()->success()->title(__(':name is on', ['name' => $data['name']]))->send();
            });
    }
}
