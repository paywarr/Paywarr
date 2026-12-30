<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages;

use App\Admin\Resources\ExtensionResource;
use App\Models\Extension;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Others\PaywarrSeasons\Admin\InPaywarrMenu;
use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
use Paymenter\Extensions\Others\PaywarrSeasons\CalendarReport;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;
use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;
use Paymenter\Extensions\Others\PaywarrSeasons\Rewards;
use Throwable;

/**
 * Paywarr: Events → Christmas calendar, in tabs: Overview (cards: on or off,
 * year, published or draft, rewards, doors, participants, what was given),
 * Odds & Rules (the odds per rarity, door 24's own, repeats, limits per kind,
 * minimums and a budget, checked against the reward library) and Calendar
 * Builder (the year's draft: shuffle all or one door, lock doors, edit,
 * copy a plan or the ready plan, preview, then publish). Publishing changes
 * only doors no customer opened and whose day has not come. The rewards are
 * on their own page (SeasonsRewards). "Preview" and "Customer's gifts" stay.
 */
class SeasonsCalendar extends Page implements HasTable
{
    use InPaywarrMenu;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-gift-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr: Mail and offers';

    protected static ?int $navigationSort = 1290;

    protected static ?string $navigationLabel = 'Christmas calendar';

    protected static ?string $title = 'Christmas calendar';

    protected static ?string $slug = 'paywarr-seasons-calendar';

    /** The year shown (this year when empty); last year to two years ahead. */
    public ?int $year = null;

    /** The December day "Preview" shows; null: none. */
    public ?int $previewDay = null;

    /** The customer "Customer's gifts" shows; null: none. */
    public ?int $giftsFor = null;

    private static function module(): Extension
    {
        return Extension::where('extension', 'PaywarrSeasons')->firstOrFail();
    }

    private function year(): int
    {
        $now = (int) ChristmasCalendar::now()->format('Y');

        return $this->year !== null && $this->year >= $now - 1 && $this->year <= $now + 2 ? $this->year : $now;
    }

    /** The years to choose from: last year to two years ahead. */
    private static function years(): array
    {
        $now = (int) ChristmasCalendar::now()->format('Y');
        $years = [];
        foreach (range($now - 1, $now + 2) as $y) {
            $years[$y] = $y . ($y === $now ? ' (this year)' : ($y < $now ? ' (looking back)' : ''));
        }

        return $years;
    }

    /** Doors of this year and later can be changed; last year's are kept as they were. */
    private function editable(): bool
    {
        return self::canEdit() && $this->year() >= (int) ChristmasCalendar::now()->format('Y');
    }

    public function getSubheading(): ?string
    {
        $year = $this->year();
        $now = (int) ChristmasCalendar::now()->format('Y');

        return (ChristmasCalendar::enabled() ? __('On.') : __('Off: customers do not see it.')) . ' ' . match (true) {
            $year === $now => __('The plan for :year (this year).', ['year' => $year]),
            $year > $now => __('The plan for :year: customers see it from December 1, :year.', ['year' => $year]),
            default => __('The plan for :year, as it was.', ['year' => $year]),
        };
    }

    /** The sentences below in the admin's language: they are put together here and in classes without a translator. */
    private const SAID = [
        'Who opens doors: ', 'paying customers', 'Door N opens on December N', ', and missed doors stay open until December 31', ' and closes when the day is over', "(the shop's time zone)",
        'All 24 doors give one customer ', ' free days', ' free requests', ' discount(s)', ' friend code(s)', ' code(s)', ' surprise(s) and ', ' Random door(s)', ' Turned off: ',
        'The odds customers see: ', 'Published, with a draft', 'Carried on (not its own yet)', 'Active rewards', 'Planned doors', ' can still change)', 'Participants', 'Doors opened', 'Value of the plan',
        'Doors 1 to 23', 'Door 24 (Christmas Eve)', 'doors 1 to 23', 'door 24', 'Repeats: ', 'no reward twice in a calendar', 'a reward may come twice', 'Limits per kind: ', ' at most ', 'At least ',
        ' Legendary door(s)', 'Budget: ', ' free days in all',
        'The odds are the chance per door when a shuffle draws. A calendar of 24 doors is one draw, so it seldom matches them exactly: the Calendar Builder shows the odds next to the calendar as drawn. Minimums, limits and the budget can move it further. Nothing changes the odds without you.',
        'Counts show eligible rewards, not every active reward. Greeting-only rewards are ', 'Gift types turned off or unavailable to the selected audience are excluded.', '>allowed', 'excluded.',
        'The library and these rules can fill a whole calendar.', ' reward(s)', '<strong>Draft.</strong> Changes are kept in the draft as you make them; customers see them only after <strong>Publish</strong>. <strong>Discard draft</strong> undoes them all.',
        '<strong>Published plan.</strong> Shuffle, Edit, Copy a plan or Use the ready plan start a draft; customers keep this plan until you publish.', '>fixed<', ' locked<', ' free day(s)', ' free request(s)',
        '% off the next invoice', 'Friend code, ', '% off', 'Code for the customer, ', 'Greeting only', 'Random from the gift pool, for each customer', 'Surprise: ', 'Christmas Eve', ' day(s) of value',
        '>Rarity<', 'Odds (doors 1-23)', 'This calendar', ' door(s)', 'Value of these doors: ', '(budget ', 'opened by a customer or its day has come; it never changes. Only rewards from the library carry a name and icon.', '"Fixed": ',
        '>Year<', '>On<', '>Off<', '>Published<', ': none',
    ];

