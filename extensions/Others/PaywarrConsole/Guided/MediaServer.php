<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Classes\FilamentInput;
use App\Helpers\ExtensionHelper;
use App\Models\Server;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Support\Exceptions\Halt;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Connection;
use Paymenter\Extensions\Others\PaywarrConsole\Modes;
use Paymenter\Extensions\Others\PaywarrConsole\Quick;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\MediaServers;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/**
 * The steps of a media server, on Paymenter's own create and edit page. Only what the chosen type can do is asked for:
 * the fields come from Paywarr's own settings for that connection, and the choices from the server's answer.
 */
trait MediaServer
{
    use Modes;

    /** What the last test found: the answer without the lists below. */
    #[Locked]
    public ?array $answer = null;

    /** @var array<string, string> */
    #[Locked]
    public array $libraries = [];

    /** @var array<string, array> the product settings this server can suggest */
    #[Locked]
    public array $offers = [];

    /** @var list<int> */
    #[Locked]
    public array $behind = [];

    /** Set up although it does not answer yet. */
    public bool $anyway = false;

    public function hasMore(): bool
    {
        return $this->isMedia();
    }

    protected function isMedia(): bool
    {
        return class_exists(MediaServers::class) && ($this->data['extension'] ?? null) === 'Paywarr';
    }

    private function kind(): string
    {
        return class_exists(Paywarr::class) ? Paywarr::serverType($this->connection()) : '';
    }

    /** The connection as typed; what the page does not show comes from the saved server. */
    private function connection(): array
    {
        $record = $this->getRecord();
        $typed = array_filter((array) ($this->data['settings'] ?? []), fn ($value) => filled($value));

        return $record instanceof Server ? $typed + ExtensionHelper::settingsToArray($record->settings) : $typed;
    }

