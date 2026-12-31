<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Pages\Settings;
use App\Classes\FilamentInput;
use App\Classes\Settings as Paymenter;
use App\Models\Setting;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\SettingGroups;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrSettings;
use Throwable;

/**
 * Every setting of the shop in one place. Two forms, Paymenter's ($data) and Paywarr's ($ours), each with its own permission and its
 * own way of saving. Only what was changed here is saved, so somebody else's change in the meantime is not put back.
 *
 * @property-read Schema $form
 * @property-read Schema $membership
 */
class Setup extends Settings
{
    use InConsole;

    protected static ?string $slug = 'setup';

    protected static ?string $title = 'All settings';

    protected string $view = 'paywarr-console::setup';

    /** @var array<string, mixed> Paywarr's settings */
    public array $ours = [];

    /** @var array<string, array<string, string>> a mark of each value as it was loaded, by form */
    #[Locked]
    public array $loaded = [];

    /** The group that is shown. The browser changes it; it only decides what is visible. */
    public string $group = '';

    /** Only these are saved now; null outside saving. */
    protected ?array $changing = null;

    private ?array $secrets = null;

    public static function canAccess(): bool
    {
        return parent::canAccess() || self::maySeeOurs();
    }

    private static function maySeeOurs(): bool
    {
        return class_exists(PaywarrSettings::class) && PaywarrSettings::canAccess();
    }

    protected static function mayChange(string $form): bool
    {
        return $form === 'ours' ? self::maySeeOurs() : parent::canAccess() && (bool) auth()->user()?->hasPermission('admin.settings.update');
    }

    public function mount(): void
    {
        $this->load();
        $setting = (string) request()->query('setting', '');
        $asked = $setting !== '' ? SettingGroups::of((string) preg_replace('/^(data|ours)\./', '', $setting)) : (string) request()->query('group', '');
        $groups = array_keys($this->groups());
        $this->group = in_array($asked, $groups, true) ? $asked : ($groups[0] ?? '');
    }

    protected function load(): void
    {
        $data = [];
        foreach (self::theirs() as $name => $setting) {
            // A saved secret is never sent to the browser; left empty it stays.
            $data[$name] = self::isSecret($setting) ? null : config("settings.$name", $setting['default'] ?? null);
        }
        $this->form->fill($data);
        $this->membership->fill(self::maySeeOurs() ? PaywarrSettings::ruleValues() : []);
        $this->loaded = ['data' => $this->marks('data'), 'ours' => $this->marks('ours')];
    }

    /** Paymenter's settings by name, for who may see them. @return array<string, array> */
    protected static function theirs(): array
    {
        $settings = parent::canAccess() ? array_column(array_merge(...array_values(Paymenter::settings())), null, 'name') : [];

        // Discord is connected in one place, the Integration Center. Paymenter's own sign-in is shown only while it is on, so it can be turned off.
        return config('settings.oauth_discord') ? $settings : array_diff_key($settings, array_flip(['oauth_discord', 'oauth_discord_client_id', 'oauth_discord_client_secret']));
    }

