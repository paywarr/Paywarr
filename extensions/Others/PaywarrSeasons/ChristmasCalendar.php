<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

use App\Events\InvoiceItem\Creating as InvoiceItemCreating;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/**
 * The Christmas calendar in the shop: /christmas-calendar, a menu item and a
 * dashboard card in December, the gifts, and the discount on the next
 * invoice. Who opens doors is chosen on the admin page (rules()): customers
 * with a paid, active Paywarr subscription, and if chosen also trials, free
 * access and gift cards, only some products, or everyone with an account.
 *
 * Stored in Paymenter's properties table:
 *   the plan of a year    model "paywarr-seasons" 0, key "calendar-plan-<year>"
 *                         ("calendar-plan": the plan from before plans per year)
 *   who and which gifts   model "paywarr-seasons" 0, key "calendar-rules"
 *   reward library, odds and the shuffle's rules, a year's draft
 *                         model "paywarr-seasons" 0, keys "calendar-rewards",
 *                         "calendar-shuffle" and "calendar-draft-<year>"
 *   doors a customer opened  on the user, key "seasons_calendar_<year>"
 *   a discount            on the user, key "seasons_calendar_discount"
 *                         (waiting, or used: then with the invoice it went on)
 */
class ChristmasCalendar
{
    public const PLAN_KEY = 'calendar-plan';

    public const RULES_KEY = 'calendar-rules';

    public const OPENED_KEY = 'seasons_calendar_';

    public const DISCOUNT_KEY = 'seasons_calendar_discount';

    /** The reward library (Rewards), the shuffle's odds and rules, and a year's draft ("calendar-draft-<year>"). */
    public const REWARDS_KEY = 'calendar-rewards';

    public const SETTINGS_KEY = 'calendar-shuffle';

    public const DRAFT_KEY = 'calendar-draft';

    /** Limits being tried out in the Studio (testLimits). */
    public const LIMITS_KEY = 'calendar-test-limits';

    /** The limits real doors follow once the ledger is on (Ledger), per year. */
    public const REAL_LIMITS_KEY = 'calendar-limits';

    private const ICONS = ['days' => '📅', 'requests' => '🎬', 'discount' => '🏷️', 'friend' => '🎁', 'code' => '🎟️', 'surprise' => '🎲', 'note' => '⭐'];

    private static ?PaywarrSeasons $extension = null;

    private static bool $registered = false;

    /** From PaywarrSeasons::boot(): the page, the menu item, the card and the discount. */
    public static function register(PaywarrSeasons $extension): void
    {
        self::$extension = $extension;
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        View::addNamespace('paywarr-seasons', __DIR__ . '/resources/views');
        Route::get('/paywarr-seasons/lights/{version}/{file}', [NorthernLights::class, 'file'])->where('version', '[a-f0-9]{16}')->name('seasons.lights.file');
        Route::middleware(['web', 'auth'])->group(function () {
            Route::get('/christmas-calendar/preview/{year}/{day}', [NorthernLights::class, 'preview'])->whereNumber(['year', 'day'])->name('seasons.calendar.preview');
            Route::get('/christmas-calendar', [self::class, 'page'])->name('seasons.calendar');
            Route::post('/christmas-calendar/open/{day}', [self::class, 'openDoor'])
                ->whereNumber('day')->middleware('throttle:20,1,paywarr-seasons-calendar')->name('seasons.calendar.open');
        });

        Event::listen('navigation.dashboard', fn () => [
            'name' => PaywarrSeasons::t('Christmas calendar'),
            'route' => 'seasons.calendar',
            'icon' => 'ri-gift',
            'priority' => 25,
            'condition' => Auth::check() && self::showFor(Auth::user()),
        ]);
        Event::listen('pages.dashboard', fn () => self::card());

        // The next invoice of a customer with a discount from a door is cheaper, once. Never stops the invoice.
        Event::listen(InvoiceItemCreating::class, function (InvoiceItemCreating $event) {
            try {
                self::discountItem($event->invoiceItem);
            } catch (Throwable $e) {
                Log::warning('Paywarr Seasons: Christmas calendar discount not given: ' . $e->getMessage());
            }
        });
    }

    public static function enabled(): bool
    {
        return self::$extension !== null && filter_var(self::$extension->config('calendar') ?? false, FILTER_VALIDATE_BOOLEAN)
            && class_exists(Paywarr::class);
    }

    /** One of a setting's known values; the first when it is not set. @param list<string> $values */
    public static function setting(string $name, array $values): string
    {
        $value = (string) (self::$extension?->config($name) ?? '');

        return in_array($value, $values, true) ? $value : $values[0];
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', PaywarrSeasons::zone());
    }

    /** Whether the menu item and the card show: on, December, someone who may open doors. Kept 5 minutes. */
    private static function showFor(?User $user): bool
    {
        if (!$user || !self::enabled() || !Calendar::isOpen(self::now())) {
            return false;
        }
        $rules = self::rules();

        return (bool) Cache::remember('seasons:calendar-for:' . $user->id . ':' . md5((string) json_encode($rules)), 300, fn () => self::mayOpen($user, $rules));
    }

    /* ---------------- stored ---------------- */

    /**
     * The plan of a year (this year by default): its own, else the newest
     * earlier year's, else the plan from before plans per year, else the
     * ready plan. So a plan carries on into the next December until that
     * year gets its own.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function plan(?int $year = null): array
    {
        $year ??= (int) self::now()->format('Y');
        $years = array_filter(self::planYears(), fn (int $y) => $y <= $year);

        return Calendar::plan(self::storeGet($years ? self::PLAN_KEY . '-' . max($years) : self::PLAN_KEY));
    }

    /** The years with a plan of their own. @return int[] */
    public static function planYears(): array
    {
        try {
            $keys = Property::where('model_type', 'paywarr-seasons')->where('model_id', 0)->where('key', 'like', self::PLAN_KEY . '-%')->pluck('key')->all();
        } catch (Throwable $e) {
            return [];
        }
        $years = array_map(fn ($key) => (int) substr((string) $key, strlen(self::PLAN_KEY) + 1), $keys);

        return array_values(array_filter($years, fn (int $y) => $y >= 2000 && $y <= 2100));
    }

    /** Saves one door of a year's plan (this year by default). */
    public static function saveDoor(int $day, array $door, ?int $year = null): void
    {
        if (!isset(Calendar::READY_PLAN[$day]) || !Calendar::valid($door)) {
            throw new \InvalidArgumentException('Not a valid door.');
        }
        $year ??= (int) self::now()->format('Y');
        $plan = self::plan($year);
        $plan[$day] = Calendar::clean($door);
        self::storePut(self::PLAN_KEY . '-' . $year, $plan);
    }

    /** A year's plan becomes a copy of another year's (or the ready plan, with $from null). */
    public static function copyPlan(?int $from, int $to): void
    {
        self::storePut(self::PLAN_KEY . '-' . $to, $from === null ? Calendar::plan(null) : self::plan($from));
    }

    /** @return array{trial: bool, free: bool, everyone: bool, products: int[], off: string[], catch_up: bool, eve_rare: bool} */
    public static function rules(): array
    {
        return Calendar::rules(self::storeGet(self::RULES_KEY));
    }

    /** Saves who and which gifts; the gift pool stays unless $rules has one. */
    public static function saveRules(array $rules): void
    {
        self::storePut(self::RULES_KEY, Calendar::rules($rules + ['pool' => self::rules()['pool']]));
    }

    /** Saves the gift pool (Random doors and "Shuffle" draw from it). */
    public static function savePool(array $pool): void
    {
        if (!Calendar::validPool($pool)) {
            throw new \InvalidArgumentException('Not a valid gift pool.');
        }
        self::storePut(self::RULES_KEY, Calendar::rules(['pool' => $pool] + self::rules()));
    }

    /**
     * "Shuffle" for a year's plan: new gifts from the pool behind the doors
     * no customer opened yet (and not behind greeting-only doors with
     * $keepGreetings). $perCustomer: Random doors; else gifts drawn now.
     *
     * @return array{shuffled: int, kept: int}
     */
    public static function shufflePlan(int $year, bool $perCustomer, bool $keepGreetings): array
    {
        $plan = self::plan($year);
        $counts = self::openedCounts($year)['doors'];
        $days = array_values(array_filter(array_keys($plan), fn (int $day) => ($counts[$day] ?? 0) === 0 && !($keepGreetings && $plan[$day]['type'] === 'note')));
        $plan = Calendar::shuffle($plan, self::rules(), $days, $perCustomer, fn (int $min, int $max) => random_int($min, $max));
        self::storePut(self::PLAN_KEY . '-' . $year, array_map(fn (array $door) => Calendar::clean($door), $plan));

        return ['shuffled' => count($days), 'kept' => 24 - count($days)];
    }

    /** A year's plan (this year by default) is the ready plan again. */
    public static function useReadyPlan(?int $year = null): void
    {
        self::copyPlan(null, $year ?? (int) self::now()->format('Y'));
    }

    /* ---------------- reward library, odds and the draft (V2) ---------------- */

    /** @return array<string, array<string, mixed>> the reward library, by id (empty until the starter library is installed or a reward is made) */
    public static function rewards(): array
    {
        $library = [];
        foreach ((array) self::storeGet(self::REWARDS_KEY) as $reward) {
            if (is_array($reward) && ($clean = Rewards::clean($reward)) !== null) {
                $library[$clean['id']] = $clean;
            }
        }

        return $library;
    }

    /** Adds the starter rewards the library doesn't have; never changes one the admin has. @return int how many were added */
    public static function installStarter(): int
    {
        [$library, $added] = Rewards::install(self::rewards());
        if ($added > 0) {
            self::storePut(self::REWARDS_KEY, $library);
        }

        return $added;
    }

