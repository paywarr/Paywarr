<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Models\User;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionActions;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionCopy;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionPayments;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSettings;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\OneTimeAccess;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\PoolFull;
use Throwable;

class PaywarrShopAccess extends Page
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-lock-line';
    protected static ?string $navigationLabel = 'Shop access';
    protected static ?string $title = 'Shop access';
    protected static ?string $slug = 'paywarr-shop-access';
    protected string $view = 'wizarr::admin.shop-access';

    public const TABS = ['applications' => 'Applications & invitations', 'members' => 'Members & places', 'settings' => 'Access settings', 'premium' => 'Premium Access', 'texts' => 'Portal texts'];

    /** Tabs only staff who configure shop access see. */
    private const CONFIGURE_TABS = ['settings', 'premium', 'texts'];

    /** The two ways to buy access are independent switches; together they are this one choice. */
    public const PAID_ACCESS = ['off' => 'Disabled', 'onetime' => 'One-time Access: a fee, without a product',
        'product' => 'Product Access: buy one of the products below', 'both' => 'Both: the customer chooses'];

    public const SEAT_PAGE = 25;

    /** The open tab; kept in the URL so a reload or a saved form returns to it. Drafts live in the properties below. */
    #[Url(as: 'tab')]
    public string $tab = 'applications';

    // Applications & invitations: pending first.
    public string $recordState = 'pending';

    /** Ticked applications on the open page, as "version:email": the version is what was on the screen. */
    public array $picked = [];

    // Members & places: one searchable, paginated list.
    public string $seatSearch = '';
    public string $seatPool = 'all';
    public string $seatState = 'current';
    public int $seatPage = 1;

    public string $mode = 'public';
    public bool $accepting = false;
    public string $questions = '';
    public string $confirmation = '';
    public string $address = '';
    public int $days = 7;
    public string $lookup = '';
    public string $account = '';
    public array $copy = [];
    // Capacity and paid access: empty number fields mean unlimited or until revoked.
    public string $ordinaryCapacity = '';
    public string $ordinaryDays = '';
    public array $sales = [];
    public string $paidAccess = 'off';
    public array $oneTime = [];
    public string $oneTimeCapacity = '';
    public string $oneTimeDays = '';
    public string $premiumCapacity = '';
    /** Per-service limits, by Paymenter server id ('' = unlimited). */
    public array $premiumLimits = [];

    #[Locked]
    public ?int $seatId = null;
    #[Locked]
    public array $poolVersions = [];
    #[Locked]
    public int $salesRevision = 0;
    #[Locked]
    public int $oneTimeRevision = 0;

    #[Locked]
    public int $copyRevision = 0;

    #[Locked]
    public int $revision = 0;
    #[Locked]
    public string $activeMode = 'public';
    #[Locked]
    public ?string $selected = null;
    #[Locked]
    public ?int $selectedVersion = null;
    #[Locked]
    public ?array $preview = null;
    #[Locked]
    public array $cursors = [];

    public static function canAccess(): bool
    {
        return !session()->has('impersonating') && (bool) Auth::user()?->hasPermission('admin.users.viewAny');
    }

    public static function getNavigationBadge(): ?string
    {
        if (!self::canAccess()) {
            return null;
        }
        try {
            $count = AdmissionActions::review()->pendingCount();

            return $count > 0 ? (string) $count : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pending access applications';
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
        if (!isset(self::TABS[$this->tab]) || (in_array($this->tab, self::CONFIGURE_TABS, true) && !AdmissionSettings::canConfigure())) {
            $this->tab = 'applications';
        }
        $this->loadSettings();
        if (AdmissionSettings::canConfigure()) {
            $this->loadCopy();
            $this->loadCapacity();
        }
    }

    private function loadCapacity(): void
    {
        try {
            $pools = (new AdmissionSeats)->pools();
            $sales = AdmissionPayments::read();
            $oneTime = OneTimeAccess::read();
        } catch (Throwable) {
            return;
        }
        $this->poolVersions = array_map(fn ($pool) => $pool['version'], $pools);
        $this->ordinaryCapacity = (string) ($pools['ordinary']['capacity'] ?? '');
        $this->ordinaryDays = (string) ($pools['ordinary']['validity_days'] ?? '');
        $this->premiumCapacity = (string) ($pools['premium']['capacity'] ?? '');
        $this->paidAccess = self::paidAccess($sales['mode'], $oneTime['enabled']);
        $this->oneTimeCapacity = (string) ($pools[OneTimeAccess::POOL]['capacity'] ?? '');
        $this->oneTimeDays = (string) ($pools[OneTimeAccess::POOL]['validity_days'] ?? '');
        $this->oneTimeRevision = $oneTime['version'];
        $this->oneTime = array_intersect_key($oneTime, array_flip(['fee', 'currency', 'terms']));
        $this->salesRevision = $sales['version'];
        unset($sales['version']);
        $this->premiumLimits = array_map(fn ($limit) => $limit === null ? '' : (string) $limit, $sales['limits']);
        unset($sales['limits']);
        $sales['gateways'] = array_map('strval', $sales['gateways']);
        $sales['products'] = array_map('strval', $sales['products']);
        $this->sales = $sales;
    }

    private static function paidAccess(string $products, bool $oneTime): string
    {
        return $products === 'off' ? ($oneTime ? 'onetime' : 'off') : ($oneTime ? 'both' : 'product');
    }

    private static function optional(string $value): ?int
    {
        return trim($value) === '' ? null : (int) $value;
    }

    public function saveOrdinary(): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        $this->validate(['ordinaryCapacity' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'ordinaryDays' => ['nullable', 'integer', 'min:1', 'max:36500']]);
        try {
            (new AdmissionSeats)->configure('ordinary', self::optional($this->ordinaryCapacity), self::optional($this->ordinaryDays), $this->poolVersions['ordinary'] ?? -1);
            $this->loadCapacity();
            Notification::make()->title('Ordinary places saved')->body('Nobody loses access when you lower the limit; only new places stop.')->success()->send();
        } catch (Throwable) {
            $this->addError('ordinaryCapacity', 'Could not save. Refresh if another administrator changed the limits.');
        }
    }

    public function saveSales(): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        $this->validate(['paidAccess' => ['required', 'in:' . implode(',', array_keys(self::PAID_ACCESS))],
            'oneTimeCapacity' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'oneTimeDays' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'premiumCapacity' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'premiumLimits.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'sales.hold_minutes' => ['required', 'integer'], 'sales.settle_hours' => ['required', 'integer']]);
        $ids = fn ($values) => array_values(array_map('intval', array_filter((array) $values, 'is_numeric')));
        $sales = $this->sales;
        $sales['mode'] = in_array($this->paidAccess, ['product', 'both'], true) ? 'on' : 'off';
        $sales['hold_minutes'] = (int) $sales['hold_minutes'];
        $sales['settle_hours'] = (int) $sales['settle_hours'];
        $sales['gateways'] = $ids($sales['gateways'] ?? []);
        $sales['products'] = $ids($sales['products'] ?? []);
        $sales['multiple'] = (bool) ($sales['multiple'] ?? false);
        $sales['terms'] = (string) ($sales['terms'] ?? '');
        $sales['limits'] = array_map(fn ($limit) => self::optional((string) $limit), $this->premiumLimits);
        try {
            // Both or neither: a stale or refused part never leaves the other half saved.
            DB::transaction(function () use ($sales): void {
                AdmissionPayments::save($sales, self::optional($this->premiumCapacity), $this->salesRevision, $this->poolVersions['premium'] ?? -1);
                OneTimeAccess::save(['enabled' => in_array($this->paidAccess, ['onetime', 'both'], true), 'fee' => str_replace(',', '.', trim((string) ($this->oneTime['fee'] ?? ''))),
                    'currency' => (string) ($this->oneTime['currency'] ?? ''), 'terms' => (string) ($this->oneTime['terms'] ?? '')],
                    self::optional($this->oneTimeCapacity), self::optional($this->oneTimeDays), $this->oneTimeRevision, $this->poolVersions[OneTimeAccess::POOL] ?? -1);
            });
            $this->loadCapacity();
            Notification::make()->title('Premium Access saved')->body('Current places and open payments are kept.')->success()->send();
        } catch (Throwable $e) {
            $this->addError('sales', $e instanceof \DomainException ? $e->getMessage() : 'Could not save. Refresh and try again.');
        }
    }

    /** Ends one exact active grant, as it was shown ($version), without changing the record's decision. */
    public function releaseSeat(int $seat, int $version): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        try {
            (new AdmissionSeats)->releaseExact($seat, $version);
            Notification::make()->title('Place released')->success()->send();
        } catch (Throwable) {
            Notification::make()->title('Not released')->body('This place changed. Review the current list.')->danger()->send();
        }
    }

    public function resolvePayment(int $seat, string $action, int $version): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        try {
            (new AdmissionPayments)->resolve($seat, $action, $version);
            Notification::make()->title('Payment updated')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Not changed')->body($e instanceof \DomainException ? $e->getMessage() : 'Refresh and try again.')->danger()->send();
        }
    }

    public function selectTab(string $tab): void
    {
        abort_unless(isset(self::TABS[$tab]) && (!in_array($tab, self::CONFIGURE_TABS, true) || AdmissionSettings::canConfigure()), 403);
        // Unsaved drafts stay in this component's state; only the visible panel changes.
        $this->tab = $tab;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['seatSearch', 'seatPool', 'seatState'], true)) {
            $this->seatPage = 1;
        }
        if ($property === 'recordState') {
            $this->cursors = $this->picked = [];
        }
    }

    public function seatPageTo(int $page): void
    {
        $this->seatPage = max(1, $page);
    }

    /** Opens the customer behind a place: the record of its identity, never a token. */
    public function inspectSeat(int $seat): void
    {
        abort_unless(self::canAccess(), 403);
        $row = DB::table('paywarr_admission_seats')->where('id', $seat)->first();
        $this->seatId = $row === null ? null : (int) $row->id;
        $this->selected = $this->selectedVersion = null;
        $email = $row === null ? null : DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $row->identity)->value('value');
        $email = is_string($email) ? (json_decode($email, true)['email'] ?? null) : null;
        if (is_string($email)) {
            // A payment not yet granted has no record; the place alone is shown then.
            $this->inspectAddress($email);
        }
        $this->showDetail();
    }

    /** The details are above or below a long list: bring them into view, or a press on a row looks like nothing. */
    private function showDetail(): void
    {
        $this->js("document.querySelector('[data-access-detail]')?.scrollIntoView({ block: 'nearest' })");
    }

    private function loadCopy(): void
    {
        $current = AdmissionCopy::read();
        $this->copy = $current['texts'];
        $this->copyRevision = $current['version'];
    }

    public function defaultCopy(): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        $this->copy = AdmissionCopy::defaults();
    }

    public function saveCopy(): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        try {
            AdmissionCopy::save($this->copy, $this->copyRevision);
            $this->loadCopy();
            Notification::make()->title('Portal texts saved')->success()->send();
        } catch (Throwable) {
            $this->addError('copy', 'Could not save. Check the labels and refresh if another administrator changed the texts.');
        }
    }

    private function loadSettings(): void
    {
        $current = AdmissionSettings::read();
        $this->activeMode = $this->mode = $current['mode'];
        $this->accepting = $current['open'];
        $this->questions = implode("\n", $current['questions']);
        $this->revision = $current['version'];
        $this->confirmation = '';
    }

    public function saveAccess(): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        $this->validate(['mode' => ['required', 'in:public,application,invite'], 'questions' => ['string', 'max:4005']]);
        if ($this->mode !== $this->activeMode && $this->confirmation !== $this->mode) {
            $this->addError('confirmation', 'Type the selected mode exactly to confirm the change.');

            return;
        }
        try {
            AdmissionSettings::save($this->mode, $this->accepting, $this->questions, $this->revision, $this->confirmation);
            $this->loadSettings();
            Notification::make()->title('Shop access saved')->success()->send();
        } catch (Throwable) {
            $this->addError('questions', 'Could not save. Use up to five distinct questions and refresh if another administrator changed the settings.');
        }
    }

    public function inspectAddress(string $email): void
    {
        abort_unless(self::canAccess(), 403);
        $this->selected = $this->selectedVersion = null;
        try {
            $record = AdmissionActions::review()->inspect($email);
            if ($record !== null) {
                $this->selected = $record['email'];
                $this->selectedVersion = $record['version'];
                $this->showDetail();

                return;
            }
        } catch (Throwable) {
            $this->addError('lookup', 'Unable to read this record. Check the email and try again.');

            return;
        }
        $this->addError('lookup', 'No application or invitation matches this address.');
    }

    public function searchAddress(): void
    {
        $this->inspectAddress(trim($this->lookup));
    }

    public function changePage(bool $older): void
    {
        abort_unless(self::canAccess(), 403);
        if ($older) {
            $next = $this->pageOfRecords()['next_cursor'];
            if ($next !== null) {
                $this->cursors[] = $next;
            }
        } else {
            array_pop($this->cursors);
        }
        $this->picked = [];
        $this->selected = $this->selectedVersion = null;
    }

    /** Every application on the open page, or none when all are ticked. */
    public function pickAll(): void
    {
        abort_unless(self::canAccess(), 403);
        $all = [];
        foreach ($this->pageOfRecords()['items'] as $item) {
            if ($item['state'] === 'pending') {
                $all[] = $item['version'] . ':' . $item['email'];
            }
        }
        $this->picked = array_diff($all, $this->picked) === [] ? [] : $all;
    }

    /** The same decision for each ticked application, one at a time as by hand. What is not reached stays ticked. */
    public function decidePicked(string $action): void
    {
        abort_unless(self::canAccess() && in_array($action, ['approve', 'decline'], true), 403);
        $this->validate(['days' => ['required', 'integer', 'min:1', 'max:30'], 'picked' => ['array', 'max:25'], 'picked.*' => ['string', 'max:270', 'regex:/^[1-9]\d{0,9}:/']]);
        $done = $changed = 0;
        $stop = null;
        $until = time() + 20; // Each one sends a mail while the page waits.
        foreach ($this->picked as $i => $pick) {
            if (AdmissionActions::busy()) {
                $stop = __('Only 30 can be sent a minute. Wait a minute and press again.');
            } elseif (time() >= $until) {
                $stop = __('The mail server is slow. Press again to go on.');
            }
            if ($stop !== null) {
                break;
            }
            [$version, $email] = explode(':', $pick, 2);
            try {
                $sent = AdmissionActions::decide($action, $email, (int) $version, $this->days);
                $done++;
                if (!$sent) {
                    $stop = __('The mail to :email could not be sent. Check the mail settings before you go on.', ['email' => e($email)]); // A notification shows HTML.
                }
            } catch (PoolFull) {
                $stop = __('No more places are free.');
                break;
            } catch (DomainException) {
                $changed++;
            } catch (Throwable $e) {
                report($e);
                $stop = __('Something went wrong, so the rest was left as it was.');
                break;
            }
            unset($this->picked[$i]);
        }
        $this->picked = array_values($this->picked);
        $this->cursors = $this->picked === [] ? [] : $this->cursors;
        $this->selected = $this->selectedVersion = null;
        $title = $action === 'approve' ? trans_choice('{0} No one was approved|{1} :count approved and invited|[2,*] :count approved and invited', $done)
            : trans_choice('{0} No one was declined|{1} :count declined|[2,*] :count declined', $done);
        $note = Notification::make()->title($title)->body(implode(' ', array_filter([$stop,
            $changed ? trans_choice('{1} One had changed since and was left alone.|[2,*] :count had changed since and were left alone.', $changed) : null,
            $this->picked ? trans_choice('{1} One is still ticked.|[2,*] :count are still ticked.', count($this->picked)) : null])));
        ($stop === null && $changed === 0 ? $note->success() : $note->warning()->persistent())->send();
    }

    private function pageOfRecords(): array
    {
        $state = in_array($this->recordState, ['pending', 'invited', 'approved', 'declined', 'revoked'], true) ? $this->recordState : null;

        return AdmissionActions::review()->recent($this->cursors === [] ? null : end($this->cursors), 25, $state);
    }

    public function inviteAddress(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->validate(['address' => ['required', 'email', 'max:254'], 'days' => ['required', 'integer', 'min:1', 'max:30']]);
        $this->completeDecision('invite', $this->address, null);
    }

    public function reviewDecision(string $action): void
    {
        abort_unless(self::canAccess() && $this->selected !== null && $this->selectedVersion !== null
            && in_array($action, ['approve', 'resend', 'decline', 'revoke'], true), 403);
        $this->completeDecision($action, $this->selected, $this->selectedVersion);
    }

    private function completeDecision(string $action, string $email, ?int $version): void
    {
        try {
            $sent = AdmissionActions::decide($action, $email, $version, $this->days);
        } catch (Throwable) {
            Notification::make()->title('Decision not saved')->body('Check permissions and the latest record. If busy, try again.')->danger()->send();

            return;
        }
        $this->address = '';
        if (in_array($action, ['approve', 'decline'], true)) {
            // Dealt with: out of the way, and the list stays where it was. Open only while a new code may be needed.
            $this->picked = array_values(array_diff($this->picked, [$version . ':' . $email]));
            $this->selected = $this->selectedVersion = null;
        } else {
            $this->cursors = [];
        }
        if (!$sent || !in_array($action, ['approve', 'decline'], true)) {
            $this->inspectAddress($email);
        }
        if ($sent) {
            Notification::make()->title('Decision saved and email sent')->body(e($email))->success()->send();
        } else {
            Notification::make()->title('Decision saved, email not sent')->body(
                in_array($action, ['invite', 'approve', 'resend'], true)
                    ? 'Check mail delivery and the HTTPS site URL, then issue a new code.'
                    : 'Contact the customer separately.'
            )->warning()->send();
        }
    }

    public function maintainRecord(string $action): void
    {
        abort_unless(AdmissionSettings::canConfigure() && $this->selected !== null && $this->selectedVersion !== null, 403);
        $email = $this->selected;
        try {
            (new AdmissionStore)->maintain($email, $this->selectedVersion, $action);
        } catch (Throwable) {
            Notification::make()->title('No changes saved')->body('Review the latest record and verify the original account and email.')->danger()->send();

            return;
        }
        $this->inspectAddress($email);
        Notification::make()->title(match ($action) {
            'reopen' => 'Returned to review',
            'release' => 'Place released',
            'renew' => 'Shop access renewed',
            'restore' => 'Shop access restored',
            default => 'Application answers deleted',
        })->success()->send();
    }

    public function previewAccount(): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        $this->preview = null;
        $this->validate(['account' => ['required', 'integer', 'min:1']]);
        $user = User::find((int) $this->account);
        if (!$user || !$user->hasVerifiedEmail()) {
            $this->addError('account', 'Enter the ID of an existing verified customer.');

            return;
        }
        $store = new AdmissionStore;
        $email = AdmissionWorkflow::email($user->email);
        if ($store->forUser((int) $user->id, $email) !== 'none' || $store->find($email) !== null) {
            $this->addError('account', 'An existing record needs review. No access was changed.');

            return;
        }
        $this->preview = ['id' => (int) $user->id, 'email' => $email];
    }

    public function retainAccount(): void
    {
        abort_unless(AdmissionSettings::canConfigure() && $this->preview !== null, 403);
        $preview = $this->preview;
        $this->preview = null;
        try {
            if ((int) $this->account !== $preview['id']) {
                throw new \DomainException('Preview the current ID.');
            }
            AdmissionActions::retain($preview['id'], $preview['email']);
            $this->account = '';
            $this->inspectAddress($preview['email']);
            Notification::make()->title('Existing customer approved')->success()->send();
        } catch (Throwable) {
            $this->addError('account', 'Could not retain this account. Preview the current ID again.');
        }
    }

    protected function getViewData(): array
    {
        $user = Auth::user();
        abort_unless(self::canAccess() && $user instanceof User, 403);
        $canUpdate = $user->hasPermission('admin.users.update');
        $record = $this->selected === null ? null : AdmissionActions::review()->inspect($this->selected);
        $configure = AdmissionSettings::canConfigure();

        return [
            'tabs' => array_filter(self::TABS, fn ($key) => $configure || !in_array($key, self::CONFIGURE_TABS, true), ARRAY_FILTER_USE_KEY),
            'modes' => AdmissionSettings::MODES, 'configure' => $configure,
            'issue' => $canUpdate && $user->hasPermission('admin.users.create'),
            'update' => $canUpdate, 'records' => $this->tab === 'applications' ? $this->pageOfRecords() : ['items' => [], 'next_cursor' => null],
            'detail' => $record, 'pending' => AdmissionActions::review()->pendingCount(), 'copyGroups' => AdmissionCopy::GROUPS,
        ] + $this->capacityData();
    }

    /** The summary and the places, read from the same seat state the storefront gate uses. */
    private function capacityData(): array
    {
        $empty = ['seatDetail' => null, 'seatDetailEmail' => null, 'pools' => null, 'seatList' => collect(), 'seatTotal' => 0, 'seatEmails' => collect(), 'seatStatus' => null, 'liveSeat' => null,
            'salesMode' => 'off', 'gateways' => [], 'currencies' => [], 'services' => [], 'serviceNames' => [], 'productOptions' => []];
        try {
            $seats = new AdmissionSeats;
            $sales = AdmissionPayments::read();
            $oneTimeOn = OneTimeAccess::read()['enabled'];
            $salesMode = self::paidAccess($sales['mode'], $oneTimeOn);
            $pools = [];
            foreach ($seats->pools() as $name => $pool) {
                $free = $seats->available($name);
                $pools[$name] = $pool + $seats->occupancy($name) + ['available' => $free,
                    'status' => ($name === 'premium' && $sales['mode'] === 'off') || ($name === OneTimeAccess::POOL && !$oneTimeOn) ? 'off' : ($free === null ? 'unlimited' : ($free > 0 ? 'open' : 'full'))];
            }
            $query = DB::table('paywarr_admission_seats');
            if (in_array($this->seatPool, AdmissionSeats::POOLS, true)) {
                $query->where('pool', $this->seatPool);
            }
            match ($this->seatState) {
                'current' => $query->whereIn('state', ['active', 'reserved', 'review']),
                'attention' => $query->where(fn ($q) => $q->where('state', 'review')->orWhere(fn ($q) => $q->whereNotNull('invoice_id')->where('state', 'reserved'))),
                'active', 'reserved', 'review', 'released' => $query->where('state', $this->seatState),
                default => null,
            };
            $search = trim($this->seatSearch);
            if ($search !== '') {
                $ids = User::query()->where('email', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%')->limit(200)->pluck('id');
                $identity = filter_var($search, FILTER_VALIDATE_EMAIL) ? AdmissionStore::key(AdmissionWorkflow::email($search)) : null;
                $query->where(fn ($q) => $q->whereIn('user_id', $ids)->when($identity, fn ($q) => $q->orWhere('identity', $identity)));
            }
            $total = (clone $query)->count();
            $this->seatPage = min($this->seatPage, max(1, (int) ceil($total / self::SEAT_PAGE)));
            $list = $query->orderByRaw("state = 'review' desc")->orderByDesc('id')->offset(($this->seatPage - 1) * self::SEAT_PAGE)->limit(self::SEAT_PAGE)->get();
            $emails = User::query()->whereIn('id', $list->pluck('user_id')->filter())->pluck('email', 'id');
            // Every product of a service (a Paymenter server) can be offered; services are named as in Paymenter.
            $productOptions = [];
            foreach (\App\Models\Product::query()->with('server')->whereNotNull('server_id')->orderBy('name')->get() as $product) {
                $productOptions[(int) $product->server_id] ??= ['name' => (string) ($product->server->name ?? 'Service ' . $product->server_id), 'products' => []];
                $productOptions[(int) $product->server_id]['products'][(int) $product->id] = (string) $product->name;
            }
            $serviceNames = array_map(fn ($service) => $service['name'], $productOptions);
            // Per service: in use, held and free, from the same rows the checkout counts.
            $services = [];
            foreach (\Paymenter\Extensions\Servers\Paywarr\AccessControl\PremiumAccess::catalog($sales) as $id => $service) {
                $scope = AdmissionSeats::scope($id);
                $services[$id] = ['name' => $service['name'], 'free' => $service['free'],
                    'active' => DB::table('paywarr_admission_seats')->where('scope', $scope)->where('state', 'active')->count(),
                    'reserved' => DB::table('paywarr_admission_seats')->where('scope', $scope)->where('state', 'reserved')->count(),
                    'status' => $service['full'] ? 'full' : ($service['free'] === null ? 'unlimited' : 'open')];
            }

            $seatDetail = $this->seatId === null ? null : DB::table('paywarr_admission_seats')->where('id', $this->seatId)->first();

            return ['seatDetail' => $seatDetail, 'seatDetailEmail' => $seatDetail?->user_id ? User::query()->whereKey($seatDetail->user_id)->value('email') : null,
                'pools' => $pools, 'seatList' => $list, 'seatTotal' => $total, 'seatEmails' => $emails,
                'seatStatus' => $this->selected === null ? null : $seats->status(AdmissionStore::key($this->selected)),
                'liveSeat' => $this->selected === null ? null : $seats->liveAny(AdmissionStore::key($this->selected)),
                'currencies' => \App\Models\Currency::query()->orderBy('code')->pluck('code')->all(), 'salesMode' => $salesMode, 'services' => $services, 'serviceNames' => $serviceNames,
                'productOptions' => $productOptions, 'gateways' => \App\Models\Gateway::query()->pluck('name', 'id')->all()];
        } catch (Throwable) {
            return $empty;
        }
    }
}