    /** @return array<string, array> label => icon, what it settles, columns, fields and what a step must pass */
    protected function mediaSteps(): array
    {
        $new = !$this->getRecord() instanceof Server;
        $kind = $this->kind();
        $name = MediaServers::TYPES[$kind] ?? '';
        $fields = MediaServers::fields($this->connection());
        $input = function (string $key) use ($fields, $new): ?Component {
            if (!isset($fields[$key])) {
                return null;
            }
            $field = FilamentInput::convert(['name' => "settings.$key"] + $fields[$key]);
            if ($key === 'api_key' && $field instanceof TextInput) {
                $field->autocomplete('new-password')->required($new);
                if (!$new) {
                    $field->placeholder(__('Saved. Leave empty to keep it.'));
                }
            }

            return $field;
        };
        /** @var view-string $answer Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $answer = 'paywarr-console::parts.answer';
        $about = ['jellyfin' => 'Paywarr makes the accounts, and customers choose their own password.', 'plex' => 'Customers use their own Plex account and accept an invitation.', 'emby' => 'Paywarr makes the accounts, and customers choose their own password.', 'silo' => 'Customers sign up on Silo with an invitation from Paywarr.'];
        $type = Radio::make('settings.connection_type')->label($new ? 'What do customers watch on?' : 'Type of media server')->options(MediaServers::TYPES)->descriptions(array_map(fn (string $words) => __($words), $about))->required()->live()
            ->extraAttributes(['class' => 'c-cards'])->columnSpanFull()->afterStateUpdated(fn () => $this->forgetAnswer());

        return array_filter([
            'Type' => ['ri-server-line', 'What customers watch on', 1, $new ? [$type, Hidden::make('extension')->default('Paywarr')] : []],
            'Connection' => ['ri-plug-2-line', 'The address and the key', ['md' => 2], array_values(array_filter([
                TextInput::make('name')->label('Name')->required()->maxLength(255)->columnSpanFull()->helperText('Shown to staff, and to customers who have more than one server.'),
                $new ? null : ($this->advanced() ? $type : Hidden::make('settings.connection_type')),
                $input('host'), $input('public_url'), $input('api_key'), $new ? View::make($answer)->columnSpanFull() : null,
            ])), $new ? fn () => $this->mustAnswer() : null],
            'Libraries' => ['ri-film-line', 'What new products give access to', 1, $this->offers === [] ? $this->waiting() : $this->suggest(['library_ids', 'silo_access_group_id'])],
            'Accounts' => ['ri-user-add-line', 'Invitations and people who share', ['md' => 2], $this->suggest(['link_lifetime', 'extra_users_max', 'extra_users_share_streams', ...($this->advanced() ? ['login_url'] : [])])],
            'Limits' => ['ri-speed-up-line', 'How many customers, and how much at once', ['md' => 2], [...$this->room(), ...$this->suggest(['max_streams'])]],
            'Requests' => ['ri-movie-2-line', 'Where customers ask for new titles', ['md' => 2], [...array_filter([$this->seerr($input('requests_seerr_instance'))]), ...$this->suggest(['seerr_included', ...($this->advanced() || !empty($this->data['defaults']['direct_arr_requests']) ? ['direct_arr_requests'] : []), 'requests_radarr', 'requests_sonarr'])]],
            'Products' => ['ri-price-tag-3-line', 'What you sell from it', 1, $new ? $this->takes() : []],
        ], fn (array $step) => $step[3] !== []);
    }

    /** @return list<Component> */
    private function waiting(): array
    {
        return [Text::make(fn () => $this->answer === null || $this->answer['ok'] ? __('Asking the server for its libraries…') : __('The libraries show here once the server answers.'))];
    }

    /** Fields for what products on this server start with. @return list<Component> */
    private function suggest(array $names): array
    {
        $fields = [];
        foreach (array_intersect_key(array_replace(array_flip($names), $this->offers), array_flip($names)) as $name => $offer) {
            if (!is_array($offer)) {
                continue;
            }
            if ($name === 'library_ids' && $this->libraries !== []) {
                $fields[] = CheckboxList::make('defaults.library_ids')->label('Libraries')->options($this->libraries)->columns(['md' => 2])->bulkToggleable()->dehydrated(false)
                    ->helperText('New products start with these. None chosen: customers get every library. A product can still have its own.');

                continue;
            }
            $field = FilamentInput::convert(['name' => "defaults.$name", 'required' => false] + $offer);
            if ($words = $this->help($name)) {
                $field->helperText($words);
            }
            $fields[] = $field->dehydrated(false);
        }

        return $fields;
    }

    /** Paywarr's own words for every kind of server at once, said for this one. */
    private function help(string $setting): ?string
    {
        $silo = $this->kind() === 'silo';

        return match ($setting) {
            'max_streams' => $silo ? 'Silo stops what goes over the limit. Empty: no limit.' : 'Empty: no limit. Tracearr or Tautulli has to be connected to count the streams.',
            'extra_users_max' => 'More users on one subscription, sold with a Custom Option. Empty: none.',
            'extra_users_share_streams' => 'On: everyone on a subscription shares the limit. Off: each user has it.',
            'link_lifetime' => 'How long a customer has to use the invitation.',
            'seerr_included' => $silo ? 'Every customer may ask for new titles in Silo. Off: sell it with a Custom Option.' : 'Every customer may ask for new titles. Off: sell it with a Custom Option.',
            'direct_arr_requests' => 'Send requests straight to Sonarr and Radarr, without Seerr.',
            default => null,
        };
    }

    /** @return list<Component> */
    private function room(): array
    {
        $many = count($this->behind) > 1;

        return array_map(fn (int $id) => TextInput::make("room.$id")->label($many ? __('Customers at most on server :id', ['id' => $id]) : 'Customers at most')->integer()->minValue(0)->maxValue(100000)->dehydrated(false)
            ->placeholder('No limit')->helperText('When it is full, its products show as sold out and new customers can join the waiting list. 0 takes no new customers.'), $this->behind);
    }

    private function seerr(?Component $field): ?Component
    {
        if (!$field instanceof Select || !Connection::canAccess()) {
            return $field;
        }

        return $field->placeholder(__('The default Seerr'))->options(fn () => array_filter(array_column(array_map(fn (array $c) => ['n' => (string) $c['n'], 'name' => $c['name']], Connections::working('seerr')), 'name', 'n')))
            ->label('Seerr')->helperText('Customers on this server send their requests here.')->live()
            ->hintAction(Quick::connection('seerr', fn (string $id, callable $set) => $set('settings.requests_seerr_instance', explode(':', $id)[1])));
    }

    /** @return list<Component> */
    private function takes(): array
    {
        $free = MediaServers::free();

        return [$free === [] ? Text::make(__('There is no product waiting for a server. You can create one for this server as the next thing.')) : CheckboxList::make('takes')->label('Products it should deliver')->options($free)->columns(['md' => 2])->dehydrated(false)
            ->helperText('Products nothing delivers yet, and nobody has bought. They get the libraries and limits you chose. You can also create a product for this server afterwards.')];
    }

    private function forgetAnswer(): void
    {
        [$this->answer, $this->libraries, $this->offers, $this->behind, $this->anyway] = [null, [], [], [], false];
        $this->data['defaults'] = [];
        $this->cacheSchema('form', null);
    }

    /** Asks the server with what is typed now. Nothing is saved. */
    public function ask(): void
    {
        $found = MediaServers::look($this->connection());
        [$this->libraries, $this->offers, $this->behind] = [$found['libraries'], $found['offers'], $found['servers']];
        $this->answer = ['at' => time(), 'ok' => $found['ok'], 'text' => $found['text'], 'with' => $found['with']];
        $this->anyway = false;
        foreach ($this->offers as $name => $offer) {
            $this->data['defaults'][$name] ??= $offer['default'] ?? (!empty($offer['multiple']) ? [] : null);
        }
        $record = $this->getRecord();
        foreach ($this->behind as $id) {
            if (!isset($this->data['room'][$id])) {
                $this->data['room'][$id] = $record instanceof Server ? (Paywarr::capacityLimits()[(new Paywarr(Paywarr::serverSettings($record)))->backendKey() . '|' . $id] ?? null) : null;
            }
        }
        $this->cacheSchema('form', null);
    }

    private function mustAnswer(): void
    {
        if ($this->anyway) {
            return;
        }
        $this->ask();
        if (!$this->answer['ok']) {
            throw new Halt();
        }
    }

    /** What belongs to the server and not to Paymenter's own fields. */
    private function keepRest(Server $server): void
    {
        if ($this->offers !== []) {
            MediaServers::keepDefaults($server, array_intersect_key((array) ($this->data['defaults'] ?? []), $this->offers));
        }
        foreach ($this->behind as $id) {
            $most = $this->data['room'][$id] ?? null;
            MediaServers::limit(Paywarr::serverSettings($server), $id, is_numeric($most) ? (int) $most : null);
        }
        if ($this->answer !== null) {
            Connections::remember('server:' . $server->id, $this->answer);
        }
        \Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory::forget();
    }
}