    /** Saves a reward: a new one gets an id from its name, an existing one keeps its id. Planned and given doors keep their copy. */
    public static function saveReward(array $reward): array
    {
        $library = self::rewards();
        $id = (string) ($reward['id'] ?? '');
        if (!isset($library[$id])) {
            $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) ($reward['name'] ?? 'reward'))), '-') ?: 'reward';
            $id = substr($base, 0, 50) . '-' . strtolower(substr(bin2hex(random_bytes(3)), 0, 5));
        }
        $clean = Rewards::clean(['id' => $id] + $reward);
        if ($clean === null) {
            throw new \InvalidArgumentException('Not a valid reward.');
        }
        $library[$id] = $clean;
        self::storePut(self::REWARDS_KEY, $library);

        return $clean;
    }

    /** A copy of a reward with a new id, active. */
    public static function duplicateReward(string $id): array
    {
        $reward = self::rewards()[$id] ?? throw new \InvalidArgumentException('No such reward.');

        return self::saveReward(['id' => '', 'name' => mb_substr($reward['name'] . ' (copy)', 0, 80), 'active' => true] + $reward);
    }

    /** Turns a reward on or off: shuffles draw only active rewards. */
    public static function setRewardActive(string $id, bool $active): void
    {
        $reward = self::rewards()[$id] ?? throw new \InvalidArgumentException('No such reward.');
        self::saveReward(['active' => $active] + $reward);
    }

    /** The shuffle's odds and rules (Rewards::settings). */
    public static function shuffleSettings(): array
    {
        return Rewards::settings(self::storeGet(self::SETTINGS_KEY));
    }

    /** Saves the odds and rules; throws with the reason when the odds don't add up to 100%. */
    public static function saveShuffleSettings(array $settings): void
    {
        foreach (['odds' => 'Doors 1 to 23', 'eve_odds' => 'Door 24'] as $key => $where) {
            if (($problem = Rewards::oddsProblem($settings[$key] ?? null)) !== null) {
                throw new \InvalidArgumentException($where . ': ' . $problem);
            }
        }
        self::storePut(self::SETTINGS_KEY, Rewards::settings($settings));
    }

    /**
     * The doors a publish (or a shuffle) may change in a year: none a
     * customer opened, and in this year's December only those whose day has
     * not come yet. Years that are over: none.
     *
     * @return int[]
     */
    public static function changeableDays(int $year): array
    {
        $now = self::now();
        $thisYear = (int) $now->format('Y');
        if ($year < $thisYear) {
            return [];
        }
        $counts = self::openedCounts($year)['doors'];
        $today = $year === $thisYear && (int) $now->format('n') === 12 ? (int) $now->format('j') : 0;

        return array_values(array_filter(range(1, 24), fn (int $day) => ($counts[$day] ?? 0) === 0 && $day > $today));
    }

    /** The year's draft: doors, locked doors and the last shuffle's notes; null when there is none. */
    public static function draft(int $year): ?array
    {
        $stored = self::storeGet(self::DRAFT_KEY . '-' . $year);
        if (!is_array($stored) || !is_array($stored['doors'] ?? null)) {
            return null;
        }

        return ['doors' => Calendar::plan($stored['doors']), 'locked' => array_values(array_intersect(range(1, 24), array_map('intval', (array) ($stored['locked'] ?? [])))),
            'notes' => array_values(array_map('strval', (array) ($stored['notes'] ?? [])))];
    }

    private static function draftOrPlan(int $year): array
    {
        return self::draft($year) ?? ['doors' => self::plan($year), 'locked' => [], 'notes' => []];
    }

    private static function putDraft(int $year, array $draft): void
    {
        self::storePut(self::DRAFT_KEY . '-' . $year, ['doors' => array_map(fn (array $door) => Calendar::clean($door), $draft['doors']),
            'locked' => array_values(array_unique($draft['locked'])), 'notes' => $draft['notes']]);
    }

    /**
     * Shuffle into the draft: every door (or only $day) that is not locked
     * and may still change gets a reward from the library, by the odds and
     * rules. Nothing reaches customers until the draft is published.
     *
     * @param  ?array  $settings  odds and rules for this shuffle only; null: the saved ones
     * @return array{shuffled: int, notes: string[]}
     */
    public static function shuffleDraft(int $year, ?int $day = null, ?array $settings = null): array
    {
        $draft = self::draftOrPlan($year);
        $changeable = self::changeableDays($year);
        // A draft can outlive midnight. Count the actual frozen gifts against the limits.
        $draft['doors'] = array_diff_key(self::plan($year), array_flip($changeable)) + $draft['doors'];
        $days = array_values(array_diff($changeable, $draft['locked']));
        if ($day !== null) {
            $days = array_values(array_intersect($days, [$day]));
        }
        if ($days === []) {
            throw new \RuntimeException($day !== null ? 'Door ' . $day . ' is locked, opened by a customer or its day has come: it stays as it is.' : 'No door can change: all are locked, opened or their day has come.');
        }
        $library = self::rewards();
        // Install the ten new starter gifts on existing starter libraries, without
        // overwriting saved rewards or changing any published door.
        if ($library === [] || array_filter(array_keys($library), fn ($id) => str_starts_with($id, 'starter-note-'))) {
            self::installStarter();
            $library = self::rewards();
        }
        $done = Rewards::shuffle($library, $settings !== null ? Rewards::settings($settings) : self::shuffleSettings(), $draft['doors'], $days, fn (int $min, int $max) => random_int($min, $max), self::rules());
        self::putDraft($year, ['doors' => $done['doors'], 'notes' => $done['notes']] + $draft);

        return ['shuffled' => count($days), 'notes' => $done['notes']];
    }

    /** Locks or unlocks a door of the draft: a shuffle leaves a locked door as it is. */
    public static function lockDoor(int $year, int $day, bool $locked): void
    {
        $draft = self::draftOrPlan($year);
        $draft['locked'] = $locked ? array_merge($draft['locked'], [$day]) : array_values(array_diff($draft['locked'], [$day]));
        self::putDraft($year, $draft);
    }

    /** Changes one door of the draft (Edit). */
    public static function saveDraftDoor(int $year, int $day, array $door): void
    {
        if (!isset(Calendar::READY_PLAN[$day]) || !Calendar::valid($door)) {
            throw new \InvalidArgumentException('Not a valid door.');
        }
        $draft = self::draftOrPlan($year);
        $draft['doors'][$day] = Calendar::clean($door);
        self::putDraft($year, $draft);
    }

    /** Two doors of the draft change places, gift and text; only doors that may still change. */
    public static function swapDraftDoors(int $year, int $a, int $b): void
    {
        if ($a === $b || array_diff([$a, $b], self::changeableDays($year))) {
            throw new \InvalidArgumentException('These doors cannot change places.');
        }
        $draft = self::draftOrPlan($year);
        [$draft['doors'][$a], $draft['doors'][$b]] = [$draft['doors'][$b], $draft['doors'][$a]];
        self::putDraft($year, $draft);
    }

    /** PROTOTYPE: the limits the Studio's test uses (Draw::limits). No opening reads them. */
    public static function testLimits(): array
    {
        return Draw::limits(self::storeGet(self::LIMITS_KEY));
    }

    public static function saveTestLimits(array $limits): void
    {
        self::storePut(self::LIMITS_KEY, Draw::limits($limits));
    }

    /** The draft becomes a copy of another year's plan (or the ready plan, with $from null). */
    public static function copyIntoDraft(?int $from, int $year): void
    {
        self::putDraft($year, ['doors' => $from === null ? Calendar::plan(null) : self::plan($from), 'locked' => [], 'notes' => []]);
    }

    /** Throws the draft away: the published plan stays as it is. */
    public static function discardDraft(int $year): void
    {
        Property::where('model_type', 'paywarr-seasons')->where('model_id', 0)->where('key', self::DRAFT_KEY . '-' . $year)->delete();
    }

    /**
     * Publishes the draft: its doors replace the plan's where they may still
     * change (changeableDays); opened doors and doors whose day has come keep
     * what customers had. The draft is gone afterwards.
     *
     * @return array{published: int, kept: int}
     */
    public static function publishDraft(int $year): array
    {
        // Share the year lock with opens through commit, including the first plan for a year.
        $publish = function () use ($year) {
            $date = self::now()->format('Y-m-d');
            $draft = self::draft($year) ?? throw new \RuntimeException('There is no draft to publish.');
            $plan = self::plan($year);
            $days = self::changeableDays($year);
            foreach ($days as $day) {
                $plan[$day] = $draft['doors'][$day];
            }
            Rewards::checkLimits($plan, self::shuffleSettings());
            self::storePut(self::PLAN_KEY . '-' . $year, array_map(fn (array $door) => Calendar::clean($door), $plan));
            self::discardDraft($year);
            if (self::now()->format('Y-m-d') !== $date) {
                throw new \RuntimeException('The calendar day changed. Review the draft and publish again.');
            }

            return ['published' => count($days), 'kept' => 24 - count($days)];
        };

        return Ledger::on() ? Ledger::alone($year, $publish)
            : Cache::lock('seasons:calendar:publish-' . $year, 30)->block(10, fn () => (new Property)->getConnection()->transaction($publish));
    }

    /** The doors a customer opened in a year: day => what they got. */
    public static function opened(User $user, int $year): array
    {
        $value = $user->properties()->where('key', self::OPENED_KEY . $year)->value('value');
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? array_filter($decoded, 'is_array') : [];
    }

    /** Winners and claims in a year (CalendarReport::claims), keyed "user:door". */
    public static function claims(int $year): array
    {
        $users = [];
        foreach (Property::where('model_type', (new User)->getMorphClass())->where('key', self::OPENED_KEY . $year)->get(['model_id', 'value']) as $property) {
            $users[(int) $property->model_id] = ['id' => (int) $property->model_id, 'email' => '', 'opened' => (array) json_decode((string) $property->value, true)];
        }
        foreach (User::whereIn('id', array_keys($users))->pluck('email', 'id') as $id => $email) {
            $users[(int) $id]['email'] = (string) $email;
        }

        return array_column(CalendarReport::claims(array_values($users)), null, 'key');
    }

    /** How many customers opened each door in a year, for the admin page. */
    public static function openedCounts(int $year): array
    {
        $counts = array_fill(1, 24, 0);
        $people = 0;
        foreach (Property::where('model_type', (new User)->getMorphClass())->where('key', self::OPENED_KEY . $year)->pluck('value') as $value) {
            $people++;
            foreach (array_keys((array) json_decode((string) $value, true)) as $day) {
                if (isset($counts[(int) $day])) {
                    $counts[(int) $day]++;
                }
            }
        }

        return ['doors' => $counts, 'people' => $people];
    }

    /**
     * The discount waiting for the customer's next invoice; null when there
     * is none, it ran out or it was used. $lock: read it locked, in a transaction.
     *
     * @return array{percent: int, until: int}|null
     */
    public static function pendingDiscount(User $user, ?int $now = null, bool $lock = false): ?array
    {
        $decoded = self::storedDiscount($user, $lock);
        if ($decoded === null || isset($decoded['used_at']) || (int) ($decoded['until'] ?? 0) <= ($now ?? time()) || (int) ($decoded['percent'] ?? 0) < 1) {
            return null;
        }

        return ['percent' => (int) $decoded['percent'], 'until' => (int) $decoded['until']];
    }

    /**
     * The customer's last discount from a door as stored, with its state:
     * waiting, used (on which invoice) or expired. Null: none.
     *
     * @return array{percent: int, until: int, state: string, used_at?: int, invoice_id?: int}|null
     */
    public static function discountStatus(User $user, ?int $now = null): ?array
    {
        $stored = self::storedDiscount($user);
        if ($stored === null) {
            return null;
        }
        $state = isset($stored['used_at']) ? 'used' : ((int) ($stored['until'] ?? 0) <= ($now ?? time()) ? 'expired' : 'waiting');

        return ['percent' => (int) ($stored['percent'] ?? 0), 'until' => (int) ($stored['until'] ?? 0), 'state' => $state]
            + array_map('intval', array_intersect_key($stored, ['used_at' => 1, 'invoice_id' => 1]));
    }

    private static function storedDiscount(User $user, bool $lock = false): ?array
    {
        $query = $user->properties()->where('key', self::DISCOUNT_KEY);
        $decoded = json_decode((string) ($lock ? $query->lockForUpdate() : $query)->value('value'), true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function storeGet(string $key): ?array
    {
        try {
            $decoded = json_decode((string) Property::where('model_type', 'paywarr-seasons')->where('model_id', 0)->where('key', $key)->value('value'), true);
        } catch (Throwable $e) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    private static function storePut(string $key, array $value): void
    {
        Property::updateOrCreate(['model_type' => 'paywarr-seasons', 'model_id' => 0, 'key' => $key],
            ['name' => 'Paywarr Seasons: ' . $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR)]);
    }

    /* ---------------- who ---------------- */

    /**
     * The subscription a customer's gifts go to: active, on a Paywarr
     * product, never a request top-up, and allowed by the rules (paid, or a
     * trial, free access or a gift card where those are on; the chosen
     * products); a paid one before the others, then the one that renews
     * first. Null: none.
     */
    public static function subscription(User $user, ?array $rules = null): ?Service
    {
        return self::eligibleServices($user, $rules ?? self::rules())[0] ?? null;
    }

    /** Use the same eligibility snapshot for the door and any request gift. */
    private static function eligibleServices(User $user, array $rules, bool $lock = false): array
    {
        if (!class_exists(Paywarr::class)) {
            return [];
        }
        $wizarr = new Paywarr([]);
        $services = Service::where('user_id', $user->id)->where('status', 'active')->where('expires_at', '>', now())
            ->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))
            ->withCount(['invoices as paid_invoices' => fn ($q) => $q->where('status', 'paid')])
            ->with(['product.settings', 'product.server'])->orderBy('expires_at')->orderBy('id');
        if ($lock) {
            $services->lockForUpdate();
        }
        $paid = $others = [];
        foreach ($services->get() as $service) {
            $settings = \App\Helpers\ExtensionHelper::settingsToArray($service->product->settings ?? []);
            if ($wizarr->isTopUp($settings)) {
                continue;
            }
            $kind = match (true) {
                $wizarr->isTrial($settings) => 'trial',
                $wizarr->isGift($settings) => 'gift',
                (method_exists($wizarr, 'isFreeSubscription') && $wizarr->isFreeSubscription($service, $settings)) || (int) $service->paid_invoices === 0 => 'free',
                default => 'paid',
            };
            if (!Calendar::allows($rules, $kind, (int) $service->product_id)) {
                continue;
            }
            if ($kind === 'paid') {
                $paid[] = $service;
            } else {
                $others[] = $service;
            }
        }

        return array_merge($paid, $others);
    }

    /** Whether a customer may open doors: a subscription the rules allow, or everyone with an account. */
    public static function mayOpen(User $user, ?array $rules = null): bool
    {
        $rules ??= self::rules();

        return $rules['everyone'] || self::subscription($user, $rules) !== null;
    }

    /* ---------------- opening a door ---------------- */

    /** POST /christmas-calendar/open/{day}; the result is read back from what is stored (no session flash, which a page's polling can take). */
    public static function openDoor(int $day)
    {
        abort_unless(self::enabled(), 404);
        $user = Auth::user();
        try {
            self::open($user, $day, $now = self::now());
            if (request()->expectsJson()) {
                return response()->json(NorthernLights::card($day, self::opened($user, (int) $now->format('Y'))[$day]));
            }

            return redirect()->route('seasons.calendar', ['opened' => $day]);
        } catch (CalendarRefused $e) {
            if (request()->expectsJson()) {
                return response()->json(['message' => self::refusal($e->reason, $day), 'reason' => $e->reason], 409);
            }

            return redirect()->route('seasons.calendar', ['refused' => $e->reason, 'door' => $day]);
        } catch (Throwable $e) {
            Log::warning('Paywarr Seasons: door ' . $day . ' for user ' . $user->id . ' not opened: ' . $e->getMessage());
            if (request()->expectsJson()) {
                return response()->json(['message' => self::refusal('stuck', $day), 'reason' => 'stuck'], 503);
            }

            return redirect()->route('seasons.calendar', ['refused' => 'stuck', 'door' => $day]);
        }
    }

    /** What the customer reads when a door does not open. */
    public static function refusal(string $reason, int $day): string
    {
        return match ($reason) {
            'later' => PaywarrSeasons::t('Door :day opens on December :day.', ['day' => $day]),
            'missed' => PaywarrSeasons::t('Door :day was for December :day. A missed door is gone for good.', ['day' => $day]),
            'closed' => PaywarrSeasons::t('The calendar is open from December 1 to 31.'),
            'opened' => PaywarrSeasons::t('You opened this door already.'),
            'subscribers' => PaywarrSeasons::t('The calendar is for customers with an active subscription.'),
            default => PaywarrSeasons::t('The door is stuck. Try again in a moment; if it stays stuck, contact us.'),
        };
    }

    /**
     * Opens door $day for a customer and gives what is behind it. All in one
     * database transaction with the customer's row locked (and a cache lock
     * around it): two opens at the same time wait for each other, and the gift (free days, requests, a
     * discount, a code) and the record of the door are kept together or not
     * at all. A door opened before gives nothing again. Seerr hears of free
     * requests only once everything is saved.
     *
     * @return string what the customer got
     *
     * @throws CalendarRefused with the reason: later, closed, opened or subscribers
     */
    public static function open(User $user, int $day, DateTimeImmutable $now): string
    {
        $catchUp = self::rules()['catch_up'];
        if (!Calendar::canOpen($day, $now, $catchUp)) {
            throw new CalendarRefused(Calendar::missed($day, $now, $catchUp) ? 'missed' : (Calendar::isOpen($now) && $day >= 1 && $day <= 24 ? 'later' : 'closed'));
        }
        $year = (int) $now->format('Y');

        $open = fn (bool $ledger) => $user->getConnection()->transaction(function () use ($user, $day, $now, $year, $ledger) {
            if ($ledger) {
                Ledger::hold($year, false);
            } elseif (!Ledger::rowLocks()) {
                // SQLite refuses a transaction that reads first and writes later while another writes; one that writes first waits.
                $user->newQuery()->whereKey($user->getKey())->toBase()->update(['id' => $user->getKey()]);
            }
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->first();
            $opened = self::opened($user, $year);
            if (isset($opened[$day])) {
                throw new CalendarRefused('opened');
            }
            $rules = self::rules();
            $eligible = self::eligibleServices($user, $rules, true);
            $service = $eligible[0] ?? null;
            if ($service === null && !$rules['everyone']) {
                throw new CalendarRefused('subscribers');
            }
            $door = Calendar::withPool(self::plan($year)[$day], $rules['pool']);
            $why = null;
            if ($ledger) {
                ['opened' => $before, 'limits' => $limits, 'state' => $state] = Ledger::before((int) $user->id, $year, $door, $rules);
                if (in_array($day, $before, true)) {
                    throw new CalendarRefused('opened');
                }
                ['gift' => $gift, 'why' => $why] = Draw::gift($door, $day, $rules, $limits, $state, $service !== null, random_int(...));
            } else {
                $gift = Calendar::pick($door, $rules['off'], $service !== null, fn (int $min, int $max) => random_int($min, $max), $day === 24 && $rules['eve_rare']);
            }
            $got = self::give($user, $service, $gift, $now->getTimestamp(), $eligible);
            if ($gift['type'] === 'note' && $door['type'] !== 'note') {
                // Not the door's gift: say why, so its text promises nothing.
                $got['text'] = $why !== null ? PaywarrSeasons::t('There are no more of this gift. The greeting is yours!') : (in_array($door['type'], $rules['off'], true) || $door['type'] === 'surprise'
                    ? PaywarrSeasons::t('This gift is not part of the calendar right now. The greeting is yours!')
                    : PaywarrSeasons::t('This gift goes onto a subscription, so it is for subscribers. The greeting is yours!'));
            }
            $opened[$day] = ['type' => $gift['type'], 'amount' => $gift['amount'], 'rarity' => Calendar::rarity($gift), 'text' => $door['text'], 'got' => $got['text'], 'code' => $got['code'] ?? null,
                'image' => $door['image'] ?? null, 'link' => $door['link'] ?? null, 'link_text' => $door['link_text'] ?? null,
                'surprise' => $door['type'] === 'surprise', 'at' => $now->getTimestamp(), 'service_id' => $got['service_id'] ?? $service?->id]
                // A reward from the library: its name and icon, as the door had them (a surprise or a greeting instead shows what it gave).
                + ($door['type'] === $gift['type'] && $door['type'] !== 'surprise' ? ['name' => $door['name'] ?? null, 'icon' => $door['icon'] ?? null] : []);
            $opened[$day] = array_filter($opened[$day], fn ($v) => $v !== null && $v !== false);
            ksort($opened);
            $user->properties()->updateOrCreate(['key' => self::OPENED_KEY . $year], ['name' => 'Christmas calendar ' . $year, 'value' => json_encode($opened, JSON_THROW_ON_ERROR)]);
            if ($ledger) {
                Ledger::write((int) $user->id, $year, $day, $opened[$day], $why);
            }
            Log::info('Paywarr Seasons: user ' . $user->id . ' opened door ' . $day . ' (' . $gift['type'] . ' ' . $gift['amount'] . ').');

            return $got['text'];
        });
        if (Ledger::on() && Ledger::rowLocks()) {
            Ledger::year($year);

            return $open(true);
        }

        // The cache lock lines up opens on one shop (SQLite cannot wait for a row); the row lock holds across several.
        return Cache::lock('seasons:calendar:publish-' . $year, 30)->block(10, function () use ($open, $year) {
            if ($ledger = Ledger::on()) {
                Ledger::year($year);
            }

            return $open($ledger);
        });
    }

    /**
     * Gives one gift ($gift from Calendar::pick: days and requests only with a subscription).
     *
     * @return array{text: string, code?: string, service_id?: int}
     */
    private static function give(User $user, ?Service $service, array $gift, int $now, array $eligible): array
    {
        $amount = (int) $gift['amount'];
        if ($service === null && in_array($gift['type'], Calendar::NEEDS_SUBSCRIPTION, true)) {
            return ['text' => ''];
        }
        $date = fn (int $time) => date(PaywarrSeasons::t('M j, Y'), $time);
        switch ($gift['type']) {
            case 'requests':
                $wizarr = new Paywarr([]);
                if (method_exists($wizarr, 'giftExtraRequests') && ($target = $wizarr->giftExtraRequests($user->id, $amount, Calendar::REQUEST_DAYS, $eligible, $now)) !== null) {
                    return ['service_id' => (int) $target->id, 'text' => PaywarrSeasons::t(':n free requests, to use within :days days.', ['n' => $amount, 'days' => Calendar::REQUEST_DAYS])];
                }
                // No request package with a limit: a day instead.
                $service = self::giveDays($service, 1);

                return ['text' => PaywarrSeasons::t('No eligible limited request package was found. You get a free day instead: your subscription now renews on :date.', ['date' => $date(strtotime((string) $service->expires_at))])];
            case 'days':
                $service = self::giveDays($service, $amount);

                return ['text' => PaywarrSeasons::t(':n free day(s): your subscription now renews on :date.', ['n' => $amount, 'date' => $date(strtotime((string) $service->expires_at))])];
            case 'discount':
                // Until the next renewal has been invoiced, and at least VALID_DAYS (without a subscription: the first order).
                $until = max($now + Calendar::VALID_DAYS * 86400, $service ? (int) strtotime((string) $service->expires_at) + 7 * 86400 : 0);
                $kept = Calendar::betterDiscount(self::pendingDiscount($user, $now), $amount, $until, $now);
                $user->properties()->updateOrCreate(['key' => self::DISCOUNT_KEY], ['name' => 'Christmas calendar discount', 'value' => json_encode($kept)]);

                return ['text' => $kept['percent'] === $amount
                    ? PaywarrSeasons::t('No code needed: :percent% is taken off your next invoice by itself.', ['percent' => $amount])
                    : PaywarrSeasons::t(':percent% off, but you have :kept% off your next invoice already; the bigger discount is kept. No code needed: it is taken off by itself.', ['percent' => $amount, 'kept' => $kept['percent']])];
            case 'friend':
                $code = self::discountCode($amount, $now + Calendar::VALID_DAYS * 86400);

                return ['text' => PaywarrSeasons::t('A code for a friend: :percent% off their first period, until :date.', ['percent' => $amount, 'date' => $date($now + Calendar::VALID_DAYS * 86400)]), 'code' => $code];
            case 'code':
                $code = self::discountCode($amount, $now + Calendar::VALID_DAYS * 86400);

                return ['text' => PaywarrSeasons::t('Your code: :percent% off one period, until :date. Type it in the checkout; it works once.', ['percent' => $amount, 'date' => $date($now + Calendar::VALID_DAYS * 86400)]), 'code' => $code];
            default:
                return ['text' => ''];
        }
    }

    private static function giveDays(Service $service, int $days): Service
    {
        (new Paywarr([]))->forService($service)->adminGiveDays($service, $days, false);

        return $service->fresh() ?? $service;
    }

    /** A one-time code for a Paywarr subscription, e.g. XMAS-K7QF-29PD (a friend's, or the customer's own). */
    private static function discountCode(int $percent, int $until): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = 'XMAS-';
            for ($i = 0; $i < 8; $i++) {
                $code .= ($i === 4 ? '-' : '') . $letters[random_int(0, strlen($letters) - 1)];
            }
        } while (Coupon::where('code', $code)->exists());

        $coupon = Coupon::create(['type' => 'percentage', 'applies_to' => 'price', 'code' => $code, 'value' => $percent,
            'recurring' => 1, 'max_uses' => 1, 'max_uses_per_user' => 1,
            'starts_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', $until)]);
        $wizarr = new Paywarr([]);
        $products = method_exists($wizarr, 'giftableProductIds') && is_callable([$wizarr, 'giftableProductIds'])
            ? $wizarr->giftableProductIds()
            : Product::whereHas('server', fn ($q) => $q->where('extension', 'Paywarr'))->pluck('id')->all();
        if ($products) {
            $coupon->products()->sync($products);
        }

        return $code;
    }

    /**
     * InvoiceItem "creating": the renewal (or first order) of a Paywarr
     * subscription for a customer with a discount from a door is cheaper,
     * once (Calendar::discountLine says which lines). The discount is marked
     * used on that invoice in the same transaction as the line, with the
     * customer's row locked: two invoices made at the same time cannot both
     * take it, and an invoice that is rolled back leaves it waiting.
     */
    public static function discountItem($item, ?int $now = null): void
    {
        if (($item->reference_type ?? null) !== Service::class || (float) $item->price <= 0 || !($service = $item->reference)
            || !($user = $service->user) || !($invoice = $item->invoice)) {
            return;
        }
        $day = fn ($date) => $date ? date('Y-m-d', strtotime((string) $date)) : '';
        if (!Calendar::discountLine([
            'in_transaction' => $item->getConnection()->transactionLevel() > 0,
            'paywarr' => ($service->product?->server?->extension ?? null) === 'Paywarr',
            'price' => (float) $item->price,
            'invoice_status' => (string) $invoice->status,
            'same_user' => (int) $invoice->user_id === (int) $user->id,
            'service_status' => (string) $service->status,
            'due' => $day($invoice->due_at),
            'expires' => $day($service->expires_at),
        ])) {
            return;
        }
        $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->first();
        $discount = self::pendingDiscount($user, $now, true);
        if ($discount === null) {
            return;
        }
        $user->properties()->updateOrCreate(['key' => self::DISCOUNT_KEY], ['name' => 'Christmas calendar discount',
            'value' => json_encode($discount + ['used_at' => $now ?? time(), 'invoice_id' => (int) $invoice->id])]);
        $item->price = Calendar::discounted((float) $item->price, $discount['percent']);
        $item->description = trim((string) $item->description) . ' (' . PaywarrSeasons::t('Christmas calendar') . ': -' . $discount['percent'] . '%)';
        $item->getConnection()->afterCommit(fn () => Log::info('Paywarr Seasons: Christmas calendar discount of ' . $discount['percent'] . '% on invoice ' . $invoice->id . ' (service ' . $service->id . ').'));
    }

    /* ---------------- pages ---------------- */

    private const RARITY_COLOURS = ['common' => '#9ca3af', 'uncommon' => '#22c55e', 'rare' => '#60a5fa', 'epic' => '#c084fc', 'legendary' => '#facc15'];

    /** GET /christmas-calendar */
    public static function page()
    {
        abort_unless(self::enabled(), 404);
        $user = Auth::user();
        $now = self::now();
        $rules = self::rules();
        $subscriber = self::mayOpen($user, $rules);
        $opened = self::opened($user, (int) $now->format('Y'));
        $just = (int) request()->query('opened', 0);
        $notice = isset($opened[$just]) ? (string) (($opened[$just]['got'] ?? '') ?: ($opened[$just]['text'] ?? '')) : '';
        $refused = (string) request()->query('refused', '');
        $error = $refused !== '' ? self::refusal($refused, (int) request()->query('door', 0)) : '';
        if (self::setting('calendar_look', ['classic', 'lights']) === 'lights') {
            return NorthernLights::page($user, $now, $notice, $error);
        }
        $imageUrl = fn (string $path) => Storage::disk('public')->url($path);
        $plan = self::plan((int) $now->format('Y'));
        $e = fn ($v) => e((string) $v);
        $discount = self::pendingDiscount($user);
        $side = self::countdown($now)
            . ($discount ? '<div class="xc-card xc-wait"><div class="xc-label">' . $e(PaywarrSeasons::t('Waiting for you')) . '</div><strong>'
                . $e(PaywarrSeasons::t(':percent% off your next invoice is waiting for you (until :date).', ['percent' => $discount['percent'], 'date' => date(PaywarrSeasons::t('M j, Y'), $discount['until'])])) . '</strong><p>'
                . $e(PaywarrSeasons::t('No code needed: it is taken off by itself when your next invoice is made, and you see it on the invoice.')) . '</p></div>' : '')
            . self::winnings($opened, $imageUrl)
            . self::oddsBox(Calendar::odds($plan, $rules), $rules, in_array($plan[24]['type'] ?? '', ['surprise', 'random'], true) ? Calendar::odds([24 => $plan[24]], $rules) : null, self::limited((int) $now->format('Y')));
        $html = '<div class="container xc xc-festive">' . self::styles() . self::festiveStyles() . self::festiveScene()
            . self::hero($opened, $now, $rules, $subscriber)
            . ($notice !== '' ? '<p class="xc-msg xc-msg-ok">' . $e($notice) . '</p>' : '')
            . ($error !== '' ? '<p class="xc-msg xc-msg-no">' . $e($error) . '</p>' : '')
            . '<div class="xc-main"><section>'
            . self::doors($plan, $opened, $now, $subscriber, isset($opened[$just]) ? $just : null,
                fn (int $day) => route('seasons.calendar.open', ['day' => $day]), csrf_token(), $imageUrl, $rules)
            . '</section><aside class="xc-side">' . $side . '</aside></div>'
            . ($notice !== '' && isset($opened[$just]) && $just >= 1 && $just <= 24 ? self::celebration($just, $opened[$just], $notice) : '')
            . '</div>';
        $title = PaywarrSeasons::t('Christmas calendar');

        return view('layouts.app', ['slot' => new HtmlString($html), 'title' => $title]);
    }

    /** Celebrate the persisted result, never a client-side prediction of a reward. */
    private static function celebration(int $day, array $gift, string $notice): string
    {
        $e = fn ($v) => e((string) $v);
        $rarity = Calendar::rarity($gift);
        $particles = '';
        for ($i = 0; $i < 44; $i++) {
            $angle = $i * 360 / 44;
            $distance = 120 + ($i % 5) * 55;
            $x = (int) round(cos(deg2rad($angle)) * $distance);
            $y = (int) round(sin(deg2rad($angle)) * $distance);
            $particles .= '<i style="--dx:' . $x . 'px;--dy:' . $y . 'px;--turn:' . ($i * 37) . 'deg;--delay:' . ($i % 7) * 35 . 'ms;--tone:' . ($i % 4) . '"></i>';
        }

        return '<dialog class="xc-celebration" aria-labelledby="xc-celebration-title" aria-describedby="xc-celebration-result" style="--xc-r:' . self::RARITY_COLOURS[$rarity] . '">'
            . '<div class="xc-celebration-inner"><div class="xc-stage" aria-hidden="true"><div class="xc-rays"></div><div class="xc-halo"></div><div class="xc-confetti">' . $particles . '</div>'
            . '<div class="xc-gift"><div class="xc-gift-base"></div><div class="xc-gift-lid"><i></i><b></b></div></div></div>'
            . '<div class="xc-celebration-card"><div class="xc-celebration-day">' . $day . ' ' . $e(PaywarrSeasons::t('Dec')) . ' · ' . $e(PaywarrSeasons::t(Calendar::RARITIES[$rarity])) . '</div>'
            . '<h2 id="xc-celebration-title">' . $e(PaywarrSeasons::t('Your Christmas gift')) . '</h2>'
            . '<p id="xc-celebration-result" class="xc-celebration-result">' . $e($notice) . '</p></div>'
            . '<form method="dialog"><button class="xc-celebration-continue" autofocus>' . $e(PaywarrSeasons::t('Continue')) . ' <span aria-hidden="true">→</span></button></form></div></dialog>'
            . <<<'HTML'
<script>(function(){
    var script=document.currentScript, dialog=script&&script.previousElementSibling;
    if(!dialog||typeof dialog.showModal!=="function")return;
    var url=new URL(location.href), day=url.searchParams.get("opened");
    var clear=function(){
        var current=new URL(location.href);
        if(current.searchParams.get("opened")!==day)return;
        current.searchParams.delete("opened");
        history.replaceState(history.state,"",current.href);
    };
    if(history.state&&history.state.xcCelebrated===day){clear();return;}
    dialog.addEventListener("close",function(){
        clear();
        var target=document.getElementById("xc-door-"+day);
        if(target){target.setAttribute("tabindex","-1");target.focus({preventScroll:true});}
    },{once:true});
    dialog.showModal();
    history.replaceState(Object.assign({},history.state,{xcCelebrated:day}),"",url.href);
})();</script>
HTML;
    }

    /** The top: the title, how it works, the counts, how far the customer is, and a way to today's door. */
    public static function hero(array $opened, DateTimeImmutable $now, array $rules, bool $subscriber = true): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $year = (int) $now->format('Y');
        $today = Calendar::isOpen($now) ? (int) $now->format('j') : 0;
        $count = count(array_intersect_key($opened, array_flip(range(1, 24))));
        $missed = count(array_filter(range(1, 24), fn ($d) => !isset($opened[$d]) && Calendar::missed($d, $now, $rules['catch_up'])));
        $ready = count(array_filter(range(1, 24), fn ($d) => !isset($opened[$d]) && Calendar::canOpen($d, $now, $rules['catch_up'])));
        $todayReady = $subscriber && $today >= 1 && $today <= 24 && !isset($opened[$today]) && Calendar::canOpen($today, $now, $rules['catch_up']);
        $earlier = $ready - ($todayReady ? 1 : 0);
        $stat = fn (string $label, string $value, string $sub) => '<div class="xc-stat"><div class="xc-label">' . $e($label) . '</div><div class="xc-big">' . $e($value) . '</div><div class="xc-sub">' . $e($sub) . '</div></div>';

        return '<header class="xc-hero">' . self::heroArt() . '<div class="xc-hero-top"><div>'
            . '<span class="xc-badge">🔔 ' . $e(PaywarrSeasons::t('December event')) . '</span>'
            . '<h1>' . $e(PaywarrSeasons::t('Christmas calendar')) . ' <span class="xc-year">' . $year . '</span></h1>'
            . '<p>' . $e($rules['catch_up']
                ? PaywarrSeasons::t('Twenty-four doors, one a day. Each door unlocks at midnight on its day. Missed one? It stays open for you until December 31.')
                : PaywarrSeasons::t('Twenty-four doors, one a day. Each door unlocks at midnight and closes when its day is over.')) . '</p></div>'
            . '<div class="xc-stats">'
            . $stat(PaywarrSeasons::t('Opened'), $count . ' / 24', PaywarrSeasons::t('this December'))
            . ($rules['catch_up'] ? $stat(PaywarrSeasons::t('Ready'), (string) $ready, $earlier > 0 ? PaywarrSeasons::t(':n from earlier days', ['n' => $earlier]) : PaywarrSeasons::t('to open')) : '')
            . $stat(PaywarrSeasons::t('Missed'), (string) $missed, $rules['catch_up'] ? PaywarrSeasons::t('none: open them until December 31') : PaywarrSeasons::t('gone for good'))
            . $stat(PaywarrSeasons::t('Today'), $today > 0 ? $today . ' ' . PaywarrSeasons::t('Dec') : '–', $today > 0 && $today <= 24 ? PaywarrSeasons::t('door :day', ['day' => $today]) : '')
            . '</div></div>'
            . ($todayReady ? '<p class="xc-jump"><a href="#xc-door-' . $today . '">' . $e(PaywarrSeasons::t('Go to today\'s door')) . ' ↓</a></p>' : '')
            . '<div class="xc-progress"><div class="xc-progress-head"><span class="xc-label">' . $e(PaywarrSeasons::t('Doors opened')) . '</span><strong>' . $e(PaywarrSeasons::t(':n of 24', ['n' => $count])) . '</strong></div>'
            . '<div class="xc-bar" role="progressbar" aria-valuemin="0" aria-valuemax="24" aria-valuenow="' . $count . '"><span style="width:' . round($count * 100 / 24, 1) . '%"></span></div></div></header>';
    }

    /**
     * The 24 doors in order, door 24 big: opened ones show what they gave,
     * today's and (when allowed) earlier ones are buttons, missed ones are
     * gone, the rest are locked.
     */
    public static function doors(array $plan, array $opened, DateTimeImmutable $now, bool $subscriber, ?int $just, callable $openUrl, string $csrf, ?callable $imageUrl = null, ?array $rules = null): string
    {
        $catchUp = $rules['catch_up'] ?? true;
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $today = Calendar::isOpen($now) ? (int) $now->format('j') : 0;
        $html = '<div class="xc-head"><h2>' . $e(PaywarrSeasons::t('The calendar')) . '</h2><div class="xc-legend">'
            . '<span><i style="background:#facc15"></i>' . $e(PaywarrSeasons::t('Today')) . '</span><span><i style="background:#22c55e"></i>' . $e(PaywarrSeasons::t('Opened')) . '</span>'
            . (!$catchUp ? '<span><i style="background:#ef4444"></i>' . $e(PaywarrSeasons::t('Missed')) . '</span>' : '')
            . '<span><i style="background:#4b5563"></i>' . $e(PaywarrSeasons::t('Locked')) . '</span></div></div>';
        if (!$subscriber) {
            $html .= '<p class="xc-msg">' . $e(PaywarrSeasons::t('The doors open for customers with an active subscription.')) . '</p>';
        }
        $html .= '<div class="xc-grid">';
        for ($day = 1; $day <= 24; $day++) {
            $classes = 'xc-door' . ($day === 24 ? ' xc-24' : '') . ($day === $today ? ' xc-today' : '');
            $id = ' id="xc-door-' . $day . '"';
            $eve = $day === 24 ? self::eveArt() . '<span class="xc-eve">★ ' . $e(PaywarrSeasons::t('Christmas Eve')) . '</span>' : '';
            if (isset($opened[$day])) {
                $o = $opened[$day];
                $rarity = Calendar::rarity($o);
                $image = Calendar::imagePath((string) ($o['image'] ?? ''));
                $value = self::giftLabel(['name' => null] + $o);
                $html .= '<div' . $id . ' class="' . $classes . ' xc-open' . ($just === $day ? ' xc-just xc-reveal' : '') . '" style="--xc-r:' . self::RARITY_COLOURS[$rarity] . '">' . $eve
                    . '<div class="xc-n">' . $day . '</div><div class="xc-what">'
                    . ($image !== null && $imageUrl !== null ? '<img class="xc-door-pic" src="' . $e($imageUrl($image)) . '" alt="" loading="lazy">'
                        : '<span class="xc-icon" aria-hidden="true">' . (!empty($o['surprise']) ? self::ICONS['surprise'] : '') . $e(self::icon($o)) . '</span>')
                    . '<span class="xc-name">' . $e(self::giftLabel($o)) . '</span>'
                    . ($value !== self::giftLabel($o) && ($o['type'] ?? 'note') !== 'note' ? '<span class="xc-value">' . $e($value) . '</span>' : '')
                    . '</div><span class="xc-pill xc-rar">' . $e(PaywarrSeasons::t(Calendar::RARITIES[$rarity])) . '</span></div>';
            } elseif ($subscriber && Calendar::canOpen($day, $now, $catchUp)) {
                $html .= '<form method="post" action="' . $e($openUrl($day)) . '"' . $id . ' class="' . $classes . ' xc-ready">' . $eve . '<input type="hidden" name="_token" value="' . $e($csrf) . '">'
                    . '<div class="xc-n">' . $day . '</div><span class="xc-pill xc-go">' . $e(PaywarrSeasons::t('Open')) . '</span>'
                    . '<button type="submit" aria-label="' . $e(PaywarrSeasons::t('Open door :day', ['day' => $day])) . '"></button></form>';
            } elseif (Calendar::missed($day, $now, $catchUp)) {
                $html .= '<div' . $id . ' class="' . $classes . ' xc-missed">' . $eve . '<div class="xc-n">' . $day . '</div><span class="xc-pill xc-gone">⦸ ' . $e(PaywarrSeasons::t('Missed')) . '</span></div>';
            } else {
                $html .= '<div' . $id . ' class="' . $classes . ' xc-shut" title="' . $e(PaywarrSeasons::t('Opens on December :day', ['day' => $day])) . '">' . $eve . '<div class="xc-n">' . $day . '</div><span class="xc-pill">🔒 ' . $day . ' ' . $e(PaywarrSeasons::t('Dec')) . '</span></div>';
            }
        }

        return $html . '</div>';
    }

    /** "3 free requests", "10% off your next invoice": what a door gave, short. */
    public static function giftLabel(array $gift): string
    {
        $n = (int) ($gift['amount'] ?? 0);
        if (($gift['name'] ?? '') !== '') {
            return (string) $gift['name'];
        }

        return match ($gift['type'] ?? 'note') {
            'days' => PaywarrSeasons::t(':n free day(s)', ['n' => $n]),
            'requests' => PaywarrSeasons::t(':n free request(s)', ['n' => $n]),
            'discount' => PaywarrSeasons::t(':n% off your next invoice', ['n' => $n]),
            'friend' => PaywarrSeasons::t('A friend code, :n% off', ['n' => $n]),
            'code' => PaywarrSeasons::t('Your code, :n% off', ['n' => $n]),
            default => PaywarrSeasons::t('A greeting'),
        };
    }

    /** A gift's icon: the reward's own, else one for its kind. */
    private static function icon(array $gift): string
    {
        return ($gift['icon'] ?? '') !== '' ? (string) $gift['icon'] : (self::ICONS[$gift['type'] ?? 'note'] ?? '⭐');
    }

    /** "Your winnings": the doors opened, the newest first, with what each gave. */
    public static function winnings(array $opened, ?callable $imageUrl = null): string
    {
        $imageUrl ??= fn (string $path) => '/storage/' . $path;
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        krsort($opened);
        $won = count(array_filter($opened, fn ($o) => ($o['type'] ?? 'note') !== 'note'));
        $html = '<div class="xc-card"><div class="xc-card-head"><h3>🎁 ' . $e(PaywarrSeasons::t('Your winnings')) . '</h3><span>' . $e(PaywarrSeasons::t(':n won', ['n' => $won])) . '</span></div>';
        if (!$opened) {
            return $html . '<p class="xc-empty">' . $e(PaywarrSeasons::t('Open a door, and what you get shows here.')) . '</p></div>';
        }
        $html .= '<ul class="xc-won xc-won-list" tabindex="0" aria-label="' . $e(PaywarrSeasons::t('Your winnings')) . '">';
        foreach ($opened as $day => $o) {
            $rarity = Calendar::rarity($o);
            $got = (string) ($o['got'] ?? '');
            $image = Calendar::imagePath((string) ($o['image'] ?? ''));
            $link = Calendar::safeLink((string) ($o['link'] ?? ''));
            $html .= '<li><span class="xc-day">' . (int) $day . '</span><div><div class="xc-won-top"><span>' . (!empty($o['surprise']) ? self::ICONS['surprise'] . ' ' : '') . $e(self::icon($o)) . ' '
                . $e(self::giftLabel($o)) . '</span><span class="xc-tag" style="--xc-r:' . self::RARITY_COLOURS[$rarity] . '">' . $e(PaywarrSeasons::t(Calendar::RARITIES[$rarity])) . '</span></div>'
                . (($o['text'] ?? '') !== '' ? '<p>' . $e($o['text']) . '</p>' : '')
                . ($got !== '' && $got !== ($o['text'] ?? '') ? '<p class="xc-got">' . $e($got) . '</p>' : '')
                . (($o['code'] ?? '') !== '' ? '<div class="xc-code"><code>' . $e($o['code']) . '</code> <button type="button" class="xc-copy" data-xc-copy="' . $e($o['code']) . '" data-done="' . $e(PaywarrSeasons::t('Copied')) . '">'
                    . $e(PaywarrSeasons::t('Copy code')) . '</button><span class="xc-copied" role="status"></span></div>' : '')
                . ($image !== null ? '<img class="xc-pic" src="' . $e($imageUrl($image)) . '" alt="" loading="lazy">' : '')
                . ($link !== null ? '<a class="xc-link" href="' . $e($link) . '" target="_blank" rel="noopener noreferrer">' . $e(($o['link_text'] ?? '') !== '' ? $o['link_text'] : PaywarrSeasons::t('Open')) . ' ↗</a>' : '')
                . '</div></li>';
        }

        // Copy a code: the button says so for a moment, and a screen reader hears it.
        return $html . '</ul></div><script>document.addEventListener("click",function(ev){var b=ev.target.closest&&ev.target.closest("[data-xc-copy]");if(!b)return;'
            . 'var say=function(t){var s=b.parentNode.querySelector(".xc-copied");if(s)s.textContent=t};'
            . 'if(navigator.clipboard){navigator.clipboard.writeText(b.dataset.xcCopy).then(function(){say(b.dataset.done)},function(){})}})</script>';
    }

    /** "The odds": how likely each rarity is behind a door. */
    public static function oddsBox(array $odds, array $rules, ?array $eve = null, bool $limited = false): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $bars = function (array $odds) use ($e): string {
            $html = '<div class="xc-odds">';
            foreach (Calendar::RARITIES as $key => $name) {
                $pct = (float) ($odds[$key] ?? 0);
                $html .= '<div class="xc-odd" style="--xc-r:' . self::RARITY_COLOURS[$key] . '"><div><span>' . $e(PaywarrSeasons::t($name)) . '</span><span>' . rtrim(rtrim(number_format($pct, 1, '.', ''), '0'), '.') . '%</span></div>'
                    . '<div class="xc-odd-bar"><span style="width:' . min(100, $pct) . '%"></span></div></div>';
            }

            return $html . '</div>';
        };
        // The doors' gifts are drawn when the plan is made, so these are this calendar's shares, not a new chance at each door.
        $html = '<div class="xc-card"><div class="xc-card-head"><h3>🎲 ' . $e(PaywarrSeasons::t('The odds')) . '</h3></div>' . $bars($odds)
            . '<p class="xc-note">' . $e(PaywarrSeasons::t('How the 24 doors are shared out by rarity. The gifts are set before December, the same for everyone; a surprise door draws when you open it.'))
            . ($eve === null && $rules['eve_rare'] ? ' ' . $e(PaywarrSeasons::t('Door 24 draws only Rare or better.')) : '')
            . ($limited ? ' ' . $e(PaywarrSeasons::t('Some gifts have a limit, so the odds can change during December.')) : '') . '</p>';
        if ($eve !== null) {
            $html .= '<div class="xc-card-head xc-eve-odds"><h3>★ ' . $e(PaywarrSeasons::t('Door 24')) . '</h3></div>' . $bars($eve)
                . '<p class="xc-note">' . $e(PaywarrSeasons::t('Door 24 draws when you open it.')) . ($rules['eve_rare'] ? ' ' . $e(PaywarrSeasons::t('Door 24 draws only Rare or better.')) : '') . '</p>';
        }

        return $html . '</div>';
    }

    /** Whether a year's real doors follow limits, which the odds must say. */
    public static function limited(int $year): bool
    {
        return Ledger::limits($year) != Draw::limits(null);
    }

    /** "Next door in": counts down to midnight (the shop's time) until the 24th. */
    public static function countdown(DateTimeImmutable $now): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        if ((int) $now->format('n') < 12) {
            return '<div class="xc-card xc-next"><div class="xc-label">' . $e(PaywarrSeasons::t('Next door in')) . '</div><div class="xc-big">' . $e(PaywarrSeasons::t('The calendar opens December 1')) . '</div></div>';
        }
        if ((int) $now->format('j') >= 24) {
            return '<div class="xc-card xc-next"><div class="xc-label">' . $e(PaywarrSeasons::t('All doors are out')) . '</div><div class="xc-big">' . $e(PaywarrSeasons::t('Merry Christmas!')) . '</div></div>';
        }
        $left = $now->modify('tomorrow')->getTimestamp() - $now->getTimestamp();

        return '<div class="xc-card xc-next"><div class="xc-label">' . $e(PaywarrSeasons::t('Next door in')) . '</div>'
            . '<div><span class="xc-big" id="xc-count" data-left="' . $left . '">' . sprintf('%02d:%02d:%02d', intdiv($left, 3600), intdiv($left % 3600, 60), $left % 60) . '</span> <span class="xc-sub">' . $e(PaywarrSeasons::t('until midnight')) . '</span></div></div>'
            . '<script>(function(){var c=document.getElementById("xc-count");if(!c)return;var end=Date.now()+1000*parseInt(c.dataset.left,10);'
            . 'var p=function(n){return(n<10?"0":"")+n};var t=function(){var s=Math.max(0,Math.round((end-Date.now())/1000));'
            . 'c.textContent=p(Math.floor(s/3600))+":"+p(Math.floor(s%3600/60))+":"+p(s%60);if(s===0){clearInterval(i);setTimeout(function(){location.reload()},1500)}};var i=setInterval(t,1000);})();</script>';
    }

    private static function styles(): string
    {
        return '<style>
/* The theme\'s colours (Paywarr\'s theme engine), so it fits every theme, light or dark; rarities and door states keep their own. */
.xc{--xc-text:hsl(var(--color-base,0 0% 92%));--xc-dim:hsl(var(--color-muted,150 5% 62%));--xc-panel:hsl(var(--color-background-secondary,150 20% 9%));--xc-bg:hsl(var(--color-background,150 25% 6%));--xc-line:hsl(var(--color-neutral,150 8% 22%));--xc-accent:hsl(var(--color-primary,45 95% 55%));--xc-soft:color-mix(in srgb,var(--xc-text) 6%,transparent);color:var(--xc-text);margin-bottom:3rem;overflow-wrap:anywhere}
.xc h1,.xc h2,.xc h3{color:var(--xc-text);margin:0}
.xc-label{font-size:.68rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--xc-dim)}
.xc-big{font-size:1.5rem;font-weight:800;color:var(--xc-text);line-height:1.15;font-variant-numeric:tabular-nums}
.xc-sub{font-size:.78rem;color:var(--xc-dim)}
.xc-hero{border-radius:1.1rem;padding:1.6rem 1.8rem;border:1px solid var(--xc-line);background:radial-gradient(60rem 20rem at 0 0,color-mix(in srgb,var(--xc-accent) 22%,transparent),transparent),var(--xc-panel);margin-bottom:1.6rem}
.xc-hero-top{display:flex;flex-wrap:wrap;justify-content:space-between;gap:1.2rem}
.xc-hero-top>div:first-child{max-width:36rem}
.xc-hero h1{font-size:clamp(1.8rem,4.5vw,2.8rem);font-weight:900;letter-spacing:-.02em;margin:.7rem 0 .5rem}
.xc-year{color:var(--xc-accent)}
.xc-hero p{color:var(--xc-dim);line-height:1.55;margin:0}
.xc-badge{display:inline-block;font-size:.68rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;padding:.3rem .7rem;border-radius:999px;background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.5);color:#dc2626}
.xc-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(6.5rem,1fr));min-width:min(100%,22rem);gap:.6rem;align-self:flex-start}
.xc-stat{min-width:0;padding:.75rem .9rem;border-radius:.7rem;background:var(--xc-bg);border:1px solid var(--xc-line)}
.xc-progress{margin-top:1.4rem}
.xc-progress-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:.45rem;color:var(--xc-text);font-size:.85rem}
.xc-bar,.xc-odd-bar{height:.45rem;border-radius:999px;background:var(--xc-soft);overflow:hidden}
.xc-bar span{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#22c55e,#facc15)}
.xc-msg{padding:.8rem 1rem;border-radius:.7rem;background:var(--xc-soft);margin:0 0 1rem}
.xc-msg-ok{background:rgba(34,197,94,.14);border:1px solid rgba(34,197,94,.35)}
.xc-msg-no{background:rgba(239,68,68,.14);border:1px solid rgba(239,68,68,.35)}
.xc-main{display:grid;grid-template-columns:minmax(0,1fr) 19.5rem;gap:1.6rem;align-items:start}
@media (max-width:64rem){.xc-main{grid-template-columns:minmax(0,1fr)}}
.xc-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.6rem;margin-bottom:.8rem}
.xc-head h2{font-size:1.2rem;font-weight:800}
.xc-legend{display:flex;gap:.9rem;flex-wrap:wrap;font-size:.8rem;color:var(--xc-dim)}
.xc-legend i{display:inline-block;width:.5rem;height:.5rem;border-radius:50%;margin-right:.35rem;vertical-align:middle}
.xc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(6.4rem,1fr));grid-auto-rows:minmax(7.6rem,auto);grid-auto-flow:dense;gap:.7rem}
.xc-door{position:relative;border-radius:.8rem;padding:.6rem;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.45rem;text-align:center;
 background:var(--xc-panel);border:1px solid var(--xc-line);overflow:hidden}
