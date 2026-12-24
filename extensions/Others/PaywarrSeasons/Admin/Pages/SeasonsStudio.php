<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages;

use App\Models\Service;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrSeasons\Admin\InPaywarrMenu;
use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;
use Paymenter\Extensions\Others\PaywarrSeasons\Draw;
use Paymenter\Extensions\Others\PaywarrSeasons\Ledger;
use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;
use Paymenter\Extensions\Others\PaywarrSeasons\Rewards;
use Paymenter\Extensions\Others\PaywarrSeasons\Simulation;
use Throwable;

/**
 * Calendar Studio: the Christmas calendar from first idea to following it, on one page: start, gifts, doors, look,
 * test, publish. It works on the draft and through ChristmasCalendar only, so nothing here is a second calendar:
 * customers see a change when the draft is published, and opened doors never change. The test gives nothing.
 */
class SeasonsStudio extends Page
{
    use InPaywarrMenu;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-gift-2-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr: Mail and offers';

    protected static ?int $navigationSort = 1289;

    protected static ?string $navigationLabel = 'Calendar Studio';

    protected static ?string $title = 'Calendar Studio';

    protected static ?string $slug = 'paywarr-seasons-studio';

    protected string $view = 'paywarr-seasons::studio';

    public const STEPS = ['start' => 'Start', 'gifts' => 'Gifts', 'doors' => 'Doors', 'look' => 'Look', 'test' => 'Test', 'publish' => 'Publish'];

    /** How generous a new calendar is: what it is worth to one customer at most, in free days, and its odds. */
    public const GENEROSITY = [
        'modest' => ['Modest', 'Mostly small gifts, one better door before Christmas.', ['max_value' => 40, 'odds' => ['common' => 72, 'uncommon' => 22, 'rare' => 6, 'epic' => 0, 'legendary' => 0], 'min' => ['rare' => 1]]],
        'generous' => ['Generous', 'A good gift every few days. The usual choice.', ['max_value' => 75, 'odds' => Rewards::DEFAULT_ODDS, 'min' => ['rare' => 3]]],
        'lavish' => ['Lavish', 'Big gifts often. Test what it can cost before you publish.', ['max_value' => 0, 'odds' => ['common' => 30, 'uncommon' => 32, 'rare' => 24, 'epic' => 11, 'legendary' => 3], 'min' => ['rare' => 5, 'epic' => 1]]],
    ];

    #[Url]
    public string $step = 'start';

    #[Url]
    public ?int $year = null;

    /** The door being edited, and its form. */
    public ?int $day = null;

    public array $door = [];

    /** Who opens doors besides paying customers: trial, free, everyone. */
    public array $who = [];

    public bool $catchUp = true;

    public bool $eveRare = false;

    public array $kinds = [];

    /** Limits being tried out: rows by gift, and the promise. Real doors follow them after useLimits(). */
    public array $stock = [];

    public array $each = [];

    public ?string $budget = null;

    public string $promise = '';

    public int $promiseDay = 20;

    public string $instead = 'note';

    public array $crowd = ['customers' => 200, 'turnout' => 70, 'subscribers' => 100];

    public int $seed = 24;

    public ?array $result = null;

    public int $lookDay = 24;

    public string $device = 'desktop';

