<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages;

use App\Admin\Resources\ExtensionResource;
use App\Models\Extension;
use DateTimeImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrSeasons\Admin\EventListPage;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;
use Paymenter\Extensions\Others\PaywarrSeasons\Events;
use Paymenter\Extensions\Others\PaywarrSeasons\EventStore;
use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;

/**
 * Seasons: the one place for the effects. Overview (what shows now and why, what comes, the way to the calendar, cards
 * and votes), Effects (automatic, one effect or off), Schedule (planned effects and the year) and Settings, with the
 * shop's own front page as a live preview beside them. The settings are the extension's own, where they always were.
 */
class SeasonsEffects extends EventListPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'ri-snowy-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr: Mail and offers';

    protected static ?int $navigationSort = 1289;

    protected static ?string $navigationLabel = 'Seasons';

    protected static ?string $title = 'Seasons';

    protected static ?string $slug = 'paywarr-seasons-effects';

    protected string $view = 'paywarr-seasons::area';

    public const TABS = ['overview' => ['Overview', 'ri-dashboard-line'], 'effects' => ['Effects', 'ri-sparkling-line'], 'schedule' => ['Schedule', 'ri-calendar-2-line'], 'settings' => ['Settings', 'ri-equalizer-line']];

    /** effect => [what visitors see most of, when "Automatic" shows it]. */
    public const LOOKS = [
        'newyear' => ['🎆', 'December 31 and January 1'], 'winter' => ['❄️', 'January and February'], 'valentine' => ['💖', 'February 7 to 14'],
        'easter' => ['🐣', 'Palm Sunday to Easter Monday'], 'spring' => ['🌸', 'March to May'], 'summer' => ['🦋', 'June to August'],
        'autumn' => ['🍂', 'September to November'], 'halloween' => ['🎃', 'October 24 to 31'], 'christmas' => ['🎄', 'December 1 to 30'],
    ];

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    /** The settings as they are being changed, and as they are saved. */
    public array $data = [];

    #[Locked]
    public array $saved = [];

    public function mount(): void
    {
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'overview';
        $this->data = $this->saved = $this->seasons()->settings();
    }

    protected static function kind(): string
    {
        return 'effect';
    }

    protected static function noun(): string
    {
        return 'planned effect';
    }

    public function getSubheading(): ?string
    {
        return __('Effects in the shop through the year, the Christmas calendar, event cards and votes.');
    }

    private static function record(): Extension
    {
        return Extension::where('extension', 'PaywarrSeasons')->firstOrFail();
    }

    private function seasons(): PaywarrSeasons
    {
        return new PaywarrSeasons(self::record()->settings->pluck('value', 'key')->all());
    }

    /** The settings belong to the extension, so they need the right to change extensions, as on its own page. */
    public function maySet(): bool
    {
        return ExtensionResource::canEdit(self::record());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->disabled(fn () => !$this->maySet())->components([
            ToggleButtons::make('amount')->label('Intensity')->options(PaywarrSeasons::AMOUNTS)->grouped()->required()
                ->helperText('How many flakes, leaves or hearts. Fewer on a phone.'),
            Radio::make('pages')->label('Pages')->options(array_diff_key(Events::PAGES, ['setting' => 1]))->required()
                ->descriptions(['no_billing' => 'Not in the cart, at checkout, on invoices, credit, payment methods and upgrades.'])
                ->helperText('A planned effect can have pages of its own.'),
            Toggle::make('pile')->label('Let it settle at the bottom')
                ->helperText('Snow builds a drift, and leaves, petals, eggs, pumpkins and confetti stay where they land.'),
            Toggle::make('sweeper')->label('A waffle sweeps it up')
                ->helperText('When enough has settled, a little waffle walks by with a broom, dressed for the season.'),
            Toggle::make('visitor_toggle')->label('Let visitors turn it off')
                ->helperText('A small round button at the bottom; each browser remembers it. People who ask their device for less motion never see effects.'),
        ]);
    }

    public function store(): void
    {
        abort_unless($this->maySet(), 403);
        $effect = (string) ($this->data['effect'] ?? '');
        abort_unless(in_array($effect, ['auto', 'off'], true) || array_key_exists($effect, PaywarrSeasons::EFFECTS), 422);
        PaywarrSeasons::save(self::record(), ['effect' => $effect] + array_intersect_key($this->form->getState(), PaywarrSeasons::SETTINGS));
        $this->data = $this->saved = $this->seasons()->settings();
        Notification::make()->title(__('Saved'))->body(__('Customers see it the next time they open a page.'))->success()->send();
    }

    protected function blank(): array
    {
        return ['effect' => 'newyear', 'pages' => 'home'];
    }

    protected function fields(?array $record): array
    {
        return [
            TextInput::make('name')->label('Name (for you)')->maxLength(80)->placeholder('Our birthday'),
            Select::make('effect')->label('Effect')->options(PaywarrSeasons::EFFECTS)->required(),
            Select::make('pages')->label('Pages')->options(Events::PAGES)->selectablePlaceholder(false),
        ];
    }

    protected function columns(): array
    {
        $shown = Events::effect(EventStore::all('effect'), time());

        return [
            TextColumn::make('name')->label('Name')->state(fn (array $record) => ($record['name'] ?? '') ?: '—')->wrap()
                ->description(fn (array $record) => $record['state'] !== 'running' ? null : ($record['id'] === ($shown['id'] ?? null) ? __('Shows now')
                    : __('Waits: ":name" started later', ['name' => ($shown['name'] ?? '') ?: self::name((string) ($shown['effect'] ?? ''))]))),
            TextColumn::make('effect')->label('Effect')->formatStateUsing(fn ($state) => self::name((string) $state)),
            TextColumn::make('pages')->label('Pages')->formatStateUsing(fn ($state) => __(Events::PAGES[$state] ?? Events::PAGES['setting']))->default('setting')->wrap(),
        ];
    }

    /** The page shows it in the tab Schedule: the form opens there, whatever asked for it. */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /** "Winter: snow" => "Winter"; '' => "No effect". */
    public static function name(string $effect): string
    {
        return $effect === '' ? __('No effect') : trim((string) strtok(__(PaywarrSeasons::EFFECTS[$effect] ?? $effect), ':'));
    }

    /** "Winter: snow" => "Snow". */
    public static function falls(string $effect): string
    {
        return Str::ucfirst(trim((string) (explode(':', __(PaywarrSeasons::EFFECTS[$effect]), 2)[1] ?? '')));
    }

    /** Why a day has its effect. */
    private function why(array $day): string
    {
        return $day['planned'] !== null ? __('Planned: :name', ['name' => ($day['planned']['name'] ?? '') ?: self::name($day['effect'])]) : match ($this->saved['effect']) {
            'auto' => __('Automatic, by date'), 'off' => __('Effects are off'), default => __('Chosen for the whole year'),
        };
    }

    private function date(string|int $time, string $format): string
    {
        $date = is_int($time) ? (new DateTimeImmutable('@' . $time))->setTimezone(PaywarrSeasons::zone()) : new DateTimeImmutable($time, PaywarrSeasons::zone());

        return \Illuminate\Support\Carbon::instance($date)->locale(app()->getLocale())->isoFormat($format);
    }

    protected function getViewData(): array
    {
        $seasons = $this->seasons();
        $now = new DateTimeImmutable('now', PaywarrSeasons::zone());
        $plan = EventStore::all('effect');
        $planned = Events::effect($plan, $now->getTimestamp());
        $usual = $seasons->settingEffect($now);
        $months = [];
        foreach ($seasons->days($now->modify('first day of this month')->setTime(0, 0), 366) as $date => $day) {
            $months[substr($date, 0, 7)][$date] = $day + ['why' => $this->why($day)];
        }

        return [
            'now' => ['effect' => $planned !== null ? (string) $planned['effect'] : $usual, 'planned' => $planned, 'usual' => $usual, 'auto' => $seasons->effectFor($now),
                'until' => $planned !== null ? $this->date((int) $planned['ends'], 'LLL') : null, 'date' => $now->format('Y-m-d')],
            'next' => collect($plan)->filter(fn ($item) => Events::state($item, $now->getTimestamp()) === 'planned')->sortBy('starts')->first(),
            'coming' => array_map(fn ($day) => $day + ['why' => $this->why($day), 'day' => $this->date($day['date'], 'LL')], $seasons->coming($now)),
            // The last month is cut off where the year ends.
            'months' => array_slice($months, 0, 12, true),
            'more' => $this->more($now->getTimestamp()),
            'day' => fn (string|int $time, string $format) => $this->date($time, $format),
            'module' => ExtensionResource::getUrl('edit', ['record' => self::record()]),
        ];
    }

    /** The rest of Seasons, with how it stands. @return list<array{0: string, 1: string, 2: string, 3: string}> icon, name, state, address */
    private function more(int $now): array
    {
        $list = function (string $kind) use ($now) {
            $counts = Events::scheduleCounts(EventStore::all($kind), $now);

            return $counts['running'] || $counts['planned'] ? __(':running running, :planned planned', $counts) : __('Nothing planned');
        };

        return array_values(array_filter([
            ['ri-gift-line', __('Christmas calendar'), ChristmasCalendar::enabled() ? __('On: a door a day from December 1') : __('Off'), SeasonsCalendar::class],
            ['ri-gift-2-line', __('Christmas rewards'), __(':count active', ['count' => count(array_filter(ChristmasCalendar::rewards(), fn ($reward) => $reward['active']))]), SeasonsRewards::class],
            ['ri-megaphone-line', __('Event cards'), $list('card'), SeasonsEventCards::class],
            ['ri-bar-chart-horizontal-line', __('Votes'), $list('vote'), SeasonsVotes::class],
        ], fn ($one) => $one[3]::canAccess()));
    }
}