.xc-door .xc-n{font-size:2rem;font-weight:900;line-height:1;color:color-mix(in srgb,var(--xc-text) 40%,transparent)}
.xc-24{grid-column:span 2;grid-row:span 2;background:linear-gradient(160deg,rgba(250,204,21,.14),var(--xc-panel) 70%);border:2px solid rgba(250,204,21,.45);box-shadow:0 0 0 1px rgba(250,204,21,.12),0 .6rem 2rem -1rem rgba(250,204,21,.5)}
.xc-24 .xc-n{font-size:3.4rem}
.xc-eve{position:absolute;top:.6rem;left:.75rem;font-size:.66rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#ca8a04}
.xc-pill{font-size:.66rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:.22rem .55rem;border-radius:999px;background:var(--xc-bg);border:1px solid var(--xc-line);color:var(--xc-dim);white-space:nowrap}
.xc-ready{cursor:pointer;border-color:rgba(34,197,94,.45);background:linear-gradient(160deg,rgba(34,197,94,.16),var(--xc-panel))}
.xc-ready .xc-n{color:var(--xc-text)}
.xc-ready.xc-today{border-color:#facc15;background:linear-gradient(160deg,rgba(250,204,21,.22),var(--xc-panel));animation:xc-glow 2.4s ease-in-out infinite}
.xc-go{background:#22c55e;border-color:#22c55e;color:#06210f}
.xc-today .xc-go{background:#facc15;border-color:#facc15;color:#2a1d00}
.xc-door button{all:unset;cursor:pointer;position:absolute;inset:0;border-radius:.8rem}
.xc-door button:focus-visible{outline:3px solid #facc15;outline-offset:2px}
.xc-ready:hover{transform:translateY(-2px);transition:transform .15s}
.xc-missed{background:repeating-linear-gradient(135deg,rgba(127,29,29,.28) 0 10px,rgba(127,29,29,.14) 10px 20px);border-color:rgba(239,68,68,.3)}
.xc-missed .xc-n{color:#ef4444;opacity:.8}
.xc-gone{background:rgba(239,68,68,.15);border-color:rgba(239,68,68,.55);color:#ef4444}
.xc-open{border-color:color-mix(in srgb,var(--xc-r) 55%,transparent);background:linear-gradient(160deg,color-mix(in srgb,var(--xc-r) 18%,transparent),var(--xc-panel))}
.xc-open .xc-n{font-size:1.5rem;color:var(--xc-text)}
.xc-what{font-size:.78rem;line-height:1.25;color:var(--xc-text);display:grid;justify-items:center;gap:.1rem}
.xc-name{font-weight:700}
.xc-value{font-size:.7rem;color:var(--xc-dim)}
.xc-door-pic{width:2.6rem;height:2.6rem;object-fit:cover;border-radius:.5rem}
.xc-24 .xc-door-pic{width:4.5rem;height:4.5rem}
.xc-icon{display:block;font-size:1.15rem;margin-bottom:.15rem}
.xc-rar{color:var(--xc-r);border-color:color-mix(in srgb,var(--xc-r) 60%,transparent)}
.xc-just{animation:xc-pop .7s ease-out}
.xc-reveal::after{content:"";position:absolute;inset:0;pointer-events:none;background:radial-gradient(circle,color-mix(in srgb,var(--xc-r) 55%,transparent),transparent 70%);animation:xc-burst 1.2s ease-out forwards}
.xc-reveal .xc-icon,.xc-reveal .xc-door-pic{animation:xc-rise .9s .25s cubic-bezier(.2,1.4,.4,1) both}
.xc-side{display:grid;gap:1rem}
.xc-card{border-radius:.9rem;background:var(--xc-panel);border:1px solid var(--xc-line);padding:1rem 1.1rem}
.xc-card-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:.7rem;font-size:.8rem;color:var(--xc-dim)}
.xc-card-head h3{font-size:1rem;font-weight:800}
.xc-next{background:linear-gradient(120deg,color-mix(in srgb,var(--xc-accent) 18%,transparent),var(--xc-panel));border-color:color-mix(in srgb,var(--xc-accent) 40%,transparent)}
.xc-next .xc-big{font-size:1.9rem}
.xc-wait p{font-size:.82rem;color:var(--xc-dim);margin:.35rem 0 0}
.xc-wait strong{display:block;margin-top:.3rem;color:var(--xc-text)}
.xc-empty{color:var(--xc-dim);font-size:.88rem;margin:0}
.xc-won{list-style:none;margin:0;padding:0 .3rem 0 0;display:grid;gap:.1rem}
.xc-won-list{max-height:24rem;overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin}
.xc-won-list:focus-visible{outline:3px solid var(--xc-accent);outline-offset:2px}
.xc-won li{display:flex;gap:.7rem;padding:.65rem 0;border-top:1px solid var(--xc-line)}
.xc-won li:first-child{border-top:0;padding-top:0}
.xc-day{flex:none;width:1.6rem;font-weight:800;color:var(--xc-dim);text-align:center}
.xc-won li>div{min-width:0;flex:1}
.xc-won-top{display:flex;justify-content:space-between;gap:.5rem;align-items:flex-start;font-size:.88rem;color:var(--xc-text)}
.xc-won p{margin:.3rem 0 0;font-size:.8rem;color:var(--xc-dim);line-height:1.4}
.xc-won .xc-got{color:var(--xc-dim)}
.xc-code{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;margin-top:.35rem}
.xc-copy{min-height:44px;font-size:.85rem;font-weight:700;padding:.2rem .55rem;border-radius:.4rem;border:1px solid var(--xc-line);background:var(--xc-soft);color:var(--xc-text);cursor:pointer}
.xc-copy:focus-visible,.xc-jump a:focus-visible{outline:3px solid #facc15;outline-offset:2px}
.xc-copied{font-size:.72rem;color:#16a34a}
.xc-jump{margin:1rem 0 0}.xc-jump a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:.6rem 1rem;border-radius:.8rem;font-weight:800;color:#291d00;background:#facc15;text-decoration:none}
.xc-door{scroll-margin-top:6rem}
.xc-won code{display:inline-block;padding:.15rem .45rem;border-radius:.35rem;background:var(--xc-bg);font-weight:700;user-select:all}
.xc-tag{flex:none;font-size:.62rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:.15rem .5rem;border-radius:999px;color:var(--xc-r);border:1px solid color-mix(in srgb,var(--xc-r) 60%,transparent)}
.xc-pic{display:block;width:100%;max-height:9rem;object-fit:cover;border-radius:.5rem;margin-top:.45rem}
.xc-link{display:inline-block;margin-top:.35rem;font-weight:700;text-decoration:underline;font-size:.82rem}
.xc-odds{display:grid;gap:.6rem}
.xc-odd>div:first-child{display:flex;justify-content:space-between;font-size:.86rem;margin-bottom:.25rem;color:var(--xc-r)}
.xc-odd>div:first-child span:last-child{color:var(--xc-dim)}
.xc-odd-bar{height:.3rem}
.xc-odd-bar span{display:block;height:100%;background:var(--xc-r);border-radius:999px}
.xc-note{margin:.8rem 0 0;font-size:.76rem;color:var(--xc-dim);line-height:1.45}
@keyframes xc-glow{50%{box-shadow:0 0 0 4px rgba(250,204,21,.35)}}
@keyframes xc-burst{0%{opacity:0;transform:scale(.4)}35%{opacity:1}100%{opacity:0;transform:scale(1.6)}}
@keyframes xc-rise{0%{transform:scale(.2) rotate(-20deg);opacity:0}100%{transform:none;opacity:1}}
@keyframes xc-pop{0%{transform:perspective(30rem) rotateY(-80deg);opacity:.3}100%{transform:none;opacity:1}}
@media (prefers-reduced-motion:reduce){.xc-door,.xc-door *,.xc-reveal::after{animation:none!important;transition:none!important}.xc-ready:hover{transform:none}}
@media (max-width:40rem){.xc-stats{width:100%}.xc-stat{padding:.6rem .65rem}.xc-stat .xc-big{font-size:1.2rem}}
@media (max-width:30rem){.xc-hero{padding:1.2rem}.xc-grid{grid-template-columns:repeat(auto-fill,minmax(5.2rem,1fr));grid-auto-rows:minmax(6.6rem,auto)}.xc-24 .xc-n{font-size:2.6rem}.xc-open .xc-n{font-size:1.2rem}.xc-what{font-size:.72rem}}
</style>';
    }


    /** Local, decorative artwork. No remote assets, reward data or interactive elements. */
    private static function festiveScene(): string
    {
        return <<<'HTML'
<div class="xc-scene" aria-hidden="true">
<svg class="xc-scene-left" viewBox="0 0 220 310" focusable="false" xmlns="http://www.w3.org/2000/svg">
<defs><radialGradient id="xc-lamp"><stop stop-color="#ffe4a0"/><stop offset=".35" stop-color="#f8b451" stop-opacity=".7"/><stop offset="1" stop-color="#e79531" stop-opacity="0"/></radialGradient><linearGradient id="xc-ribbon" x2="1" y2="1"><stop stop-color="#ffe5a0"/><stop offset=".5" stop-color="#bd7a28"/><stop offset="1" stop-color="#ffe5a0"/></linearGradient></defs>
<circle cx="68" cy="170" r="95" fill="url(#xc-lamp)"/>
<path d="M0 55 74 9 44 53 114 28 75 70 135 55 74 105 0 130Z" fill="#144c38"/><path d="M0 62 61 24M7 79 92 44M14 103 107 67" stroke="#71937a" stroke-width="3" stroke-linecap="round"/>
<path d="M0 54Q31 27 60 24L48 35 82 29 60 48 101 43 75 59Q39 63 0 84Z" fill="#e1edf4" opacity=".85"/>
<circle cx="38" cy="76" r="9" fill="#a82132"/><circle cx="52" cy="83" r="7" fill="#d84b4c"/><circle cx="63" cy="72" r="7" fill="#bd303b"/>
<path d="M35 139h66l-9-17H44z" fill="#332820" stroke="#c9934b" stroke-width="3"/><path d="M57 121v-8a11 11 0 0 1 22 0v8" fill="none" stroke="#c9934b" stroke-width="4"/>
<rect x="41" y="140" width="54" height="81" rx="6" fill="#b77431" stroke="#f6c574" stroke-width="3"/><rect x="48" y="147" width="40" height="66" rx="3" fill="#40291c"/><rect x="62" y="179" width="12" height="28" rx="2" fill="#ffdd91"/><path d="M68 178c-10-10 5-12 0-23 13 13 8 19 0 23" fill="#fff3ba"/><path d="M48 147v66m40-66v66M40 222h56" stroke="#d7a65a" stroke-width="5"/>
<rect x="105" y="202" width="68" height="66" rx="6" fill="#9a2330" stroke="#df6262" stroke-width="2"/><rect x="132" y="201" width="14" height="67" fill="url(#xc-ribbon)"/><path d="M106 219h67" stroke="#f1ca7b" stroke-width="8"/><path d="M139 203c-41-22-19-39-2-2 22-38 42-15 2 2" fill="none" stroke="#f6ca71" stroke-width="6"/>
<rect x="19" y="235" width="73" height="41" rx="4" fill="#285941" stroke="#81ae8e" stroke-width="2"/><path d="M54 235v41M19 249h73" stroke="#edba62" stroke-width="8"/>
<path d="M0 275Q35 254 76 274T151 270 220 283V310H0Z" fill="#b8d5e6" opacity=".65"/><path d="M0 279Q37 263 76 282T151 280 220 292" fill="none" stroke="#eef8ff" stroke-width="7" opacity=".85"/>
</svg>
<svg class="xc-scene-right" viewBox="0 0 180 250" focusable="false" xmlns="http://www.w3.org/2000/svg"><path d="M180 0 99 32 137 30 55 72 102 66 16 117 95 108 39 154 180 124Z" fill="#194b35"/><path d="M180 18 105 44M170 44 70 87M160 73 70 126" fill="none" stroke="#6b9476" stroke-width="3"/><path d="M180 1 120 27 139 28 87 49 105 54 62 74 103 68 180 34Z" fill="#e0edf3" opacity=".8"/><path d="M141 63v37M86 89v39" stroke="#e9b65e" stroke-width="2"/><circle cx="141" cy="119" r="19" fill="#a52b39" stroke="#f2bc70" stroke-width="2"/><circle cx="86" cy="142" r="14" fill="#c9903d" stroke="#ffe0a2" stroke-width="2"/><circle cx="135" cy="112" r="5" fill="#f3a5a0" opacity=".7"/><circle cx="40" cy="103" r="4" fill="#ffe2a1"/><circle cx="113" cy="47" r="4" fill="#ffe2a1"/></svg>
</div>
HTML;
    }

    private static function heroArt(): string
    {
        return <<<'HTML'
<div class="xc-hero-art" aria-hidden="true"><svg viewBox="0 0 390 200" focusable="false" xmlns="http://www.w3.org/2000/svg">
<defs><linearGradient id="xc-gift-red" x2=".8" y2="1"><stop stop-color="#e44b49"/><stop offset=".65" stop-color="#8d1d2c"/><stop offset="1" stop-color="#54121d"/></linearGradient><linearGradient id="xc-gift-gold" x2="1" y2=".8"><stop stop-color="#fff1b5"/><stop offset=".4" stop-color="#c88a37"/><stop offset=".7" stop-color="#ffdc82"/><stop offset="1" stop-color="#92601f"/></linearGradient></defs>
<g fill="#fddc91"><circle cx="42" cy="45" r="2"/><circle cx="100" cy="20" r="3"/><circle cx="292" cy="32" r="3"/><circle cx="348" cy="80" r="2"/><path d="M325 13 328 24 339 27 328 30 325 41 322 30 311 27 322 24Z"/><path d="M66 88 68 94 75 96 68 98 66 105 64 98 57 96 64 94Z"/></g>
<path d="M0 185 78 132 66 153 126 115 108 146 159 131 107 190Z" fill="#246448"/><path d="M390 195 314 134 326 157 270 120 285 148 242 136 291 196Z" fill="#286346"/>
<path d="M0 187Q36 172 76 182T152 180 235 181 313 178 390 185V200H0Z" fill="#c9dce6" opacity=".8"/>
<rect x="87" y="106" width="80" height="79" rx="6" fill="#195941" stroke="#5b9270" stroke-width="2"/><path d="M126 107v78M87 128h80" stroke="url(#xc-gift-gold)" stroke-width="12"/><path d="M126 105c-42-25-10-47 0 0 14-44 41-24 0 0" fill="none" stroke="#f4c870" stroke-width="7"/>
<rect x="151" y="77" width="134" height="111" rx="7" fill="url(#xc-gift-red)" stroke="#ff9a79" stroke-width="2"/><rect x="146" y="72" width="144" height="23" rx="5" fill="#b52c39" stroke="#ec6660" stroke-width="2"/><path d="M214 73v114M152 112h133" stroke="url(#xc-gift-gold)" stroke-width="20"/><path d="M215 75c-67-40-45-83-14-51 9 11 13 33 14 51 9-51 49-64 61-39 6 13-27 31-61 39Z" fill="none" stroke="url(#xc-gift-gold)" stroke-width="10"/><circle cx="215" cy="75" r="11" fill="#ffda83"/><path d="m215 77-30 27m30-27 38 24" stroke="#edbc67" stroke-width="8" stroke-linecap="round"/>
<g fill="#ffd38a" opacity=".75"><path d="m174 137 4 9 9 4-9 4-4 9-4-9-9-4 9-4Z"/><path d="m254 137 3 7 7 3-7 3-3 7-3-7-7-3 7-3Z"/></g>
<circle cx="307" cy="171" r="18" fill="#a92b36" stroke="#f9ba68" stroke-width="2"/><circle cx="302" cy="164" r="5" fill="#ffaaa0" opacity=".6"/><path d="M145 73q33-12 62 0l-9 6h-53z" fill="#f3f8fa" opacity=".9"/>
</svg></div>
HTML;
    }

    private static function eveArt(): string
    {
        return <<<'HTML'
<div class="xc-eve-art" aria-hidden="true"><svg viewBox="0 0 440 180" preserveAspectRatio="xMidYMax slice" focusable="false" xmlns="http://www.w3.org/2000/svg">
<defs><linearGradient id="xc-eve-sky" x2="0" y2="1"><stop stop-color="#101c33"/><stop offset="1" stop-color="#405269"/></linearGradient><radialGradient id="xc-eve-light"><stop stop-color="#ffcd75" stop-opacity=".9"/><stop offset="1" stop-color="#ffb24c" stop-opacity="0"/></radialGradient></defs>
<rect width="440" height="180" fill="url(#xc-eve-sky)"/><circle cx="351" cy="42" r="25" fill="#e4ecdb" opacity=".7"/><g fill="#e8f3fa" opacity=".8"><circle cx="45" cy="25" r="2"/><circle cx="124" cy="42" r="1.8"/><circle cx="188" cy="17" r="2"/><circle cx="267" cy="28" r="1.5"/><circle cx="404" cy="60" r="2"/></g>
<path d="M0 140 85 60 151 122 235 47 322 129 385 70 440 123V180H0Z" fill="#263e4d"/><path d="M0 150Q85 127 158 151T308 141 440 147V180H0Z" fill="#a8bdce"/>
<g fill="#183c38" stroke="#b6d2d7" stroke-width="2"><path d="M38 52 13 105h13L5 136h64l-21-31h13Z"/><path d="M93 78 72 118h10l-18 25h58l-19-25h10Z"/><path d="M389 56 359 111h16l-25 34h80l-26-34h15Z"/><path d="M334 91 314 126h10l-16 20h52l-17-20h10Z"/></g>
<circle cx="291" cy="132" r="52" fill="url(#xc-eve-light)"/><path d="M240 110h90v44h-90Z" fill="#75432e" stroke="#d09361" stroke-width="2"/><path d="M229 112 284 72 343 112Z" fill="#e5edf2" stroke="#bbcbd5" stroke-width="3"/><rect x="254" y="121" width="17" height="17" fill="#ffd18a"/><rect x="300" y="121" width="17" height="17" fill="#ffd18a"/><path d="M262 121v17m-8-9h17m37-8v17m-8-9h17" stroke="#93532d" stroke-width="2"/><rect x="278" y="125" width="15" height="29" fill="#422c26"/>
<g fill="#ffd178"><circle cx="381" cy="106" r="3"/><circle cx="399" cy="122" r="3"/><circle cx="370" cy="133" r="3"/><path d="m389 47 3 8 8 1-7 5 2 8-6-5-7 5 2-8-6-5 8-1Z"/></g><path d="M0 165Q65 147 130 165T259 162 382 158 440 169V180H0Z" fill="#e1eaf2"/>
</svg></div>
HTML;
    }

    /** The calendar is a seasonal destination; these colors do not escape its root. */
    private static function festiveStyles(): string
    {
        return <<<'HTML'
<style>
.xc.xc-festive{--xc-text:#fff8e9;--xc-dim:#c7d6cf;--xc-panel:#122820;--xc-bg:#0d191b;--xc-line:#526450;--xc-accent:#ffcf70;--xc-soft:#ffffff14;position:relative;isolation:isolate;box-sizing:border-box;max-width:90rem;width:100%;margin:clamp(1rem,2.7vw,2.5rem) auto 3rem;padding:clamp(.75rem,2.2vw,2rem);border:1px solid #6b65454d;border-radius:1.35rem;color:var(--xc-text);background:radial-gradient(ellipse at 2% 12%,#1c493d88,transparent 42%),radial-gradient(ellipse at 95% 0%,#6e292c55,transparent 45%),linear-gradient(145deg,#0c161b,#0d211d 60%,#151b24);box-shadow:0 24px 70px #0005;overflow:hidden}
.xc-festive .xc-scene{position:absolute;inset:0;pointer-events:none;z-index:-1;overflow:hidden;background-image:radial-gradient(circle at 7% 21%,#fff5cd9c 0 1px,transparent 2px),radial-gradient(circle at 60% 19%,#f9d487aa 0 1px,transparent 2px),radial-gradient(circle at 84% 78%,#e0f0f3aa 0 1px,transparent 2px);background-size:121px 137px,193px 173px,233px 211px}
.xc-festive .xc-scene svg{position:absolute;width:clamp(7rem,15vw,14rem);height:auto;opacity:.65}
.xc-festive .xc-scene-left{left:0;bottom:0}
.xc-festive .xc-scene-right{right:0;top:0}
.xc-festive .xc-hero{position:relative;isolation:isolate;overflow:hidden;padding:clamp(1.35rem,3vw,2.2rem);border-color:#ca9b5390;border-radius:1.05rem;background:radial-gradient(ellipse at 80% 28%,#bd71394d,transparent 52%),linear-gradient(105deg,#163d30 0%,#17382d 36%,#392223 76%,#54262d);box-shadow:inset 0 1px 0 #ffe6aa38,0 6px 26px #0005}
.xc-festive .xc-hero::before,.xc-festive .xc-card::before,.xc-festive .xc-door::before{content:"";position:absolute;top:0;left:0;right:0;height:6px;border-radius:inherit;pointer-events:none;z-index:2;background:linear-gradient(180deg,#f3f8fb 0%,#d1e4ebbd 45%,transparent 100%);opacity:.85}
.xc-festive .xc-hero::before{height:8px}
.xc-festive .xc-hero-art{position:absolute;bottom:-1rem;right:2%;width:min(37%,25rem);height:auto;z-index:-1;opacity:.55;pointer-events:none}
.xc-festive .xc-hero-art svg,.xc-festive .xc-eve-art svg{display:block;width:100%;height:auto}
.xc-festive .xc-hero-top,.xc-festive .xc-progress{position:relative;z-index:1}
.xc-festive .xc-hero h1{font-family:Georgia,"Times New Roman",serif;font-weight:700;font-size:clamp(1.9rem,4vw,3.3rem);letter-spacing:-.025em;line-height:1.12;text-shadow:0 2px 12px #0007}
.xc-festive .xc-year{color:#ffdc89;text-shadow:0 0 24px #e6a84566}
.xc-festive .xc-badge{color:#ffe0a0;background:#4b2224;border-color:#b87553;box-shadow:0 0 16px #ecaa4a28}
.xc-festive .xc-hero p{color:#e1e9e1;max-width:35rem}
.xc-festive .xc-stat{background:#121d1ee8;border-color:#d4ad6959;box-shadow:inset 0 1px 0 #fff2}
.xc-festive .xc-stat .xc-big{color:#fff3dc}
.xc-festive .xc-bar{height:.6rem;background:#0b1417b8;border:1px solid #ffffff24}
.xc-festive .xc-bar span{background:linear-gradient(90deg,#35bb6c,#b3e766 50%,#ffcf70);box-shadow:inset 0 1px 0 #fff8,0 0 14px #ffcf7088}
.xc-festive .xc-head h2::after{content:" ❄";color:#ffcf70;font-size:1.1rem;margin-inline-start:.35rem}
.xc-festive .xc-main{gap:clamp(1rem,2vw,1.6rem)}
.xc-festive .xc-grid{gap:.75rem;grid-auto-rows:minmax(8rem,auto)}
.xc-festive .xc-door{isolation:isolate;min-width:0;border-radius:.9rem;padding:.9rem .45rem .65rem;background:linear-gradient(155deg,#223036,#131d25);border-color:#69767c;box-shadow:inset 0 1px 10px #dcefff0d,0 4px 10px #0004}
.xc-festive .xc-door .xc-n{color:#b4c3ce;text-shadow:0 2px 3px #0008}
.xc-festive .xc-door .xc-pill{white-space:normal;max-width:100%;background:#0b141bc9;color:#d4dfe5;border-color:#75818a80}
.xc-festive .xc-door .xc-rar{color:var(--xc-r);border-color:color-mix(in srgb,var(--xc-r) 65%,transparent)}
.xc-festive .xc-open{background:radial-gradient(ellipse at 50% 10%,#3b855440,transparent 72%),linear-gradient(145deg,#19442f,#0b241e);border-color:color-mix(in srgb,var(--xc-r) 55%,#5fb97b);box-shadow:inset 0 0 15px #57c57d19,0 4px 14px #0004}
.xc-festive .xc-open .xc-n,.xc-festive .xc-ready .xc-n{color:#fff8e9}
.xc-festive .xc-ready{background:linear-gradient(145deg,#21603c,#103725);border-color:#78d99a}
.xc-festive .xc-ready .xc-go{background:#91e4aa;color:#0c2918;border-color:#91e4aa}
.xc-festive .xc-missed{background:repeating-linear-gradient(135deg,#68252f 0 11px,#481d27 11px 22px);border-color:#a34e52}
.xc-festive .xc-missed .xc-n{color:#ff9a9a;opacity:1}
.xc-festive .xc-missed .xc-gone{color:#ffc1bd;background:#41141b;border-color:#c86d70}
.xc-festive .xc-shut .xc-n{color:#a7b5c3}
.xc-festive .xc-24{grid-column:span 2;grid-row:span 2;border:2px solid #e6b96b;background:#172b3b;box-shadow:0 0 22px #eeb45d2b;padding:2.1rem .7rem 1rem}
.xc-festive .xc-eve-art{position:absolute;inset:auto 0 0;z-index:-1;pointer-events:none;opacity:.58}
.xc-festive .xc-eve-art::after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,#101f2bdd,transparent 65%)}
.xc-festive .xc-eve-art svg{width:100%;height:100%;min-height:8rem;object-fit:cover}
.xc-festive .xc-24 .xc-n,.xc-festive .xc-eve{color:#ffe0a1;text-shadow:0 2px 6px #000}
.xc-festive .xc-24.xc-open{background:#173d2d}
.xc-festive .xc-24.xc-missed{background:#4f222a}
.xc-festive .xc-door.xc-today{border-color:#ffcf70;box-shadow:0 0 0 2px #ffcf7044,inset 0 0 24px #ffcf7028,0 0 19px #e9a43e4f}
.xc-festive .xc-ready.xc-today{background:linear-gradient(150deg,#745020,#33261b);animation:none}
.xc-festive .xc-today .xc-go{color:#2e1a00;background:#ffcf70;border-color:#ffcf70}
.xc-festive .xc-door button{z-index:3}
.xc-festive .xc-ready:hover{border-color:#ffe5a6;box-shadow:0 0 16px #ffcf7066}
.xc-festive .xc-ready:focus-within{outline:3px solid #fff1ba;outline-offset:3px}
.xc-festive .xc-card{position:relative;min-width:0;overflow:hidden;background:linear-gradient(155deg,#18372d,#10221f);border-color:#c19a5e80;box-shadow:0 5px 22px #0004}
.xc-festive .xc-card-head{border-bottom:1px solid #e7c68829;padding-bottom:.65rem}
.xc-festive .xc-next{background:linear-gradient(115deg,#492329,#6a3b2b 75%,#55352b);border-color:#e4b46da0}
.xc-festive .xc-next .xc-label{color:#ffdb91}
.xc-festive .xc-next .xc-big{color:#fff1cf;text-shadow:0 0 14px #f4ba6c66}
.xc-festive .xc-won-list{scrollbar-color:#d0a15e #12251e}
.xc-festive .xc-won li{border-color:#98b5a126}
.xc-festive .xc-odd-bar{height:.38rem;background:#071713b3}
.xc-festive .xc-odd-bar span{box-shadow:0 0 8px color-mix(in srgb,var(--xc-r) 50%,transparent)}
.xc-festive .xc-link{color:#ffdc91}
.xc-festive .xc-copied{color:#a6eab7}
.xc-festive .xc-jump a{background:#ffcf70;color:#301c0b}
@media(max-width:64rem){.xc-festive .xc-hero-art{opacity:.3;width:44%}.xc-festive .xc-side{grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr));align-items:start}}
@media(max-width:40rem){.xc.xc-festive{border-radius:.85rem;padding:.75rem;margin-top:1rem}.xc-festive .xc-hero{padding:1rem}.xc-festive .xc-hero-art{width:56%;opacity:.18}.xc-festive .xc-scene svg{opacity:.24}.xc-festive .xc-grid{grid-template-columns:repeat(auto-fill,minmax(5rem,1fr));gap:.5rem;grid-auto-rows:minmax(7rem,auto)}.xc-festive .xc-24{grid-column:span 2;grid-row:span 2}.xc-festive .xc-door .xc-pill{font-size:.59rem;padding:.2rem .35rem}.xc-festive .xc-side{grid-template-columns:minmax(0,1fr)}}

/* Native modal: a theatrical reveal, confined to this calendar, with no external assets. */
.xc-festive .xc-celebration{position:fixed;inset:0;margin:auto;padding:0;width:min(36rem,calc(100% - 1.5rem));max-height:calc(100% - 1.5rem);border:1px solid #e6b96b;border-radius:1.45rem;color:#fff4db;background:radial-gradient(ellipse at 50% 34%,#783d25,#291b20 52%,#102722 100%);box-shadow:0 0 70px #edb04c66,0 20px 90px #000b;overflow:auto;text-align:center;overscroll-behavior:contain}
.xc-festive .xc-celebration::backdrop{background:#071012bd;backdrop-filter:blur(4px)}
.xc-festive .xc-celebration-inner{position:relative;isolation:isolate;padding:1.3rem clamp(.8rem,4vw,2rem) 1.6rem;overflow:hidden}
.xc-festive .xc-stage{height:clamp(9rem,33vh,16rem);position:relative;display:grid;place-items:center;isolation:isolate;pointer-events:none}
.xc-festive .xc-rays,.xc-festive .xc-halo{position:absolute;inset:50% auto auto 50%;width:32rem;height:32rem;translate:-50% -50%;border-radius:50%;pointer-events:none}
.xc-festive .xc-rays{background:repeating-conic-gradient(from 6deg,#ffdf895e 0deg 5deg,transparent 11deg 24deg);mask-image:radial-gradient(circle,#000 6%,transparent 68%);animation:xc-rays 2.8s .65s ease-out both}
.xc-festive .xc-halo{background:radial-gradient(circle,#fff6c4 0%,#ffb83d99 13%,#ed913d45 33%,transparent 64%);animation:xc-halo 2.2s .55s ease-out both}
.xc-festive .xc-gift{position:relative;width:clamp(8.5rem,25vw,13rem);height:clamp(6.7rem,21vw,10rem);margin-top:2rem;z-index:2;animation:xc-gift-enter .85s cubic-bezier(.2,1.3,.4,1) both}
.xc-festive .xc-gift-base,.xc-festive .xc-gift-lid{position:absolute;border:1px solid #ffa97e;background:linear-gradient(100deg,#690f25,#cb3643 35%,#9f1f34 70%,#521022);box-shadow:inset 0 2px 6px #ffd4af66,0 13px 20px #0008}
.xc-festive .xc-gift-base{inset:18% 4% 0;border-radius:.5rem .5rem 1rem 1rem}
.xc-festive .xc-gift-base::before,.xc-festive .xc-gift-lid::before{content:"";position:absolute;inset:0 39%;background:linear-gradient(100deg,#8c5115,#ffe6a0 33%,#c88a37 65%,#ffe8ae);box-shadow:0 0 8px #f4c96855}
.xc-festive .xc-gift-base::after{content:"";position:absolute;inset:29% 0 auto;height:14%;background:linear-gradient(#ffdf8b,#be7b29,#ffdd8d)}
.xc-festive .xc-gift-lid{inset:0 0 auto;height:29%;border-radius:.5rem;transform-origin:20% 100%;animation:xc-lid 1.7s .65s cubic-bezier(.2,.8,.2,1) both}
.xc-festive .xc-gift-lid i,.xc-festive .xc-gift-lid b{position:absolute;bottom:93%;width:43%;height:100%;border:.55rem solid #f4c66b;border-radius:65% 60% 10% 55%;box-shadow:inset 0 0 12px #9f641e,0 0 9px #ffdb8d88}
.xc-festive .xc-gift-lid i{right:50%;transform:rotate(22deg)}
.xc-festive .xc-gift-lid b{left:50%;transform:scaleX(-1) rotate(22deg)}
.xc-festive .xc-confetti{position:absolute;inset:0;z-index:3;pointer-events:none}
.xc-festive .xc-confetti i{position:absolute;left:50%;top:50%;width:8px;height:13px;border-radius:2px;background:#ffdd86;box-shadow:0 0 9px #ffca6b;animation:xc-confetti 2s calc(.85s + var(--delay)) cubic-bezier(.15,.55,.3,1) both}
.xc-festive .xc-confetti i:nth-child(4n+2){background:#df4357}.xc-festive .xc-confetti i:nth-child(4n+3){background:#7dcd9d}.xc-festive .xc-confetti i:nth-child(4n){background:#fff5da;width:7px;height:7px;border-radius:50%}
.xc-festive .xc-celebration-card{position:relative;z-index:4;margin:-1.1rem auto 1rem;padding:1.15rem clamp(.7rem,3vw,1.5rem);max-width:29rem;border:2px solid #edba63;border-radius:.85rem;background:linear-gradient(145deg,#fff1ce,#eac382);color:#542018;box-shadow:0 0 0 5px #f5ca7033,0 0 35px color-mix(in srgb,var(--xc-r) 50%,#f2ba5c);overflow-wrap:anywhere;animation:xc-card-rise .85s 1.55s cubic-bezier(.2,1.15,.35,1) both}
.xc-festive .xc-celebration-day{font-size:.76rem;text-transform:uppercase;letter-spacing:.13em;font-weight:800;color:#6b4021}
.xc-festive .xc-celebration-card h2{font-family:Georgia,"Times New Roman",serif;font-size:clamp(1.5rem,5vw,2.4rem);line-height:1.1;color:#781e25;margin:.45rem 0 .7rem}
.xc-festive .xc-celebration-result{font-size:clamp(1rem,3vw,1.35rem);line-height:1.45;font-weight:750;margin:0;color:#542018}
.xc-festive .xc-celebration-continue{min-height:44px;min-width:9rem;padding:.65rem 1.5rem;color:#36200d;background:linear-gradient(#ffe8a5,#dfa64b);border:1px solid #ffefbd;border-radius:999px;font-weight:800;cursor:pointer;box-shadow:0 0 18px #f4bd5b55}
.xc-festive .xc-celebration-continue:focus-visible{outline:3px solid #fff4d0;outline-offset:3px}
@keyframes xc-gift-enter{0%{opacity:0;transform:scale(.3) rotate(-13deg)}70%{opacity:1;transform:scale(1.08) rotate(3deg)}100%{transform:none}}
@keyframes xc-lid{0%,15%{transform:none}30%{transform:translateY(-8%) rotate(-7deg)}100%{transform:translate(-17%,-155%) rotate(-18deg)}}
@keyframes xc-rays{0%{opacity:0;rotate:-25deg;scale:.35}35%{opacity:.9}100%{opacity:.55;rotate:18deg;scale:1}}
@keyframes xc-halo{0%{opacity:0;scale:.25}45%{opacity:1;scale:1.1}100%{opacity:.65;scale:1}}
@keyframes xc-confetti{0%{opacity:0;transform:translate(0,0) scale(.2)}12%{opacity:1}72%{opacity:1}100%{opacity:0;transform:translate(var(--dx),var(--dy)) rotate(var(--turn)) scale(.65)}}
@keyframes xc-card-rise{0%{opacity:0;transform:translateY(2rem) scale(.65)}100%{opacity:1;transform:none}}
@media(prefers-reduced-motion:reduce){.xc-festive .xc-celebration *{animation:none!important;transition:none!important}.xc-festive .xc-gift-lid{transform:translate(-17%,-155%) rotate(-18deg)}.xc-festive .xc-confetti{display:none}.xc-festive .xc-rays,.xc-festive .xc-halo{opacity:.5}}
@media(prefers-reduced-motion:reduce){.xc-festive .xc-door,.xc-festive .xc-door *,.xc-festive .xc-reveal::after{animation:none!important;transition:none!important}}
</style>
HTML;
    }

    /** The card on the dashboard (hook "pages.dashboard"), in December for subscribers. */
    private static function card(): array
    {
        try {
            $user = Auth::user();
            if (!self::showFor($user)) {
                return [];
            }
            $now = self::now();
            $opened = self::opened($user, (int) $now->format('Y'));
            $catchUp = self::rules()['catch_up'];
            $ready = count(array_filter(range(1, 24), fn ($day) => !isset($opened[$day]) && Calendar::canOpen($day, $now, $catchUp)));
        } catch (Throwable $e) {
            return [];
        }
        $e = fn ($v) => e((string) $v);
        $text = $ready > 0
            ? PaywarrSeasons::t(':n door(s) ready to open.', ['n' => $ready])
            : PaywarrSeasons::t('All doors so far are open. See you tomorrow!');

        return ['view' => new HtmlString('<a href="' . $e(route('seasons.calendar')) . '" class="bg-background-secondary border border-neutral" style="display:flex;gap:1rem;align-items:center;border-radius:1rem;padding:1rem 1.3rem;margin-top:1.5rem">'
            . '<span style="font-size:2rem">🎄</span><span><span style="display:block;font-weight:700;font-size:1.1rem">' . $e(PaywarrSeasons::t('Christmas calendar')) . '</span>'
            . '<span style="opacity:.8">' . $e($text) . '</span></span></a>')];
    }
}