    private static function say(string $html): string
    {
        if (app()->getLocale() === 'en') {
            return $html;
        }
        $html = strtr($html, array_combine(self::SAID, array_map(fn (string $words) => (string) __($words), self::SAID)));

        // A rarity where one is shown, not inside a name someone wrote.
        return preg_replace_callback('/\b(Uncommon|Common|Rare|Epic|Legendary)(?=<| · | [\d<]|\)|, )/', fn (array $m) => (string) __($m[1]), $html);
    }

    /** Overview: the year at a glance, as cards. */
    private function overviewHtml(): string
    {
        $year = $this->year();
        $rules = ChristmasCalendar::rules();
        $plan = ChristmasCalendar::plan($year);
        $counts = ChristmasCalendar::openedCounts($year);
        $draft = ChristmasCalendar::draft($year);
        $library = ChristmasCalendar::rewards();
        $active = count(array_filter($library, fn ($r) => $r['active']));
        $odds = Calendar::odds($plan, $rules);
        $t = Calendar::totals($plan);
        $cards = [
            'Status' => ChristmasCalendar::enabled() ? 'On' : 'Off',
            'Year' => (string) $year,
            'Plan' => $draft !== null ? 'Published, with a draft' : (in_array($year, ChristmasCalendar::planYears(), true) ? 'Published' : 'Carried on (not its own yet)'),
            'Active rewards' => $active . ' ' . __('of') . ' ' . count($library),
            'Planned doors' => '24 (' . count(ChristmasCalendar::changeableDays($year)) . ' can still change)',
            'Participants' => (string) $counts['people'],
            'Doors opened' => (string) array_sum($counts['doors']),
            'Value of the plan' => Rewards::value($plan) . ' free days',
        ];
        $html = '<div class="xa-cards">';
        foreach ($cards as $label => $value) {
            $html .= '<div class="xa-card"><div class="xa-label">' . e($label) . '</div><div class="xa-value">' . e($value) . '</div></div>';
        }
        $html .= '</div><p class="xa-line">Who opens doors: ' . e(self::whoText($rules)) . '. Door N opens on December N'
            . e($rules['catch_up'] ? ', and missed doors stay open until December 31' : ' and closes when the day is over') . ' (the shop\'s time zone).</p>'
            . '<p class="xa-line">All 24 doors give one customer ' . $t['days'] . ' free days, ' . $t['requests'] . ' free requests, ' . $t['discount'] . ' discount(s), '
            . $t['friend'] . ' friend code(s), ' . $t['code'] . ' code(s), ' . $t['surprise'] . ' surprise(s) and ' . $t['random'] . ' Random door(s).'
            . ($rules['off'] ? ' Turned off: ' . e(implode(', ', array_map(fn ($type) => Calendar::TYPES[$type], $rules['off']))) . '.' : '') . '</p>'
            . '<p class="xa-line">The odds customers see: ' . e(implode(', ', array_map(fn ($key, $name) => $name . ' ' . $odds[$key] . '%', array_keys(Calendar::RARITIES), Calendar::RARITIES))) . '.</p>';

        return self::styles() . self::say($html);
    }

    /** Odds & Rules: the odds as bars, the active rewards per rarity, and whether a shuffle can work. */
    private function oddsHtml(): string
    {
        $settings = ChristmasCalendar::shuffleSettings();
        $library = ChristmasCalendar::rewards();
        $rules = ChristmasCalendar::rules();
        $counts = Rewards::counts(Rewards::eligible($library, $settings, $rules));
        $check = Rewards::feasibility($library, $settings, $rules);
        $html = self::bars('Doors 1 to 23', $settings['odds'], $counts) . self::bars('Door 24 (Christmas Eve)', $settings['eve_odds'], $counts);
        $caps = array_map(fn ($type, $cap) => $type . ' at most ' . $cap, array_keys($settings['type_caps']), $settings['type_caps']);
        $html .= '<p class="xa-line">Repeats: ' . ($settings['no_duplicates'] ? 'no reward twice in a calendar' : 'a reward may come twice') . '. Limits per kind: '
            . e($caps ? implode(', ', $caps) : 'none') . '. At least ' . $settings['min']['rare'] . ' Rare, ' . $settings['min']['epic'] . ' Epic and ' . $settings['min']['legendary']
            . ' Legendary door(s). Budget: ' . ($settings['max_value'] > 0 ? $settings['max_value'] . ' free days in all' : 'none') . '.</p>'
            . '<p class="xa-line">The odds are the chance per door when a shuffle draws. A calendar of 24 doors is one draw, so it seldom matches them exactly: the Calendar Builder shows the odds next to the calendar as drawn. Minimums, limits and the budget can move it further. Nothing changes the odds without you.</p>';
        $html .= '<p class="xa-line">Counts show eligible rewards, not every active reward. Greeting-only rewards are ' . ($settings['allow_greetings'] ? 'allowed' : 'excluded') . '. Gift types turned off or unavailable to the selected audience are excluded.</p>';
        foreach ($check['errors'] as $error) {
            $html .= '<p class="xa-bad">✖ ' . e(__($error)) . '</p>';
        }
        foreach ($check['warnings'] as $warning) {
            $html .= '<p class="xa-warn">⚠ ' . e(__($warning)) . '</p>';
        }
        if (!$check['errors'] && !$check['warnings']) {
            $html .= '<p class="xa-good">✔ The library and these rules can fill a whole calendar.</p>';
        }

        return self::styles() . self::say($html);
    }

