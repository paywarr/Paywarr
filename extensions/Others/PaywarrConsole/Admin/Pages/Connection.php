<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\ProductResource;
use App\Admin\Resources\ServerResource;
use App\Classes\FilamentInput;
use App\Exceptions\DisplayException;
use App\Models\Product;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Directory;
use Paymenter\Extensions\Others\PaywarrConsole\Drafts;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\Modes;
use Paymenter\Extensions\Others\PaywarrConsole\Steps;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrSettings;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/**
 * One connection of the Integration Center: set up step by step, and changed afterwards. What a service asks for, how it is
 * tested and what it can be given to comes from Paywarr's Connections, so another extension's service gets the same page.
 *
 * @property-read Schema $form
 */
class Connection extends Page
{
    use Drafts;
    use InConsole;
    use Modes;
    use Steps;

    protected static ?string $slug = 'integrations/{connection}';

    protected string $view = 'paywarr-console::connection';

    #[Locked]
    public string $type = '';

    /** The connection's ID once it is saved ("sonarr:2"). */
    #[Locked]
    public ?string $saved = null;

    /** @var array<string, mixed> */
    public array $data = [];

    /** What the last test found: the answer, and values to choose from. */
    #[Locked]
    public ?array $answer = null;

    /** @var array<string, array<string, string>> */
    #[Locked]
    public array $options = [];