    public function mount(): void
    {
        $now = (int) ChristmasCalendar::now()->format('Y');
        $this->year = in_array($this->year, [$now, $now + 1], true) ? $this->year : $now;
        $this->step = isset(self::STEPS[$this->step]) ? $this->step : 'start';
        $rules = ChristmasCalendar::rules();
        $this->who = array_keys(array_filter(array_intersect_key($rules, ['trial' => 1, 'free' => 1, 'everyone' => 1])));
        [$this->catchUp, $this->eveRare] = [$rules['catch_up'], $rules['eve_rare']];
        $this->kinds = array_values(array_diff(self::giftTypes(), $rules['off']));
        $limits = ChristmasCalendar::testLimits();
        [$this->stock, $this->each, $this->instead] = [$limits['stock'], $limits['each'], $limits['instead']];
        $this->budget = $limits['budget'] > 0 ? (string) $limits['budget'] : null;
        [$this->promise, $this->promiseDay] = [$limits['promise']['rarity'] ?? '', $limits['promise']['day'] ?? 20];
        $people = Service::where('status', Service::STATUS_ACTIVE)->distinct()->count('user_id');
        $this->crowd['customers'] = max(1, min(5000, $people > 20 ? $people : 200));
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /** The view has its own heading. */
    public function getHeading(): string
    {
        return '';
    }

    public static function giftTypes(): array
    {
        return array_values(array_diff(array_keys(Calendar::TYPES), Calendar::NOT_GIFTS));
    }

    private function allow(): void
    {
        abort_unless(self::canEdit(), 403);
    }

    private function tell(string $title, bool $good = true, ?string $body = null): void
    {
        $note = Notification::make()->title(PaywarrSeasons::t($title))->body($body);
        ($good ? $note->success() : $note->danger()->persistent())->send();
    }

    /** Changes something, or says why not. */
    private function attempt(callable $change, string $done): void
    {
        $this->allow();
        try {
            $change();
            $this->result = null;
            $this->tell($done);
        } catch (Throwable $e) {
            $this->tell('Not saved', false, $e instanceof \InvalidArgumentException || $e instanceof \RuntimeException ? $e->getMessage() : null);
        }
    }

    public function go(string $step): void
    {
        $this->step = isset(self::STEPS[$step]) ? $step : $this->step;
    }

    public function updatedYear(): void
    {
        $now = (int) ChristmasCalendar::now()->format('Y');
        $this->year = max($now, min($now + 1, (int) $this->year));
        [$this->day, $this->door, $this->result] = [null, [], null];
    }

    /** A new draft: drawn from the reward library, or a copy of the plan of the year before. */
    public function begin(string $how): void
    {
        $this->attempt(function () use ($how) {
            $year = (int) $this->year;
            if ($how === 'copy') {
                ChristmasCalendar::copyIntoDraft($year - 1, $year);
            } elseif ($how === 'ready') {
                ChristmasCalendar::copyIntoDraft(null, $year);
            } else {
                $settings = self::GENEROSITY[$how][2] ?? throw new \InvalidArgumentException('Unknown start.');
                ChristmasCalendar::shuffleDraft($year, null, $settings + ChristmasCalendar::shuffleSettings());
            }
            $this->step = 'doors';
        }, 'The draft is ready');
    }

    public function saveWho(): void
    {
        $this->attempt(function () {
            $rules = ChristmasCalendar::rules();
            ChristmasCalendar::saveRules(['trial' => in_array('trial', $this->who, true), 'free' => in_array('free', $this->who, true), 'everyone' => in_array('everyone', $this->who, true),
                'catch_up' => $this->catchUp, 'eve_rare' => $this->eveRare, 'off' => array_values(array_diff(self::giftTypes(), $this->kinds))] + $rules);
        }, 'Saved');
    }

    public function pick(int $day): void
    {
        $door = $this->doors()[$day] ?? null;
        if ($door === null) {
            return;
        }
        $this->day = $day;
        $this->door = ['type' => $door['type'], 'amount' => (int) ($door['amount'] ?? 0), 'rarity' => (string) ($door['rarity'] ?? ''), 'text' => (string) ($door['text'] ?? ''),
            'choices' => array_map(fn ($c) => ['type' => $c['type'], 'amount' => (int) $c['amount'], 'weight' => (int) $c['weight'], 'rarity' => (string) ($c['rarity'] ?? '')], $door['choices'] ?? [])];
        $this->resetErrorBag();
    }

    /** A new surprise starts with two gifts, the fewest it can have. */
    public function updatedDoorType(string $type): void
    {
        if ($type === 'surprise' && ($this->door['choices'] ?? []) === []) {
            $this->door['choices'] = [['type' => 'days', 'amount' => 1, 'weight' => 70, 'rarity' => ''], ['type' => 'days', 'amount' => 7, 'weight' => 30, 'rarity' => '']];
        }
    }

    public function addChoice(): void
    {
        if (count($this->door['choices'] ?? []) < 6) {
            $this->door['choices'][] = ['type' => 'days', 'amount' => 1, 'weight' => 10, 'rarity' => ''];
        }
    }

    public function dropChoice(int $i): void
    {
        unset($this->door['choices'][$i]);
        $this->door['choices'] = array_values($this->door['choices'] ?? []);
    }

    public function saveDoor(): void
    {
        $this->attempt(function () {
            $day = $this->changeable((int) $this->day);
            $was = $this->doors()[$day];
            $new = ['type' => (string) ($this->door['type'] ?? ''), 'amount' => (int) ($this->door['amount'] ?? 0), 'rarity' => (string) ($this->door['rarity'] ?? ''), 'text' => mb_substr((string) ($this->door['text'] ?? ''), 0, 300)];
            if ($new['type'] === 'surprise') {
                $new['choices'] = array_map(fn ($c) => ['type' => (string) ($c['type'] ?? ''), 'amount' => (int) ($c['amount'] ?? 0), 'weight' => (int) ($c['weight'] ?? 0), 'rarity' => (string) ($c['rarity'] ?? '')], array_values($this->door['choices'] ?? []));
            }
            // A gift from the library keeps its name and picture only while it is that gift.
            $same = $new['type'] === $was['type'] && ($new['type'] === 'surprise' || $new['amount'] === (int) ($was['amount'] ?? 0));
            $door = $new + ($same ? $was : array_intersect_key($was, ['image' => 1, 'link' => 1, 'link_text' => 1]));
            if (!Calendar::valid($door)) {
                throw new \InvalidArgumentException(PaywarrSeasons::t('Check the amount. A surprise needs 2 to 6 gifts, each with a weight from 1 to 100.'));
            }
            ChristmasCalendar::saveDraftDoor((int) $this->year, $day, $door);
        }, 'Saved in the draft');
    }

    public function drawAgain(?int $day = null): void
    {
        $this->attempt(fn () => ChristmasCalendar::shuffleDraft((int) $this->year, $day), 'New gifts are drawn');
        if ($day !== null) {
            $this->pick($day);
        }
    }

    public function lock(int $day): void
    {
        $this->attempt(fn () => ChristmasCalendar::lockDoor((int) $this->year, $this->changeable($day), !in_array($day, $this->draft()['locked'] ?? [], true)), 'Saved in the draft');
    }

    public function swap(int $a, int $b): void
    {
        $this->attempt(fn () => ChristmasCalendar::swapDraftDoors((int) $this->year, $a, $b), 'The doors changed places');
        $this->pick($b);
    }

    public function limit(string $key): void
    {
        if (preg_match('/^\w+:\d+$/', $key)) {
            $this->stock[$key] ??= null;
        }
    }

    public function unlimit(string $key): void
    {
        unset($this->stock[$key], $this->each[$key]);
    }

    public function runTest(bool $again = false): void
    {
        $this->allow();
        $this->crowd = ['customers' => max(1, min(5000, (int) ($this->crowd['customers'] ?? 200))), 'turnout' => max(1, min(100, (int) ($this->crowd['turnout'] ?? 70))), 'subscribers' => max(0, min(100, (int) ($this->crowd['subscribers'] ?? 100)))];
        $this->seed = $again ? random_int(1, 999999) : max(1, min(999999, $this->seed));
        ChristmasCalendar::saveTestLimits($limits = $this->limits());
        $rules = ChristmasCalendar::rules();
        $run = Simulation::run($this->doors(), $rules, $limits, $this->crowd, $this->seed);
        $this->result = $run + ['advice' => Simulation::advice($this->doors(), $rules, $limits, $run)];
    }

    /** The limits as the fields have them. */
    private function limits(): array
    {
        return Draw::limits(['stock' => $this->stock, 'each' => $this->each, 'budget' => is_numeric($this->budget) ? $this->budget : 0,
            'promise' => ['rarity' => $this->promise, 'day' => $this->promiseDay], 'instead' => $this->instead]);
    }

    /** Real doors follow limits from now on (Ledger), or open the way they did before. */
    public function followLimits(bool $on): void
    {
        $this->attempt(function () use ($on) {
            if (!$on) {
                Ledger::switchOff();
            } elseif ($problems = Ledger::switchOn()['problems']) {
                throw new \RuntimeException(PaywarrSeasons::t('Some opened doors could not be read, so nothing changed: :list', ['list' => implode('; ', array_slice($problems, 0, 5))]));
            }
        }, $on ? 'Limits are on' : 'Limits are off');
    }

    /** The tested limits become the year's real ones. */
    public function useLimits(): void
    {
        $this->attempt(function () {
            if (!Ledger::on()) {
                throw new \RuntimeException(PaywarrSeasons::t('Turn limits on first.'));
            }
            ChristmasCalendar::saveTestLimits($limits = $this->limits());
            Ledger::saveLimits((int) $this->year, $limits);
        }, 'The calendar follows these limits');
    }

    public function publish(): void
    {
        $this->attempt(fn () => ChristmasCalendar::publishDraft((int) $this->year), 'Published');
    }

    public function discard(): void
    {
        $this->attempt(fn () => ChristmasCalendar::discardDraft((int) $this->year), 'The draft is gone. Customers keep the published calendar.');
        [$this->day, $this->door] = [null, []];
    }

    private function changeable(int $day): int
    {
        return in_array($day, ChristmasCalendar::changeableDays((int) $this->year), true) ? $day : throw new \InvalidArgumentException(PaywarrSeasons::t('This door is open or its day has come. It stays as it is.'));
    }

    private function draft(): ?array
    {
        return ChristmasCalendar::draft((int) $this->year);
    }

    private function doors(): array
    {
        return $this->draft()['doors'] ?? ChristmasCalendar::plan((int) $this->year);
    }

    /** What a free day is worth: the average price per day of the active subscriptions in the currency most of them have. @return array{price: float, code: string}|null */
    private static function dayPrice(): ?array
    {
        try {
            $rows = Service::with('plan')->where('status', Service::STATUS_ACTIVE)->where('price', '>', 0)->limit(1000)->get()
                ->groupBy('currency_code')->sortByDesc(fn ($group) => $group->count())->first();
            $days = ['day' => 1, 'week' => 7, 'month' => 30.44, 'year' => 365.25];
            $prices = $rows?->map(fn ($s) => isset($days[$s->plan?->billing_unit]) ? $s->price / max(1, $s->plan->billing_period) / $days[$s->plan->billing_unit] : null)->filter();

            return $prices?->isNotEmpty() ? ['price' => (float) $prices->avg(), 'code' => (string) $rows->first()->currency_code] : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    protected function getViewData(): array
    {
        $year = (int) $this->year;
        $draft = $this->draft();
        $plan = ChristmasCalendar::plan($year);
        $doors = $draft['doors'] ?? $plan;
        $rules = ChristmasCalendar::rules();
        $counts = $this->step === 'publish' || $this->step === 'start' ? ChristmasCalendar::openedCounts($year) : null;

        $follows = $this->step === 'publish' && Ledger::on();

        return ['follows' => $follows, 'real' => $follows ? Ledger::limits($year) : null, 'left' => $follows ? Ledger::left($year) : [], 'tried' => $this->limits(), 'draft' => $draft, 'plan' => $plan, 'doors' => $doors, 'rules' => $rules, 'counts' => $counts, 'mayEdit' => self::canEdit(), 'on' => ChristmasCalendar::enabled(),
            'changeable' => ChristmasCalendar::changeableDays($year), 'own' => in_array($year, ChristmasCalendar::planYears(), true), 'now' => ChristmasCalendar::now(),
            'changed' => $draft === null ? [] : array_keys(array_filter($doors, fn ($door, $day) => Calendar::clean($door) != Calendar::clean($plan[$day]), ARRAY_FILTER_USE_BOTH)),
            'worth' => Rewards::value($doors), 'library' => $this->step === 'gifts' ? array_filter(ChristmasCalendar::rewards(), fn ($r) => $r['active'] ?? true) : [], 'dayPrice' => $this->step === 'test' ? self::dayPrice() : null];
    }
}