    /** One set of odds as coloured bars, with the active rewards of each rarity. */
    private static function bars(string $title, array $odds, array $counts): string
    {
        $html = '<h3 class="xa-h">' . e($title) . '</h3><div class="xa-bars">';
        foreach (Calendar::RARITIES as $rarity => $name) {
            $html .= '<div class="xa-bar"><span class="xa-name">' . e($name) . '</span><span class="xa-track"><span style="width:' . $odds[$rarity] . '%;background:' . self::COLOURS[$rarity] . '"></span></span>'
                . '<span class="xa-pct">' . $odds[$rarity] . '%</span><span class="xa-n">' . $counts[$rarity] . ' reward(s)</span></div>';
        }

        return $html . '</div>';
    }

    /** Calendar Builder: the 24 doors of the draft (or the plan), with icon, name, rarity and whether they can change. */
    private function builderHtml(): string
    {
        $year = $this->year();
        $draft = ChristmasCalendar::draft($year);
        $doors = $draft['doors'] ?? ChristmasCalendar::plan($year);
        $locked = $draft['locked'] ?? [];
        $changeable = ChristmasCalendar::changeableDays($year);
        $settings = ChristmasCalendar::shuffleSettings();
        $html = '<p class="xa-line">' . ($draft !== null
            ? '<strong>Draft.</strong> Changes are kept in the draft as you make them; customers see them only after <strong>Publish</strong>. <strong>Discard draft</strong> undoes them all.'
            : '<strong>Published plan.</strong> Shuffle, Edit, Copy a plan or Use the ready plan start a draft; customers keep this plan until you publish.') . '</p><div class="xa-grid">';
        foreach ($doors as $day => $door) {
            $rarity = Calendar::rarity($door);
            $state = !in_array($day, $changeable, true) ? '<span class="xa-fixed">fixed</span>' : (in_array($day, $locked, true) ? '<span class="xa-lock">🔒 locked</span>' : '');
            $html .= '<div class="xa-door' . ($day === 24 ? ' xa-eve' : '') . '" style="--r:' . self::COLOURS[$rarity] . '"><div class="xa-top"><b>' . $day . '</b>' . $state . '</div>'
                . '<div class="xa-icon">' . e(($door['icon'] ?? '') !== '' ? $door['icon'] : self::TYPE_ICONS[$door['type']] ?? '⭐') . '</div>'
                . '<div class="xa-gift">' . e(($door['name'] ?? '') !== '' ? $door['name'] : CalendarReport::giftText($door, [])) . '</div>'
                . '<div class="xa-rar">' . e(in_array($door['type'], ['random'], true) ? 'Random' : Calendar::RARITIES[$rarity]) . ($day === 24 ? ' · Christmas Eve' : '') . '</div>'
                . '<div class="xa-val">' . e(CalendarReport::giftText($door, []) . ' · ' . (float) ($door['value'] ?? Rewards::estimate($door)) . ' day(s) of value') . '</div></div>';
        }
        $html .= '</div>';
        $drawn = Rewards::distribution($doors);
        $html .= '<table class="xa-cmp"><tr><th>Rarity</th><th>Odds (doors 1-23)</th><th>This calendar</th></tr>';
        foreach (Calendar::RARITIES as $rarity => $name) {
            $html .= '<tr><td>' . e($name) . '</td><td>' . $settings['odds'][$rarity] . '%</td><td>' . $drawn[$rarity] . '% (' . (int) round($drawn[$rarity] * 24 / 100) . ' door(s))</td></tr>';
        }
        $html .= '</table><p class="xa-line">Value of these doors: ' . Rewards::value($doors) . ' free days' . ($settings['max_value'] > 0 ? ' (budget ' . $settings['max_value'] . ')' : '') . '. '
            . '"Fixed": opened by a customer or its day has come; it never changes. Only rewards from the library carry a name and icon.</p>';
        foreach ($draft['notes'] ?? [] as $note) {
            $html .= '<p class="xa-warn">⚠ ' . e($note) . '</p>';
        }

        return self::styles() . self::say($html);
    }

    private const COLOURS = ['common' => '#9ca3af', 'uncommon' => '#22c55e', 'rare' => '#3b82f6', 'epic' => '#a855f7', 'legendary' => '#facc15'];

    private const TYPE_ICONS = ['days' => '📅', 'requests' => '🎬', 'discount' => '🏷️', 'friend' => '🎁', 'code' => '🎟️', 'surprise' => '🎲', 'random' => '🎲', 'note' => '⭐'];