    protected static function isSecret(array $setting): bool
    {
        return ($setting['type'] ?? '') === 'password' || !empty($setting['encrypted']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components($this->sections('data', self::theirs()));
    }

    public function membership(Schema $schema): Schema
    {
        return $schema->statePath('ours')->components($this->sections('ours', self::maySeeOurs() ? PaywarrSettings::ruleFields() : []));
    }

    /** One section for each group this form has settings in. */
    private function sections(string $form, array $settings): array
    {
        $groups = [];
        foreach (self::sorted($settings) as $name => $setting) {
            try {
                $groups[SettingGroups::of($name)][] = $this->input($form, $name, $setting);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return array_map(fn (string $id, array $inputs) => Section::make()->key("$form-$id")->inlineLabel()->schema($inputs)
            ->extraAttributes(fn () => ['class' => 'c-set-card' . ($this->group === $id ? ' is-on' : ''), 'data-c-group' => $id]), array_keys($groups), $groups);
    }

    /** In the order of the page, with what it does not know last. */
    private static function sorted(array $settings): array
    {
        $order = array_merge(...array_map(fn (array $group) => array_keys($group[3]), array_values(SettingGroups::ALL)));

        return array_replace(array_intersect_key(array_flip($order), $settings), $settings);
    }

    protected function input(string $form, string $name, array $setting): mixed
    {
        $input = FilamentInput::convert($setting);
        if (!$input instanceof Field) {
            return $input;
        }
        $input->label(__(self::name($name, $setting)))
            ->disabled(!self::mayChange($form) || !empty($setting['disabled']))
            ->extraFieldWrapperAttributes(['data-c-field' => "$form.$name"]);
        if (!$input->hasView() || $input->getView() !== 'paywarr-theme-studio::settings') { // Theme Studio put its own link here, which saves nothing.
            $input->dehydrated(fn (): bool => $this->changing === null || in_array($name, $this->changing, true))
                // What was empty before stops no other change; what another choice makes necessary is always asked for.
                ->validatedWhenNotDehydrated(($setting['required'] ?? null) instanceof Closure);
        }
        if ($input instanceof Checkbox) {
            $input->inline(false);
        }
        if ($form === 'data' && self::isSecret($setting) && $input instanceof TextInput) {
            $input->autocomplete('new-password')
                ->placeholder(fn () => $this->isSaved($name) ? __('Saved. Leave empty to keep it.') : null)
                ->required(fn (Get $get): bool => !$this->isSaved($name) && (bool) $input->evaluate($setting['required'] ?? false))
                ->hintAction(Action::make('forget_' . $name)->label('Remove saved value')->icon('ri-delete-bin-line')->color('danger')
                    ->visible(fn () => self::mayChange('data') && $this->isSaved($name))
                    ->requiresConfirmation()
                    ->modalDescription('What uses it stops working until a new value is saved.')
                    ->action(function () use ($name): void {
                        Gate::authorize('has-permission', 'admin.settings.update');
                        Setting::whereNull('settingable_type')->where('key', $name)->first()?->update(['value' => null]);
                        $this->secrets = null;
                        Notification::make()->title('Removed')->success()->send();
                    }));
        }

        return $input;
    }

    private static function name(string $name, array $setting): string
    {
        return SettingGroups::ALL[SettingGroups::of($name)][3][$name][0] ?? (string) ($setting['label'] ?? $name);
    }

    /** Whether Paymenter has a value for this secret. */
    protected function isSaved(string $name): bool
    {
        $this->secrets ??= Setting::whereNull('settingable_type')->whereIn('key', array_keys(array_filter(self::theirs(), self::isSecret(...))))->get()
            ->filter(fn (Setting $setting) => filled($setting->value))->pluck('key')->all();

        return in_array($name, $this->secrets, true);
    }

    /** The groups this person sees. @return array<string, array{label: string, icon: string, about: string}> */
    public function groups(): array
    {
        $there = array_flip(array_map(SettingGroups::of(...), array_keys(self::theirs() + (self::maySeeOurs() ? PaywarrSettings::ruleFields() : []))));

        return array_map(fn (array $group) => ['label' => __($group[0]), 'icon' => $group[1], 'about' => __($group[2])], array_intersect_key(SettingGroups::ALL, $there));
    }

    /** What the search looks in: every setting this person sees, by its name here, its name before and other words. @return list<array{id: string, group: string, name: string, before: string, words: string}> */
    public static function index(): array
    {
        $index = [];
        foreach (['data' => self::theirs(), 'ours' => self::maySeeOurs() ? PaywarrSettings::ruleFields() : []] as $form => $settings) {
            foreach (self::sorted($settings) as $name => $setting) {
                $group = SettingGroups::of($name);
                $label = (string) ($setting['label'] ?? $name);
                $index[] = ['id' => "$form.$name", 'group' => $group, 'name' => __(self::name($name, $setting)), 'before' => __($label),
                    'words' => implode(' ', [$name, $label, __(SettingGroups::ALL[$group][0]), SettingGroups::ALL[$group][3][$name][1] ?? ''])];
            }
        }

        return $index;
    }

    /** The search of this page: without what an extension hides here because it is edited elsewhere. */
    public function shown(): array
    {
        $there = array_merge(...array_map(fn (string $form, Schema $schema) => array_map(fn (Field $field) => "$form." . $field->getName(), array_values($schema->getFlatFields())),
            ['data', 'ours'], [$this->form, $this->membership]));

        return array_values(array_filter(self::index(), fn (array $one) => in_array($one['id'], $there, true)));
    }

    public function save(): void
    {
        $refused = $kept = [];
        foreach (['data', 'ours'] as $form) {
            if (!self::mayChange($form) || ($changed = $this->changed($form)) === []) {
                continue;
            }
            $this->changing = $changed;
            try {
                $form === 'data' ? $this->saveTheirs() : PaywarrSettings::saveRules($this->membership->getState());
                array_push($kept, ...$changed);
            } catch (ValidationException $e) {
                $refused += $e->errors(); // The other form is saved all the same.

                continue;
            } finally {
                $this->changing = null;
            }
            foreach ($form === 'data' ? array_keys(array_filter(self::theirs(), self::isSecret(...))) : [] as $secret) {
                $this->data[$secret] = null;
            }
            $this->secrets = null;
            $this->loaded[$form] = $this->marks($form);
            $this->dispatch('c-settings-kept', form: $form);
        }
        $this->resetErrorBag();
        if ($refused === []) {
            $this->dispatch('c-kept');
            Notification::make()->title(__($kept === [] ? 'Nothing was changed.' : 'Saved'))->status($kept === [] ? 'info' : 'success')->send();

            return;
        }
        $this->setErrorBag($refused);
        $first = (string) array_key_first($refused);
        [$form, $name] = explode('.', $first) + [1 => ''];
        $this->group = SettingGroups::of($name);
        $this->dispatch('c-setting', id: "$form.$name", group: $this->group);
        $setting = (self::theirs() + ($form === 'ours' ? PaywarrSettings::ruleFields() : []))[$name] ?? [];
        Notification::make()->title(__($kept === [] ? 'Not saved. :field has to be corrected first.' : 'The rest is saved. :field has to be corrected first.', ['field' => '"' . __(self::name($name, $setting)) . '"']))
            ->warning()->send();
    }

    /** Paymenter's own saving; what it says about it is said once for both forms. */
    private function saveTheirs(): void
    {
        $box = app(NotificationMailbox::class);
        app()->instance(NotificationMailbox::class, new NotificationMailbox); // Paymenter's "Saved successfully!" goes nowhere: save() says it once for both.
        try {
            parent::save();
        } finally {
            app()->instance(NotificationMailbox::class, $box);
        }
    }

    public function undo(): void
    {
        $this->load();
        $this->resetErrorBag();
        $this->dispatch('c-kept');
        $this->dispatch('c-settings-kept', form: 'data');
        $this->dispatch('c-settings-kept', form: 'ours');
    }

    /** @return list<string> the settings that are not as they were loaded */
    private function changed(string $form): array
    {
        return array_keys(array_diff_assoc($this->marks($form), $this->loaded[$form] ?? []));
    }

    /** @return array<string, string> */
    private function marks(string $form): array
    {
        return array_map(fn (mixed $value) => hash('xxh128', match (true) {
            in_array($value, [null, false, '', []], true) => '',
            $value === true => '1',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        }), ($form === 'data' ? $this->form : $this->membership)->getStateSnapshot());
    }
}
