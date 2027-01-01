<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\ServerResource;
use App\Classes\FilamentInput;
use App\Exceptions\DisplayException;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Exceptions\Halt;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Connection;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\MediaServers;

/** What is missing is added where it is missed: a panel beside the page, and what is filled in there stays. */
final class Quick
{
    /** A media server beside the page. @param Closure $then given the new server */
    public static function server(Closure $then): Action
    {
        $settings = fn (array $data) => array_intersect_key($data, array_flip(['connection_type', 'host', 'public_url', 'api_key']));

        return Action::make('add-server')->label(__('Connect a media server'))->icon('ri-add-line')->slideOver()->modalWidth('lg')->visible(fn () => ServerResource::canCreate())
            ->modalHeading(__('Connect a media server'))->modalDescription(__('The address and the key are enough to go on. Its limits and usual libraries can be set on its own page later.'))->modalSubmitActionLabel(__('Test and save'))
            ->schema([Radio::make('connection_type')->label('Type of media server')->options(MediaServers::TYPES)->required()->live()->extraAttributes(['class' => 'c-cards']),
                TextInput::make('name')->label('Name')->required()->maxLength(255)->helperText('Shown to staff, and to customers who have more than one server.'),
                Group::make()->visible(fn (Get $get) => filled($get('connection_type')))->schema(function (Get $get): array {
                    $fields = MediaServers::fields(['connection_type' => (string) $get('connection_type')]);

                    return array_map(fn (string $key) => FilamentInput::convert(['name' => $key] + $fields[$key]), array_intersect(['host', 'public_url', 'api_key'], array_keys($fields)));
                })])
            ->action(function (array $data) use ($settings, $then): void {
                abort_unless(ServerResource::canCreate(), 403);
                $found = MediaServers::look($settings($data));
                if (!$found['ok']) {
                    Notification::make()->danger()->title(__($found['text'], $found['with']))->send();
                    throw new Halt();
                }
                $server = MediaServers::create($data['name'], $settings($data));
                Connections::remember('server:' . $server->id, ['at' => time(), 'ok' => true, 'text' => $found['text'], 'with' => $found['with']]);
                $then($server);
                Notification::make()->success()->title(__(':name is on', ['name' => $server->name]))->send();
            });
    }

    /** @param Closure $then given the new connection's ID and Filament's $set */
    public static function connection(string $type, Closure $then): Action
    {
        $about = Connections::types()[$type];
        $fields = array_intersect_key(Connections::fields($type), array_flip($about['start']));

        return Action::make('add-' . $type)->label(__('Connect :name', ['name' => __($about['name'])]))->icon('ri-add-line')->slideOver()->modalWidth('lg')->visible(fn () => Connection::canAccess())
            ->modalHeading(__('Connect :name', ['name' => __($about['name'])]))->modalDescription(__($about['about']))->modalSubmitActionLabel(__('Test and save'))
            ->schema([TextInput::make('name')->label('Name')->required()->maxLength(60)->default(__($about['name'])),
                ...array_map(fn (string $key, array $field) => FilamentInput::convert(['name' => $key, 'required' => in_array($key, $about['needs'], true)] + $field), array_keys($fields), $fields)])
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