    private static function styles(): string
    {
        return '<style>.xa-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(11rem,1fr));gap:.75rem;margin-bottom:1rem}'
            . '.xa-card{border:1px solid rgb(128 128 128/.25);border-radius:.75rem;padding:.75rem 1rem}.xa-label{font-size:.75rem;opacity:.7}.xa-value{font-size:1.15rem;font-weight:600}'
            . '.xa-line{margin:.5rem 0;font-size:.875rem}.xa-h{font-weight:600;margin:.75rem 0 .25rem}.xa-bars{display:grid;gap:.35rem}'
            . '.xa-bar{display:grid;grid-template-columns:6rem 1fr 4rem 6.5rem;gap:.5rem;align-items:center;font-size:.85rem}'
            . '.xa-track{height:.6rem;border-radius:1rem;background:rgb(128 128 128/.2);overflow:hidden}.xa-track span{display:block;height:100%}'
            . '.xa-bad{color:#dc2626}.xa-warn{color:#d97706}.xa-good{color:#16a34a}'
            . '.xa-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(8.5rem,1fr));gap:.6rem}'
            . '.xa-door{border:2px solid var(--r);border-radius:.75rem;padding:.5rem .6rem;font-size:.8rem}.xa-eve{grid-column:span 2;background:linear-gradient(135deg,rgb(250 204 21/.15),rgb(168 85 247/.15))}'
            . '.xa-top{display:flex;justify-content:space-between}.xa-icon{font-size:1.4rem}.xa-gift{font-weight:600}.xa-rar{color:var(--r)}.xa-fixed,.xa-lock{font-size:.7rem;opacity:.75}.xa-val{font-size:.7rem;opacity:.75;margin-top:.15rem}'
            . '.xa-cmp{margin-top:1rem;font-size:.85rem}.xa-cmp th,.xa-cmp td{padding:.2rem .75rem .2rem 0;text-align:left}</style>';
    }

    private static function whoText(array $rules): string
    {
        if ($rules['everyone']) {
            return 'everyone with an account (without a subscription: no free days or requests)';
        }
        $who = ['paying customers'];
        if ($rules['trial']) {
            $who[] = 'trials';
        }
        if ($rules['free']) {
            $who[] = 'free access and gift cards';
        }

        return implode(', ', $who) . ($rules['products'] ? ' on ' . count($rules['products']) . ' chosen product(s)' : '');
    }

    /** The Paywarr products, for "Only these products". */
    private static function products(): array
    {
        try {
            return Product::whereHas('server', fn ($q) => $q->where('extension', 'Paywarr'))->orderBy('name')->pluck('name', 'id')->all();
        } catch (Throwable $e) {
            return [];
        }
    }

    protected function getHeaderActions(): array
    {
        $on = ChristmasCalendar::enabled();

        return [
            Action::make('switch')->label($on ? __('Turn the calendar off') : __('Turn the calendar on'))->icon($on ? 'ri-toggle-fill' : 'ri-toggle-line')->color($on ? 'gray' : 'primary')
                ->visible(fn () => ExtensionResource::canEdit(self::module()))
                ->requiresConfirmation()
                ->modalDescription($on ? __('Customers no longer see it or open doors. The plan, the rewards and what customers got are kept.') : __('From December 1 to 24 customers open a door a day, with the published plan.'))
                ->action(function () use ($on) {
                    abort_unless(ExtensionResource::canEdit(self::module()), 403);
                    PaywarrSeasons::save(self::module(), ['calendar' => !$on]);
                    $this->redirect(static::getUrl());
                }),
            Action::make('rules')->label('Who and which gifts')->icon('ri-team-line')
                ->visible(fn () => self::canEdit())
                ->fillForm(fn () => ChristmasCalendar::rules())
                ->schema([
                    Toggle::make('catch_up')->label('Missed doors can be opened until December 31')
                        ->helperText('Off: a door opens only on its own day; after that it shows as "Missed", gone for good.'),
                    Toggle::make('eve_rare')->label('Door 24 draws only Rare or better')
                        ->helperText('When door 24 is a surprise or Random: only its Rare, Epic and Legendary gifts (if it has any).'),
                    Toggle::make('trial')->label('Customers in a trial'),
                    Toggle::make('free')->label('Customers with free access or a gift card'),
                    Toggle::make('everyone')->label('Everyone with an account, also without a subscription')
                        ->helperText('Without a subscription they get the greeting instead of free days and free requests; discounts, codes, pictures and links work.'),
                    Select::make('products')->label('Only these products')->multiple()->options(fn () => self::products())
                        ->helperText('Empty = every Paywarr product. Customers with a paid subscription always count, on these products.'),
                    Toggle::make('discount_queue')->label(__('Save invoice rewards in a queue'))
                        ->helperText(__('The largest reward applies first. Turning this off keeps rewards that are already saved.')),
                    TextInput::make('discount_valid_days')->label(__('Queued reward validity in days'))
                        ->integer()->minValue(0)->maxValue(366)
                        ->helperText(__('Use 0 for standard validity through the next renewal, with at least the usual calendar term.')),
                    CheckboxList::make('off')->label('Gifts that are off')
                        ->options(array_diff_key(Calendar::TYPES, array_flip(Calendar::NOT_GIFTS)))
                        ->helperText('A door with a gift that is off gives its greeting only; a surprise or a Random door never draws it.'),
                ])
                ->modalHeading('Who and which gifts')
                ->modalSubmitActionLabel('Save')
                ->action(function (array $data) {
                    abort_unless(self::canEdit(), 403);
                    ChristmasCalendar::saveRules($data);
                    Notification::make()->title('Saved')->success()->send();
                    $this->resetTable();
                }),
            Action::make('year')->label(fn () => 'Year: ' . $this->year())->icon('ri-calendar-line')->color('gray')
                ->fillForm(fn () => ['year' => $this->year()])
                ->schema([Select::make('year')->label('Show the plan for')->options(fn () => self::years())->required()
                    ->helperText('Next year\'s plan can be made ready now; customers see it from December 1 that year.')])
                ->modalSubmitActionLabel('Show')
                ->action(function (array $data) {
                    $this->year = isset(self::years()[(int) $data['year']]) ? (int) $data['year'] : null;
                    $this->previewDay = null;
                    $this->resetTable();
                }),
            ...$this->looks(),
        ];
    }