    /** Set up although it does not answer yet. */
    public bool $anyway = false;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return class_exists(PaywarrSettings::class) && PaywarrSettings::canAccess();
    }

    public function mount(string $connection = ''): void
    {
        [$this->type, $n] = preg_match('/^(.+)-(\d+)$/', $connection, $m) ? [$m[1], $m[2]] : [$connection, null];
        $about = Connections::types()[$this->type] ?? abort(404);
        $has = Connections::all($this->type);
        if ($n !== null) {
            abort_unless(isset($has["$this->type:$n"]), 404);
            $this->saved = "$this->type:$n";
        } elseif ($has !== [] && (!$about['several'] || !request()->boolean('new'))) {
            // The service's address without a number: the one that is used, or the first there is.
            $this->saved = (string) (array_key_first(Connections::working($this->type)) ?? array_key_first($has));
        }
        $this->start();
        if ($this->saved === null && ($draft = static::drafts($this->draftOf())[0] ?? null)) {
            $this->takeUpDraft($draft['id']);
        }
    }

    public function startOver(): void
    {
        $this->dropDraft((string) $this->draft);
        $this->start();
        $this->cacheSchema('form', null);
    }

    protected function draftOf(): string
    {
        return "connection:$this->type";
    }

    protected function mayKeep(): bool
    {
        return static::canAccess() && $this->saved === null;
    }

    protected function draftWhere(): string
    {
        return 'Only you can see it. Keys and passwords are not kept.';
    }

    protected function withoutSecrets(array $data): array
    {
        $data['values'] = array_filter((array) ($data['values'] ?? []), fn (string $key) => !Connections::secret($this->type, $key), ARRAY_FILTER_USE_KEY);

        return $data;
    }

    private function start(): void
    {
        $connection = $this->saved === null ? null : Connections::find($this->saved);
        $values = [];
        foreach (Connections::fields($this->type) as $key => $field) {
            // A saved secret never goes to the browser; left empty, it is kept.
            $values[$key] = Connections::secret($this->type, $key) ? null : ($connection['values'][$key] ?? $field['default'] ?? null);
        }
        $uses = $this->saved === null ? [] : Connections::uses($this->saved);
        $this->data = ['name' => $connection['name'] ?? $this->suggested(), 'values' => $values, 'default' => $connection !== null && Connections::isDefault($connection),
            'server' => $this->ids($uses, 'server'), 'product' => $this->ids($uses, 'product'), 'rules' => array_intersect_key(PaywarrSettings::ruleValues(), self::rules($this->type))];
        $this->form->fill($this->data);
        $this->answer = $this->saved === null ? null : Connections::fresh($this->saved);
    }

    /** @return list<string> */
    private function ids(array $uses, string $kind): array
    {
        return array_values(array_map(fn (array $use) => (string) $use['id'], array_filter($uses, fn (array $use) => $use['kind'] === $kind)));
    }

    private function suggested(): string
    {
        $about = Connections::types()[$this->type];
        $names = array_map('mb_strtolower', array_column(Connections::all($this->type), 'name'));
        for ($n = 1, $name = $about['name']; in_array(mb_strtolower($name), $names, true); $name = $about['name'] . ' ' . $n) {
            $n++;
        }

        return $name;
    }

    public function form(Schema $schema): Schema
    {
        $steps = $this->steps();
        $schema = $schema->statePath('data')->columns(1);
        if ($this->saved !== null) {
            return $schema->components(array_map(fn (string $label, array $step) => Section::make(__($label))->description(__($step[1]))->icon($step[0])->columns(['md' => 2])->schema($step[2])->aside(), array_keys($steps), $steps));
        }
        /** @var view-string $answer Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $answer = 'paywarr-console::parts.answer';
        $wizard = [];
        foreach ($steps as $label => [$icon, $about, $fields]) {
            $first = $wizard === [];
            $wizard[$label] = [$icon, $about, ['md' => 2], $first ? [...$fields, View::make($answer)->columnSpanFull()] : $fields, $first ? fn () => $this->mustAnswer() : null];
        }

        return $schema->components([$this->wizard($wizard, 'Save and turn on', 'save')]);
    }

    /** @return array<string, array{0: string, 1: string, 2: list<Component>}> label => icon, what it settles, fields */
    private function steps(): array
    {
        $about = Connections::types()[$this->type];
        $fields = Connections::fields($this->type);
        $start = array_intersect_key($fields, array_flip($about['start']));
        $rest = array_diff_key($fields, $start);
        // What few shops need is asked for in Advanced, and always shown once it is filled in.
        $rest = array_filter($rest, fn (string $key) => $this->advanced() || !in_array($key, $about['more'], true) || filled($this->data['values'][$key] ?? null), ARRAY_FILTER_USE_KEY);
        $name = TextInput::make('name')->label('Name')->required()->maxLength(60)->columnSpanFull()
            ->helperText($about['several'] ? __('Only staff see it. Say what this one is for, such as ":name 4K".', ['name' => $about['name']]) : __('Only staff see it.'));

        return array_filter([
            'Connection' => ['ri-plug-2-line', 'The address and the key', [$name, ...$this->inputs($start)]],
            'Settings' => ['ri-equalizer-line', 'How it is used', $this->inputs($rest)],
            // Afterwards they are among all settings.
            'Rules' => ['ri-shield-user-line', 'Everything is off until you choose it', $this->saved !== null ? [] : array_map(fn (array $field) => FilamentInput::convert(['name' => 'rules.' . $field['name']] + $field), array_values(self::rules($this->type)))],
            'Where it is used' => ['ri-links-line', 'What belongs to this one', $this->places($about)],
        ], fn (array $step) => $step[2] !== []);
    }

    /** The shop's rules that come with a connection. @return array<string, array> */
    private static function rules(string $type): array
    {
        return array_filter(PaywarrSettings::ruleFields(), fn (string $name) => str_starts_with($name, "{$type}_"), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<Component> */
    private function inputs(array $fields): array
    {
        $inputs = [];
        foreach ($fields as $key => $field) {
            $found = $this->options[$key] ?? [];
            $now = (string) ($this->data['values'][$key] ?? '');
            if ($found !== []) {
                if ($now !== '' && !isset($found[$now])) {
                    $found[$now] = __('Saved now: :value', ['value' => $now]);
                }
                $field = ['type' => 'select', 'options' => array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => $label], array_keys($found), $found), 'description' => null] + $field;
            }
            $secret = Connections::secret($this->type, $key);
            $kept = $secret && $this->saved !== null && isset(Connections::find($this->saved)['values'][$key]);
            $input = FilamentInput::convert(['name' => "values.$key", 'required' => !$kept && in_array($key, Connections::types()[$this->type]['needs'], true)] + $field);
            if ($secret && $input instanceof TextInput) {
                // Browsers put the staff member's own password here otherwise.
                $input->autocomplete('new-password');
                if ($kept) {
                    $input->placeholder(__('Saved. Leave empty to keep it.'))->required(fn () => !isset($this->values()[$key]))->validationMessages(['required' => __(Connections::NEW_ADDRESS)]);
                }
            }
            $inputs[] = $input;
        }

        return $inputs;
    }

    /** @return list<Component> */
    private function places(array $about): array
    {
        $fields = [];
        $others = array_filter(Connections::all($this->type), fn (array $c) => $c['id'] !== $this->saved && $c['on']);
        if ($about['watch']) {
            $read = Connections::types()[Connections::watchKind()]['name'];
            if (Connections::working(Connections::watchKind()) !== [] && Connections::watchKind() !== $this->type) {
                $fields[] = Toggle::make('default')->label(__('Read what is watched from :name', ['name' => $about['name']]))->columnSpanFull()
                    ->helperText(__('Now it is read from :name. One kind is read at a time, or plays would count twice.', ['name' => $read]));
            }
        } elseif ($others !== []) {
            $fields[] = Toggle::make('default')->label('The default')->columnSpanFull()->disabled(fn () => $this->saved !== null && !empty($this->data['default']) && Connections::isDefault(Connections::find($this->saved)))
                ->helperText('Used wherever nothing else is chosen.');
        }
        $places = Connections::places($this->type);
        if (!empty($places['server']) && ServerResource::canViewAny()) {
            $fields[] = CheckboxList::make('server')->label('Media servers')->options($places['server'])->columnSpanFull()->columns(['md' => 2])
                ->disableOptionWhen(fn (string $value) => !ServerResource::canEdit(Server::findOrFail($value)))->helperText('The media servers this one is connected to. Their customers send requests here.');
        }
        if (!empty($places['product']) && $others !== [] && ProductResource::canViewAny()) {
            $fields[] = CheckboxList::make('product')->label('Products')->options($places['product'])->columnSpanFull()->columns(['md' => 2])
                ->disableOptionWhen(fn (string $value) => !ProductResource::canEdit(Product::findOrFail($value)))->helperText('Requests from these products go here. The others use the default.');
        }

        return $fields;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')]);
    }

    /** The values as typed; an empty secret is the saved one, as long as the address is. */
    private function values(): array
    {
        return Connections::filled($this->type, $this->saved === null ? [] : (Connections::find($this->saved)['values'] ?? []), $this->data['values'] ?? []);
    }

    /** Asks the service with what is typed now. Nothing is saved. */
    public function ask(): void
    {
        $values = $this->values();
        $lost = $this->saved !== null && array_diff_key(Connections::find($this->saved)['values'] ?? [], $values) !== [];
        $this->answer = ['at' => time()] + ($lost ? ['text' => Connections::NEW_ADDRESS] : []) + Connections::test($this->type, $values);
        $this->options = array_filter($this->answer['options']);
        unset($this->answer['options']);
        $this->anyway = false;
        foreach ($this->options as $key => $found) {
            // One answer is no choice.
            if (count($found) === 1 && blank($this->data['values'][$key] ?? null)) {
                $this->data['values'][$key] = (string) array_key_first($found);
            }
        }
        // A bot in one server is in the right one: its channels are found at once.
        if ($this->type === 'discord' && $this->answer['ok'] && isset($this->options['discord_guild_id']) && !isset($this->options['announce_channel_id']) && filled($this->data['values']['discord_guild_id'] ?? null)) {
            $this->options = array_filter(Connections::test($this->type, $this->values())['options']) + $this->options;
        }
        // The fields were made before the answer: what was found is offered at once.
        $this->cacheSchema('form', null);
    }

    /** What can be chosen is asked for when the page is open, so a service that is down never keeps the page away. */
    public function look(): void
    {
        if ($this->saved !== null && Connections::find($this->saved)['ready'] && Connections::types()[$this->type]['test'] !== null) {
            $this->ask();
            Connections::remember($this->saved, $this->answer + ['with' => []]);
        }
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

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $new = $this->saved === null;
        try {
            $id = Connections::save($this->type, $this->saved, ['name' => $state['name'], 'values' => $state['values'] ?? []] + ($new ? ['on' => true] : []));
            foreach (['server' => ServerResource::class, 'product' => ProductResource::class] as $kind => $resource) {
                if (array_key_exists($kind, $state)) {
                    $model = $resource::getModel();
                    $may = $model::whereKey(array_keys(Connections::places($this->type)[$kind] ?? []))->get()->filter(fn ($record) => $resource::canEdit($record))->modelKeys();
                    $has = $this->ids(Connections::uses($id), $kind);
                    // What this person may not change stays as it is.
                    Connections::assign($id, $kind, [...array_intersect((array) $state[$kind], array_map('strval', $may)), ...array_diff($has, array_map('strval', $may))]);
                }
            }
            if (!empty($state['default'])) {
                Connections::makeDefault($id);
            }
        } catch (DisplayException $e) {
            Notification::make()->danger()->title(__($e->getMessage()))->send();
            throw new Halt();
        }
        $this->saved = $id;
        $this->dispatch('c-kept');
        if ($new) {
            $this->dropDraft((string) $this->draft);
            if ($rules = array_diff_assoc(array_map(fn ($value) => is_bool($value) ? (string) (int) $value : (string) $value, $state['rules'] ?? []), array_map(fn ($value) => is_bool($value) ? (string) (int) $value : (string) $value, PaywarrSettings::ruleValues()))) {
                PaywarrSettings::saveRules(array_intersect_key($state['rules'], $rules));
            }
            if ($this->answer !== null) {
                Connections::remember($id, $this->answer + ['with' => []]);
            }
            Notification::make()->success()->title(__(':name is on', ['name' => $state['name']]))->send();
            $this->redirect(Integrations::getUrl(), navigate: true);

            return;
        }
        Notification::make()->success()->title(__('Saved'))->send();
        $options = $this->options;
        $this->start();
        $this->options = $options;
        $this->js('$wire.look()'); // Saved is saved, however long the service takes to answer.
    }

    protected function getHeaderActions(): array
    {
        if ($this->saved === null || ($connection = Connections::find($this->saved)) === null) {
            return [];
        }
        $about = Connections::types()[$this->type];
        $uses = Connections::uses($this->saved);

        return [
            Action::make('duplicate')->label('Duplicate')->icon('ri-file-copy-line')->color('gray')->visible($about['several'])->action(fn () => $this->duplicate()),
            Action::make('toggle')->label($connection['on'] ? 'Turn off' : 'Turn on')->icon($connection['on'] ? 'ri-pause-circle-line' : 'ri-play-circle-line')->color('gray')
                ->requiresConfirmation($connection['on'])->modalDescription(__('Nothing uses it until it is turned on again. Its settings are kept.'))
                ->action(function () use ($connection) {
                    Directory::toggle('connection:' . $connection['id']);
                    $this->start();
                }),
            Action::make('delete')->label('Delete')->icon('ri-delete-bin-line')->color('danger')->outlined()
                ->requiresConfirmation()->modalHeading(__('Delete :name?', ['name' => $connection['name']]))
                ->modalDescription($uses === [] ? __('Its address and key are deleted. Nothing uses it.') : __('Something still uses this connection. Move it first, or turn the connection off.'))
                ->modalSubmitAction($uses === [] ? null : false)
                ->action(function () use ($connection) {
                    Connections::remove($connection['id']);
                    $this->dispatch('c-kept');
                    Notification::make()->success()->title(__('Deleted'))->send();
                    $this->redirect(Integrations::getUrl(), navigate: true);
                }),
        ];
    }

    private function duplicate(): void
    {
        $this->redirect(Directory::duplicate((string) $this->saved), navigate: true);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->saved === null ? __('Connect :name', ['name' => __(Connections::types()[$this->type]['name'])]) : (string) (Connections::find($this->saved)['name'] ?? '');
    }

    /** The panel above the fields: how the connection is doing and what depends on it. */
    private function stand(): ?array
    {
        $connection = $this->saved === null ? null : Connections::find($this->saved);
        if ($connection === null) {
            return null;
        }
        $about = Connections::types()[$this->type];
        [$tone, $title] = match (true) {
            !$connection['on'] => ['calm', __('Turned off')],
            !$connection['ready'] => ['warn', __('Not finished')],
            $about['test'] === null => ['calm', __('On')],
            $this->answer === null => ['calm', __('Asking…')],
            !empty($this->answer['unsure']) => ['calm', __('Unknown')],
            default => $this->answer['ok'] ? ['good', __('Works')] : ['bad', __('No answer')],
        };
        $lines = [];
        foreach (Connections::uses((string) $this->saved) as $use) {
            $resource = $use['kind'] === 'server' ? ServerResource::class : ProductResource::class;
            $record = $use['kind'] === 'customers' ? null : $resource::getModel()::find($use['id']);
            $lines[] = [['server' => 'ri-server-line', 'product' => 'ri-price-tag-3-line', 'customers' => 'ri-group-line'][$use['kind']],
                $use['kind'] === 'customers' ? trans_choice('{1} One customer has an account here|[2,*] :count customers have an account here', $use['count']) : $use['name'],
                $record !== null && $resource::canEdit($record) ? $resource::getUrl('edit', ['record' => $record]) : null];
        }

        return ['icon' => $about['icon'], 'tone' => $tone, 'title' => $title, 'test' => $about['test'] !== null, 'lines' => $lines,
            'text' => match (true) {
                !$connection['ready'] => __('Fill in the address and the key first.'),
                $about['test'] === null => __('There is nothing to test here. It is used the next time something happens.'),
                default => $this->answer ? __($this->answer['text'], $this->answer['with'] ?? []) : __('The answer shows here in a moment.'),
            }];
    }

    protected function getViewData(): array
    {
        return ['stand' => $this->stand(), 'about' => Connections::types()[$this->type], 'connection' => $this->saved === null ? null : Connections::find($this->saved)];
    }
}
