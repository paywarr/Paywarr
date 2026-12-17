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
        ];
    }
}