    /** The Calendar Builder's actions: everything goes into the year's draft until Publish. */
    private function builderActions(): array
    {
        $done = function (string $title, ?string $body = null) {
            Notification::make()->title($title)->body($body)->success()->send();
            $this->resetTable();
        };
        $fail = fn (Throwable $e) => Notification::make()->title('Not done')->body($e->getMessage())->danger()->persistent()->send();

        return [
            Action::make('shuffle')->label('Shuffle')->icon('ri-shuffle-line')
                ->visible(fn () => $this->editable())
                ->requiresConfirmation()
                ->modalDescription('Every door that is not locked, not opened by a customer and whose day has not come gets a reward from the library, by the odds and rules. It goes into the draft: customers see nothing until you publish.')
                ->modalSubmitActionLabel('Shuffle')
                ->action(function () use ($done, $fail) {
                    abort_unless($this->editable(), 403);
                    try {
                        $result = ChristmasCalendar::shuffleDraft($this->year());
                        $done('Shuffled ' . $result['shuffled'] . ' door(s) into the draft', $result['notes'] ? count($result['notes']) . ' note(s) below.' : null);
                    } catch (Throwable $e) {
                        $fail($e);
                    }
                }),
            Action::make('shuffle_one')->label('Shuffle one door')->icon('ri-dice-line')->color('gray')
                ->visible(fn () => $this->editable())
                ->schema([Select::make('day')->label('Door')->options(fn () => array_combine(ChristmasCalendar::changeableDays($this->year()), ChristmasCalendar::changeableDays($this->year())))->required()])
                ->modalSubmitActionLabel('Shuffle')
                ->action(function (array $data) use ($done, $fail) {
                    abort_unless($this->editable(), 403);
                    try {
                        ChristmasCalendar::shuffleDraft($this->year(), (int) $data['day']);
                        $done('Door ' . (int) $data['day'] . ' shuffled in the draft');
                    } catch (Throwable $e) {
                        $fail($e);
                    }
                }),
            Action::make('lock')->label('Lock doors')->icon('ri-lock-line')->color('gray')
                ->visible(fn () => $this->editable())
                ->fillForm(fn () => ['locked' => ChristmasCalendar::draft($this->year())['locked'] ?? []])
                ->schema([CheckboxList::make('locked')->label('Locked doors (a shuffle leaves them as they are)')->options(array_combine(range(1, 24), range(1, 24)))->columns(6)])
                ->modalSubmitActionLabel('Save')
                ->action(function (array $data) use ($done) {
                    abort_unless($this->editable(), 403);
                    $locked = array_map('intval', (array) ($data['locked'] ?? []));
                    foreach (range(1, 24) as $day) {
                        ChristmasCalendar::lockDoor($this->year(), $day, in_array($day, $locked, true));
                    }
                    $done('Saved');
                }),
            Action::make('publish')->label('Publish')->icon('ri-send-plane-line')->color('success')
                ->visible(fn () => $this->editable() && ChristmasCalendar::draft($this->year()) !== null)
                ->requiresConfirmation()
                ->modalDescription(fn () => 'The draft replaces ' . count(ChristmasCalendar::changeableDays($this->year())) . ' door(s) of the published plan. Doors a customer opened, and doors whose day has come, stay as they are.')
                ->modalSubmitActionLabel('Publish')
                ->action(function () use ($done, $fail) {
                    abort_unless($this->editable(), 403);
                    try {
                        $result = ChristmasCalendar::publishDraft($this->year());
                        $done('Published ' . $result['published'] . ' door(s)', $result['kept'] ? $result['kept'] . ' door(s) kept: opened or their day has come.' : null);
                    } catch (Throwable $e) {
                        $fail($e);
                    }
                }),
            Action::make('discard')->label('Discard draft')->icon('ri-arrow-go-back-line')->color('gray')
                ->visible(fn () => $this->editable() && ChristmasCalendar::draft($this->year()) !== null)
                ->requiresConfirmation()
                ->modalDescription('The draft is thrown away. The published plan stays as it is.')
                ->action(function () use ($done) {
                    abort_unless($this->editable(), 403);
                    ChristmasCalendar::discardDraft($this->year());
                    $done('The draft is gone');
                }),
            Action::make('copy')->label('Copy a plan')->icon('ri-file-copy-line')->color('gray')
                ->visible(fn () => $this->editable())
                ->schema([Select::make('from')->label(fn () => 'Copy into ' . $this->year() . '\'s draft the plan of')
                    ->options(fn () => array_diff_key(self::years(), [$this->year() => 1]))->required()])
                ->modalDescription('The draft gets every door of the other year\'s plan. Publishing then changes only doors no customer opened.')
                ->modalSubmitActionLabel('Copy')
                ->action(function (array $data) use ($done) {
                    abort_unless($this->editable() && isset(self::years()[(int) $data['from']]), 403);
                    ChristmasCalendar::copyIntoDraft((int) $data['from'], $this->year());
                    $done('Copied into the draft');
                }),
            Action::make('ready')->label('Use the ready plan')->icon('ri-refresh-line')->color('gray')
                ->visible(fn () => $this->editable())
                ->requiresConfirmation()
                ->modalDescription('The draft gets the ready plan. Publishing then changes only doors no customer opened.')
                ->action(function () use ($done) {
                    abort_unless($this->editable(), 403);
                    ChristmasCalendar::copyIntoDraft(null, $this->year());
                    $done('The ready plan is in the draft');
                }),
            Action::make('pool')->label('Gift pool')->icon('ri-dice-line')->color('gray')
                ->visible(fn () => self::canEdit())
                ->fillForm(fn () => ['pool' => ChristmasCalendar::rules()['pool']])
                ->schema([
                    Repeater::make('pool')->label('The gifts')
                        ->helperText('A Random door (Edit → Gift: Random) draws one of these for each customer when it is opened. Weight: the higher, the more often. Gifts that are off are never drawn.')
                        ->schema(self::choiceFields())
                        ->columns(4)->minItems(2)->maxItems(10)->defaultItems(2),
                ])
                ->modalHeading('Gift pool')
                ->modalSubmitActionLabel('Save')
                ->action(function (array $data) {
                    abort_unless(self::canEdit(), 403);
                    try {
                        ChristmasCalendar::savePool(self::choicesFromForm($data['pool'] ?? []));
                        Notification::make()->title('Saved')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Not saved')->body('2 to 10 gifts, each with an amount and a weight from 1 to 100.')->danger()->send();
                    }
                    $this->resetTable();
                }),
        ];
    }

