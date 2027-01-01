<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Classes\FilamentInput;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/** Shop-wide settings. Media connections are managed under Servers. */
class PaywarrSettings extends Page
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-settings-3-line';

    protected static ?string $navigationLabel = 'Paywarr settings';

    protected static ?string $title = 'Paywarr settings';

    protected static ?string $slug = 'paywarr-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public const WELCOME_FIELDS = ['welcome_mail', 'welcome_text'];

    private const ICONS = ['Shop' => 'ri-store-2-line', 'Reminders' => 'ri-alarm-line', 'Loyalty' => 'ri-heart-line', 'Discord' => 'ri-discord-line',
        'Connections' => 'ri-plug-line', 'Alerts and clean-up' => 'ri-notification-3-line'];

    private const TAB_HELP = [
        'Shop' => 'Control the storefront, welcome email, refunds and customer requests.',
        'Reminders' => 'Choose when Paywarr sends reminders, surveys and updates about new titles.',
        'Loyalty' => 'Manage subscription pauses, referrals, friend passes and returning-customer offers.',
        'Discord' => 'Connect Discord for sign-in, membership checks and announcements.',
        'Connections' => 'Open an integration to edit it, then use Save at the top of the page. Manage subscription access to Plex, Jellyfin, Emby and Silo under Servers.',
        'Alerts and clean-up' => 'Set up service alerts and decide when Paywarr may disable or delete unassigned accounts.',
    ];

    /** The same tabs without their connections. */
    private const RULES_HELP = [
        'Discord' => 'Choose what being in your Discord server decides.',
        'Alerts and clean-up' => 'Decide when Paywarr may disable or delete unassigned accounts.',
    ];

    private const INTEGRATIONS = [
        'sonarr_' => ['Sonarr', 'TV episode requests and the Coming soon calendar'],
        'radarr_' => ['Radarr', 'Movie requests and the Coming soon calendar'],
        'seerr_' => ['Seerr', 'Requests through your main Seerr instance'],
        'seerr2_' => ['Seerr 2', 'Optional Seerr instance for another media server'],
        'seerr3_' => ['Seerr 3', 'Optional Seerr instance for another media server'],
        'play_' => ['Watch data', 'Choose Tracearr or Tautulli for plays, streams, devices and posters'],
        'tracearr_' => ['Tracearr', 'Playback statistics, stream limits and sharing rules (Plex, Jellyfin, Emby, Silo)'],
        'tautulli_' => ['Tautulli', 'Playback statistics and stream limits for Plex, instead of Tracearr'],
        'lidarr_' => ['Lidarr', 'Music downloads and storage under Media operations'],
        'prowlarr_' => ['Prowlarr', 'Which indexers work, under Media operations'],
        'bazarr_' => ['Bazarr', 'Missing subtitles and their providers, under Media operations'],
        'uptimekuma_' => ['Uptime Kuma', 'Which of your monitors are down, under Media operations'],
        'plex_' => ['Plex share audit', 'Review shared access to a Plex server'],
    ];

    protected const GROUPS = [
        'Shop' => [
            'Storefront' => ['showcase', 'coming_soon', 'app_icon'],
            'Requests and support' => ['requests_page_for', 'more_requests_url', 'request_refund_days', 'report_department'],
            'Subscriptions and refunds' => ['refund_action', 'streams_over_limit'],
            'Welcome email' => self::WELCOME_FIELDS,
        ],
        'Reminders' => [
            'Invitations and renewals' => ['remind_link', 'remind_trial', 'remind_renewal'],
            'Abandoned carts' => ['cart_reminder_hours', 'cart_reminder_again_hours'],
            'New titles and surveys' => ['new_episodes', 'news_day', 'news_mail', 'survey'],
        ],
        'Loyalty' => [
            'Subscription pauses' => ['pause_per_year', 'pause_max_days'],
            'Referral rewards and friend passes' => ['referral_percent', 'referral_products', 'referral_reward_months', 'friend_pass'],
            'Returning customers' => ['winback_days', 'winback_percent', 'winback_valid_days'],
            'Anniversary rewards' => ['anniversary_months', 'anniversary_reward', 'anniversary_amount'],
        ],
        'Discord' => [
            'Community and sign-in' => ['discord_invite_url', 'discord_guild_id', 'discord_client_id', 'discord_client_secret', 'sign_in_with'],
            'Bot and announcements' => ['discord_bot_token', 'discord_public_key', 'announce_channel_id'],
            'Membership rules' => ['discord_gate_shop', 'discord_suspend_leavers', 'discord_grace_hours'],
        ],
        'Alerts and clean-up' => [
            'Alerts and heartbeat' => ['alert_webhook', 'heartbeat_url'],
            'Unused media accounts' => ['cleanup_disable_days', 'cleanup_delete_days'],
        ],
    ];

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.servers.update') || (bool) Auth::user()?->hasPermission('admin.settings.update');
    }

    /** The fields in Paymenter's format, by name. */
    protected static function fields(): array
    {
        $byName = [];
        foreach ((new Paywarr([]))->allConfigFields() as $field) {
            $byName[$field['name']] = $field;
        }

        return $byName;
    }

    /** The settings that are rules, not a connection: those Paywarr Console shows among all settings. @return array<string, array> */
    public static function ruleFields(): array
    {
        $rules = array_diff(Paywarr::globalKeys(), Paywarr::SETTING_TABS['Connections'], Paywarr::secretKeys(), ...array_column(Connections::types(), 'keys'));

        return array_intersect_key(self::fields(), array_flip($rules));
    }

    /** @return array<string, mixed> */
    public static function ruleValues(): array
    {
        return array_intersect_key(self::values(), self::ruleFields());
    }

    public static function saveRules(array $state): void
    {
        abort_unless(self::canAccess(), 403);
        Paywarr::updateGlobalSettings(array_intersect_key($state, self::ruleFields()));
        Cache::forget('wizarr:coming-on');
    }

    public function mount(): void
    {
        $all = 'Paymenter\\Extensions\\Others\\PaywarrConsole\\Admin\\Pages\\Setup';
        if (self::center() !== null && class_exists($all)) {
            $this->redirect($all::getUrl());

            return;
        }
        $this->form->fill(self::values());
    }

    /** What is saved, as the form shows it. @return array<string, mixed> */
    private static function values(): array
    {
        Paywarr::migrateSettings();
        $values = Paywarr::storedSettings() ?? [];
        $fill = [];
        foreach (self::fields() as $name => $field) {
            if (!in_array($name, Paywarr::globalKeys(), true)) {
                continue;
            }
            if (in_array($name, Paywarr::secretKeys(), true)) {
                $fill[$name] = null; // never sent to the browser; empty keeps the stored one

                continue;
            }
            $value = $values[$name] ?? ($field['default'] ?? null);
            if (!empty($field['multiple']) && is_string($value)) {
                $value = json_decode($value, true) ?: array_filter(explode(',', $value));
            }
            if (($field['type'] ?? '') === 'checkbox') {
                $value = in_array(strtolower(trim((string) $value)), ['1', 'true', 'on', 'yes'], true);
            }
            $fill[$name] = $value;
        }

        return $fill;
    }

    public function getSubheading(): ?string
    {
        return self::center() === null ? 'Settings for the whole shop. Set each media server’s address and credentials under Servers.' : __('Rules for the whole shop.');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    public function form(Schema $schema): Schema
    {
        $fields = self::fields();
        $tabs = [];
        $center = self::center();
        // Paywarr Console has one page for every connection: the same settings are not also here then.
        $moved = $center === null ? [] : array_merge(Paywarr::SETTING_TABS['Connections'], ...array_column(Connections::types(), 'keys'));
        if (self::welcomeIsInMail()) {
            $moved = [...$moved, ...self::WELCOME_FIELDS];
        }
        foreach (Paywarr::SETTING_TABS as $label => $names) {
            if (($names = array_diff($names, $moved)) === []) {
                continue;
            }
            $components = [Text::make(($center === null ? null : self::RULES_HELP[$label] ?? null) ?? self::TAB_HELP[$label])->color('gray')->columnSpanFull()];
            array_push($components, ...($label === 'Connections'
                ? $this->connectionSections($fields, $names)
                : $this->settingsSections($fields, $names, self::GROUPS[$label] ?? [])));
            $tabs[] = Tab::make($label)->icon(self::ICONS[$label] ?? null)->schema($components);
        }

        return $schema->statePath('data')->components([
            ...($center === null ? [] : [Text::make(new HtmlString(e(__('Sonarr, Radarr, Seerr, Discord, statistics and alerts are connected in one place.')) . ' <a class="fi-link" href="' . e($center) . '">' . e(__('Open the Integration Center')) . '</a>'))]),
            Tabs::make('settings')->tabs($tabs)->persistTabInQueryString(),
        ]);
    }

    private static function welcomeIsInMail(): bool
    {
        return app()->bound('paywarr.console') && app('paywarr.console')() && PaywarrMails::canAccess();
    }

    /** Where connections are set up instead of here; null in the classic admin. */
    private static function center(): ?string
    {
        $page = 'Paymenter\\Extensions\\Others\\PaywarrConsole\\Admin\\Pages\\Integrations';

        return app()->bound('paywarr.console') && app('paywarr.console')() && class_exists($page) && $page::canAccess() ? $page::getUrl() : null;
    }

    protected function settingsSections(array $fields, array $names, array $groups): array
    {
        $sections = [];
        foreach ($groups as $title => $group) {
            if (($group = array_intersect($names, $group)) === []) {
                continue;
            }
            $sections[] = Section::make($title)
                ->compact()
                ->columns(['md' => 2])
                ->columnSpanFull()
                ->schema($this->inputs($fields, $group));
            $names = array_diff($names, $group);
        }

        return [...$sections, ...$this->inputs($fields, $names)];
    }

    private function connectionSections(array $fields, array $names): array
    {
        $sections = [];
        $connectionFields = array_intersect_key($fields, array_flip($names));
        $secrets = Paywarr::secretKeys();
        foreach (self::INTEGRATIONS as $prefix => [$title, $help]) {
            $integration = array_values(array_filter($names, fn ($name) => str_starts_with($name, $prefix)));
            foreach (array_intersect($integration, $secrets) as $name) {
                $field = $connectionFields[$name];
                $connectionFields[$name]['description'] = trim(($field['description'] ?? '') . ' Leave blank to keep a saved credential.');
            }
            $description = function () use ($help, $integration, $prefix): string {
                $values = Paywarr::storedSettings() ?? [];
                $saved = array_filter($integration, fn ($name) => trim((string) ($values[$name] ?? '')) !== '');
                $status = match (true) {
                    $saved === [] => 'Not set up',
                    count($saved) === count($integration) => 'Settings saved',
                    $prefix === 'radarr_' && in_array('radarr_url', $saved, true) && in_array('radarr_api_key', $saved, true)
                        => 'Add a root folder and quality profile ID for movie requests',
                    default => 'Partially set up',
                };

                return $help . ' · ' . $status;
            };
            $sections[] = Section::make($title)
                ->description($description)
                ->compact()
                ->columns(['md' => 2])
                ->columnSpanFull()
                ->schema($this->inputs($connectionFields, $integration));
            $connectionFields = array_diff_key($connectionFields, array_flip($integration));
        }

        return [...$sections, ...$this->inputs($connectionFields, array_keys($connectionFields))];
    }

    private function inputs(array $fields, array $names): array
    {
        $inputs = [];
        foreach ($names as $name) {
            if (isset($fields[$name])) {
                try {
                    $input = FilamentInput::convert($fields[$name]);
                    $inputs[] = $input instanceof TextInput && in_array($name, Paywarr::secretKeys(), true) ? $this->secret($input, $name) : $input;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $inputs;
    }

    /** A saved secret is never sent to the browser. The field says that there is one, and it can be removed. */
    private function secret(TextInput $input, string $name): TextInput
    {
        $saved = fn (): bool => trim((string) (Paywarr::storedSettings()[$name] ?? '')) !== '';
        $placeholder = $input->getPlaceholder();
        $address = preg_replace('/_(api_key|token)$/', '_url', $name);

        return $input
            ->autocomplete('new-password') // Browsers put the staff member's own password here otherwise.
            ->placeholder(fn () => $saved() ? 'Saved. Leave empty to keep it.' : $placeholder)
            // A saved key goes only to the address it was saved for (Connections::filled).
            ->required(fn () => $saved() && Connections::elsewhere(Paywarr::storedSettings()[$address] ?? null, $this->data[$address] ?? null))
            ->validationMessages(['required' => Connections::NEW_ADDRESS])
            ->hintAction(Action::make('forget_' . $name)->label('Remove saved value')->icon('ri-delete-bin-line')->color('danger')
                ->visible($saved)
                ->requiresConfirmation()
                ->modalDescription('What uses it stops working until a new value is saved.')
                ->action(function () use ($name) {
                    Paywarr::forgetGlobalSetting($name);
                    $this->data[$name] = null;
                    Cache::forget('wizarr:coming-on');
                    Notification::make()->title('Removed')->success()->send();
                }));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label('Save')->icon('ri-save-line')->action(function () {
                $state = $this->form->getState();
                if (self::welcomeIsInMail()) {
                    $state = array_diff_key($state, array_flip(self::WELCOME_FIELDS));
                }
                // Secrets are not in the form: an empty one keeps what is stored (Paywarr::updateGlobalSettings).
                Paywarr::updateGlobalSettings(array_intersect_key($state, array_flip(Paywarr::globalKeys())));
                foreach (Paywarr::secretKeys() as $secret) {
                    $this->data[$secret] = null;
                }
                Cache::forget('wizarr:coming-on');
                Notification::make()->title('Saved')->success()->send();
            }),
        ];
    }
}
