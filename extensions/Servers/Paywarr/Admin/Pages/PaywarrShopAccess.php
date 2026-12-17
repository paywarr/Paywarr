<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\Admin\Pages;

use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionActions;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionCopy;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionPayments;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionSeats;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionSettings;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow;
use Throwable;

class PaywarrShopAccess extends Page
{
    use \Paymenter\Extensions\Servers\Wizarr\Admin\InPaywarrMenu;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-lock-line';
    protected static ?string $navigationLabel = 'Shop access';
    protected static ?string $title = 'Shop access';
    protected static ?string $slug = 'paywarr-shop-access';
    protected string $view = 'wizarr::admin.shop-access';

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
    public string $premiumCapacity = '';
    public string $premiumDays = '';

    #[Locked]
    public array $poolVersions = [];
    #[Locked]
    public int $salesRevision = 0;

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
        } catch (Throwable) {
            return;
        }
        $this->poolVersions = array_map(fn ($pool) => $pool['version'], $pools);
        $this->ordinaryCapacity = (string) ($pools['ordinary']['capacity'] ?? '');
        $this->ordinaryDays = (string) ($pools['ordinary']['validity_days'] ?? '');
        $this->premiumCapacity = (string) ($pools['premium']['capacity'] ?? '');
        $this->premiumDays = (string) ($pools['premium']['validity_days'] ?? '');
        $this->salesRevision = $sales['version'];
        unset($sales['version']);
        $sales['gateways'] = array_map('strval', $sales['gateways']);
        $this->sales = $sales;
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
        $this->validate(['premiumCapacity' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'premiumDays' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'sales.fee' => ['required', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/'], 'sales.hold_minutes' => ['required', 'integer'], 'sales.settle_hours' => ['required', 'integer']]);
        $sales = $this->sales;
        $sales['fee'] = number_format((float) $sales['fee'], 2, '.', '');
        $sales['hold_minutes'] = (int) $sales['hold_minutes'];
        $sales['settle_hours'] = (int) $sales['settle_hours'];
        $sales['gateways'] = array_values(array_map('intval', array_filter((array) ($sales['gateways'] ?? []), 'is_numeric')));
        $sales['currency'] = (string) ($sales['currency'] ?? '');
        try {
            AdmissionPayments::save($sales, self::optional($this->premiumCapacity), self::optional($this->premiumDays), $this->salesRevision, $this->poolVersions['premium'] ?? -1);
            $this->loadCapacity();
            Notification::make()->title('Paid access saved')->body('Current grants and open payments are kept.')->success()->send();
        } catch (Throwable $e) {
            $this->addError('sales', $e instanceof \DomainException ? $e->getMessage() : 'Could not save. Refresh and try again.');
        }
    }

    /** Ends a customer's live seat (an unused invitation place, a grant) without changing the record's decision. */
    public function releaseSeat(int $seat): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        $row = \Illuminate\Support\Facades\DB::table('paywarr_admission_seats')->where('id', $seat)->whereNotNull('live_identity')->first();
        if ($row === null || $row->invoice_id !== null && $row->state === 'reserved') {
            Notification::make()->title('Not released')->body('Refresh. An open payment is released by its hold or a refund.')->danger()->send();

            return;
        }
        (new AdmissionSeats)->release($row->identity, 'staff');
        Notification::make()->title('Place released')->success()->send();
    }

    public function resolvePayment(int $seat, string $action): void
    {
        abort_unless(AdmissionSettings::canConfigure(), 403);
        try {
            (new AdmissionPayments)->resolve($seat, $action);
            Notification::make()->title('Payment updated')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Not changed')->body($e instanceof \DomainException ? $e->getMessage() : 'Refresh and try again.')->danger()->send();
        }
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
        $this->selected = $this->selectedVersion = null;
    }

    private function pageOfRecords(): array
    {
        return AdmissionActions::review()->recent($this->cursors === [] ? null : end($this->cursors));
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
        $this->cursors = [];
        $this->inspectAddress($email);
        if ($sent) {
            Notification::make()->title('Decision saved and email sent')->success()->send();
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

        return [
            'modes' => AdmissionSettings::MODES,
            'configure' => AdmissionSettings::canConfigure(),
            'issue' => $canUpdate && $user->hasPermission('admin.users.create'),
            'update' => $canUpdate, 'records' => $this->pageOfRecords(), 'detail' => $record,
            'pending' => AdmissionActions::review()->pendingCount(), 'copyGroups' => AdmissionCopy::GROUPS,
        ] + $this->capacityData();
    }

    private function capacityData(): array
    {
        try {
            $seats = new AdmissionSeats;
            $pools = [];
            foreach ($seats->pools() as $name => $pool) {
                $pools[$name] = $pool + $seats->occupancy($name) + ['available' => $seats->available($name)];
            }
            $list = \Illuminate\Support\Facades\DB::table('paywarr_admission_seats')->orderByRaw("state = 'review' desc")->orderByDesc('id')->limit(40)->get();
            $emails = User::query()->whereIn('id', $list->pluck('user_id')->filter())->pluck('email', 'id');

            return ['pools' => $pools, 'seatList' => $list, 'seatEmails' => $emails, 'seatStatus' => $this->selected === null ? null : $seats->status(AdmissionStore::key($this->selected)),
                'liveSeat' => $this->selected === null ? null : $seats->live(AdmissionStore::key($this->selected)),
                'salesModes' => AdmissionPayments::MODES, 'taxModes' => AdmissionPayments::TAX,
                'currencies' => \Illuminate\Support\Facades\DB::table('currencies')->pluck('code')->all(),
                'gateways' => \App\Models\Gateway::query()->pluck('name', 'id')->all()];
        } catch (Throwable) {
            return ['pools' => null, 'seatList' => collect(), 'seatEmails' => collect(), 'seatStatus' => null, 'liveSeat' => null,
                'salesModes' => AdmissionPayments::MODES, 'taxModes' => AdmissionPayments::TAX, 'currencies' => [], 'gateways' => []];
        }
    }
}