    /** Odds & Rules: the form. */
    private function oddsAction(): Action
    {
        $percent = fn (string $name, string $label) => TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(100)->step(0.01)->suffix('%')->required();
        $oddsFields = fn (string $key) => array_map(fn ($rarity, $name) => $percent($key . '.' . $rarity, $name), array_keys(Calendar::RARITIES), Calendar::RARITIES);

        return Action::make('odds')->label('Edit odds and rules')->icon('ri-percent-line')
            ->visible(fn () => self::canEdit())
            ->fillForm(fn () => ChristmasCalendar::shuffleSettings())
            ->schema([
                Section::make('Doors 1 to 23')->description('The chance of each rarity per door, in percent; they must add up to exactly 100. 0% means a shuffle never draws it.')->schema($oddsFields('odds'))->columns(5),
                Section::make('Door 24 (Christmas Eve)')->description('Door 24\'s own odds. By default only Rare, Epic or Legendary.')->schema($oddsFields('eve_odds'))->columns(5),
                Section::make('Rules')->schema([
                    Toggle::make('no_duplicates')->label('No reward twice in a calendar'),
                    Toggle::make('allow_greetings')->label('Allow greeting-only rewards')->helperText('Off by default. A shuffle only draws rewards that can be given to the selected audience under Who and which gifts.'),
                    TextInput::make('min.rare')->label('At least this many Rare doors')->numeric()->integer()->minValue(0)->maxValue(24),
                    TextInput::make('min.epic')->label('At least this many Epic doors')->numeric()->integer()->minValue(0)->maxValue(24),
                    TextInput::make('min.legendary')->label('At least this many Legendary doors')->numeric()->integer()->minValue(0)->maxValue(24),
                    TextInput::make('max_value')->label('Budget: the calendar\'s value at most (free days, 0 = none)')->numeric()->minValue(0)
                        ->helperText('Each reward has a value in free days (a day 1, a request 0.3, a percent off 0.3). A shuffle stays under it.'),
                    ...array_map(fn ($type) => TextInput::make('type_caps.' . $type)->label('At most this many: ' . Calendar::TYPES[$type])->numeric()->integer()->minValue(0)->maxValue(24)
                        ->placeholder('No limit'), Rewards::TYPES),
                ])->columns(2),
            ])
            ->modalHeading('Odds and rules')
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data) {
                abort_unless(self::canEdit(), 403);
                try {
                    ChristmasCalendar::saveShuffleSettings($data);
                    Notification::make()->title('Saved')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title('Not saved')->body($e->getMessage())->danger()->persistent()->send();
                }
            });
    }

    /** Preview and Customer's gifts (Overview). */
    private function looks(): array
    {
        return [
            Action::make('preview')->label('Preview')->icon('ri-eye-line')->color('gray')
                ->fillForm(fn () => ['day' => $this->previewDay ?? max(1, min(24, (int) ChristmasCalendar::now()->format('j')))])
                ->schema([Select::make('day')->label('December')->options(array_combine(range(1, 31), range(1, 31)))->required()
                    ->helperText('Which doors are open that day, and what one customer who opened every one of them can expect. Nothing is given.')])
                ->modalSubmitActionLabel('Show')
                ->action(function (array $data) {
                    $day = (int) $data['day'];
                    $this->previewDay = $day >= 1 && $day <= 31 ? $day : null;
                }),
            Action::make('gifts')->label('Customer\'s gifts')->icon('ri-user-search-line')->color('gray')
                ->schema([TextInput::make('customer')->label('Customer')->placeholder('ID or email')->required()->maxLength(190)])
                ->modalSubmitActionLabel('Show')
                ->action(function (array $data) {
                    $who = trim((string) $data['customer']);
                    $user = ctype_digit($who) ? User::find((int) $who) : User::where('email', $who)->first();
                    if ($user === null) {
                        Notification::make()->title('No customer with that ID or email')->warning()->send();

                        return;
                    }
                    $this->giftsFor = (int) $user->id;
                }),
            Action::make('hide')->label('Hide preview and gifts')->icon('ri-close-line')->color('gray')->link()
                ->visible(fn () => $this->previewDay !== null || $this->giftsFor !== null)
                ->action(function () {
                    $this->previewDay = null;
                    $this->giftsFor = null;
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('calendar')->persistTabInQueryString()->tabs([
                Tab::make('Overview')->icon('ri-dashboard-line')->schema([
                    Html::make(fn () => new HtmlString($this->overviewHtml())),
                    Section::make(fn () => 'Preview: December ' . $this->previewDay . ', ' . $this->year())
                        ->visible(fn () => $this->previewDay !== null)
                        ->schema([Html::make(fn () => new HtmlString(CalendarReport::preview(ChristmasCalendar::draft($this->year())['doors'] ?? ChristmasCalendar::plan($this->year()), ChristmasCalendar::rules(), (int) $this->previewDay)))]),
                    Section::make(fn () => 'Customer\'s gifts in ' . $this->year())
                        ->visible(fn () => $this->giftsFor !== null)
                        ->schema([Html::make(fn () => new HtmlString($this->giftsHtml()))]),
                ]),
                Tab::make('Reward Library')->icon('ri-gift-2-line')->schema([
                    Html::make(fn () => new HtmlString(self::styles() . '<p class="xa-line">' . count(ChristmasCalendar::rewards()) . ' reward(s), '
                        . array_sum(Rewards::counts(ChristmasCalendar::rewards())) . ' active. Make, edit, copy and turn off rewards, or install the starter library, on '
                        . '<a class="underline" href="' . e(SeasonsRewards::getUrl()) . '">Christmas rewards</a>.</p>')),
                ]),
                Tab::make('Odds & Rules')->icon('ri-percent-line')->schema([
                    Actions::make([$this->oddsAction()]),
                    Html::make(fn () => new HtmlString($this->oddsHtml())),
                ]),
                Tab::make('Calendar Builder')->icon('ri-layout-grid-line')->schema([
                    Actions::make($this->builderActions()),
                    Html::make(fn () => new HtmlString($this->builderHtml())),
                ]),
            ]),
            // Outside the tabs: Filament renders the page's action modals inside the table, and an inactive tab is hidden (visibility), so its dialogs would be too.
            EmbeddedTable::make(),
        ]);
    }

    /** What the chosen customer got this year, when, on which subscription, the discount, and where it is all kept. */
    private function giftsHtml(): string
    {
        $user = $this->giftsFor !== null ? User::find($this->giftsFor) : null;
        if ($user === null) {
            return '<p>The customer is gone.</p>';
        }
        $year = $this->year();

        return CalendarReport::gifts($user, $year, ChristmasCalendar::opened($user, $year), ChristmasCalendar::discountStatus($user), ChristmasCalendar::rewardHistory($user));
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function () {
                $counts = ChristmasCalendar::openedCounts($this->year())['doors'];
                $rows = [];
                foreach (ChristmasCalendar::draft($this->year())['doors'] ?? ChristmasCalendar::plan($this->year()) as $day => $door) {
                    $rows['d' . $day] = $door + ['day' => $day, 'opened' => $counts[$day] ?? 0];
                }

                return $rows;
            })
            ->paginated(false)
            ->columns([
                TextColumn::make('day')->label('Door'),
                TextColumn::make('type')->label('Gift')->state(fn (array $record) => (($record['name'] ?? '') !== '' ? $record['name'] . ': ' : '') . CalendarReport::giftText($record, ChristmasCalendar::rules()['off']))->badge()
                    ->color(fn (array $record) => in_array($record['type'], ChristmasCalendar::rules()['off'], true) ? 'gray'
                        : match ($record['type']) { 'days' => 'success', 'requests' => 'info', 'discount' => 'warning', 'friend', 'code' => 'primary', 'surprise', 'random' => 'danger', default => 'gray' }),
                TextColumn::make('text')->label('Text the customer sees')->wrap(),
                TextColumn::make('opened')->label('Opened'),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('ri-pencil-line')
                    ->visible(fn (array $record) => $this->editable() && in_array((int) $record['day'], ChristmasCalendar::changeableDays($this->year()), true))
                    ->fillForm(fn (array $record) => array_intersect_key($record, array_flip(['type', 'amount', 'rarity', 'text', 'choices', 'image', 'link', 'link_text']))
                        + ['choices' => [['type' => 'days', 'amount' => 1, 'weight' => 70], ['type' => 'requests', 'amount' => 2, 'weight' => 30]]])
                    ->schema([
                        Select::make('type')->label('Gift')->options(Calendar::TYPES)->required()->live(),
                        self::amountField('amount', fn ($get) => $get('type'))
                            ->hidden(fn ($get) => in_array($get('type'), Calendar::NOT_GIFTS, true)),
                        self::rarityField()->hidden(fn ($get) => in_array($get('type'), ['surprise', 'random'], true)),
                        Repeater::make('choices')->label('The gifts it draws from')
                            ->helperText('One is drawn each time a customer opens the door. Weight: the higher, the more often (e.g. 70, 25 and 5).')
                            ->schema(self::choiceFields())
                            ->columns(4)->minItems(2)->maxItems(6)->defaultItems(2)
                            ->visible(fn ($get) => $get('type') === 'surprise'),
                        Textarea::make('text')->label('Text the customer sees')->maxLength(300)->rows(2),
                        FileUpload::make('image')->label('Picture (optional)')->image()
                            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
                            ->disk('public')->directory(Calendar::IMAGE_DIR)->visibility('public')->maxSize(2048),
                        TextInput::make('link')->label('Link (optional)')->url()->maxLength(500)->placeholder('https://')->live(onBlur: true),
                        TextInput::make('link_text')->label('Text on the link')->maxLength(60)->placeholder('Open')
                            ->visible(fn ($get) => trim((string) $get('link')) !== ''),
                    ])
                    ->modalHeading(fn (array $record) => 'Door ' . $record['day'] . ', ' . $this->year() . ' (draft)')
                    ->modalSubmitActionLabel('Save')
                    ->action(function (array $record, array $data) {
                        abort_unless($this->editable(), 403);
                        try {
                            abort_unless(in_array((int) $record['day'], ChristmasCalendar::changeableDays($this->year()), true), 403);
                            ChristmasCalendar::saveDraftDoor($this->year(), (int) $record['day'], self::doorFromForm($data));
                            Notification::make()->title('Saved in the draft')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title('Not saved')->body('Check the gift, the amounts and the link (http or https).')->danger()->send();
                        }
                        $this->resetTable();
                    }),
            ]);
    }

    /** The amount of a gift: days, requests or percent. */
    private static function amountField(string $name, callable $type): TextInput
    {
        return TextInput::make($name)->label(fn ($get) => match ($type($get)) {
            'days' => 'Days', 'requests' => 'Requests (for ' . Calendar::REQUEST_DAYS . ' days)', 'discount', 'friend', 'code' => 'Percent off', default => 'Amount',
        })->numeric()->integer()->minValue(1)
            ->maxValue(fn ($get) => in_array($type($get), Calendar::PERCENT, true) ? 100 : 365)
            ->required(fn ($get) => !in_array($type($get), Calendar::NOT_GIFTS, true));
    }

    /** One gift a surprise or the gift pool draws from: kind, amount, weight and rarity. */
    private static function choiceFields(): array
    {
        return [
            Select::make('type')->label('Gift')->options(array_diff_key(Calendar::TYPES, ['surprise' => 1, 'random' => 1]))->required()->live(),
            self::amountField('amount', fn ($get) => $get('type'))->hidden(fn ($get) => $get('type') === 'note'),
            TextInput::make('weight')->label('Weight')->numeric()->integer()->minValue(1)->maxValue(100)->default(10)->required(),
            self::rarityField(),
        ];
    }

    /** A form's repeater rows as gifts to draw from (a hidden amount is 0). */
    private static function choicesFromForm(mixed $rows): array
    {
        return array_values(array_map(fn ($c) => ['type' => (string) ($c['type'] ?? ''), 'amount' => (int) ($c['amount'] ?? 0), 'weight' => (int) ($c['weight'] ?? 0), 'rarity' => (string) ($c['rarity'] ?? '')],
            is_array($rows) ? array_filter($rows, 'is_array') : []));
    }

    /** Automatic (from the gift's size) or a chosen rarity. */
    private static function rarityField(): Select
    {
        return Select::make('rarity')->label('Rarity')->options(Calendar::RARITIES)->placeholder('Automatic')
            ->helperText('Automatic: bigger gifts are rarer.');
    }

    /** The form's values as a door (a hidden amount is 0; an upload is its path). */
    private static function doorFromForm(array $data): array
    {
        $image = $data['image'] ?? null;
        if (is_array($image)) {
            $image = reset($image) ?: null;
        }
        $choices = self::choicesFromForm($data['choices'] ?? []);

        return ['type' => (string) ($data['type'] ?? ''), 'amount' => (int) ($data['amount'] ?? 0), 'rarity' => (string) ($data['rarity'] ?? ''), 'text' => (string) ($data['text'] ?? ''),
            'choices' => $choices, 'image' => is_string($image) ? $image : '', 'link' => (string) ($data['link'] ?? ''), 'link_text' => (string) ($data['link_text'] ?? '')];
    }
}
