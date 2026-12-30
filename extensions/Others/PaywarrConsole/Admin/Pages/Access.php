<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Models\User;
use Filament\Pages\Page;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionPayments;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSettings;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\OneTimeAccess;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages as Paywarr;
use Paymenter\Extensions\Servers\Paywarr\Paywarr as Core;
use Throwable;

/** The ways into the shop side by side: which are open, who waits at each, and how many places are left. */
class Access extends Page
{
    use InConsole;

    protected static ?string $slug = 'access';

    protected static ?string $title = 'Access';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-key-2-line';

    protected string $view = 'paywarr-console::access';

    public static function canAccess(): bool
    {
        return class_exists(Paywarr\PaywarrShopAccess::class) && Paywarr\PaywarrShopAccess::canAccess();
    }

    /** Null when it cannot be read: shown as unknown, never as open or closed. */
    private function known(callable $ask): ?bool
    {
        try {
            return $ask();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    protected function getViewData(): array
    {
        try {
            $settings = AdmissionSettings::read();
            $store = new AdmissionStore;
            $seats = new AdmissionSeats;
            $pools = [];
            foreach ($seats->pools() as $name => $pool) {
                $pools[$name] = $pool + $seats->occupancy($name);
            }
            $mode = $settings['mode'];
            $url = Paywarr\PaywarrShopAccess::getUrl();
            $may = fn (string $page) => $page::canAccess() ? $page::getUrl() : null;

            return ['error' => false, 'mode' => $mode, 'pools' => $pools, 'manage' => $url, 'pending' => $store->recent(limit: 6, state: 'pending')['items'], 'recent' => $store->recent(limit: 6)['items'],
                'ways' => [
                    ['ri-door-open-line', __('Anyone'), __('The shop is open; an account is enough.'), $mode === 'public', null, $url],
                    ['ri-file-user-line', __('By application'), __('People answer your questions and you decide.'), $mode === 'application' && $settings['open'], $store->pendingCount(), $url],
                    ['ri-mail-send-line', __('By invitation'), __('You send a code to an email address.'), $mode !== 'public', count($store->recent(limit: 100, state: 'invited')['items']), $url],
                    ['ri-vip-crown-line', __('By paying'), __('A product or a fee opens the door.'), AdmissionPayments::open() || OneTimeAccess::open(), $pools['premium']['reserved'] ?? 0, $url],
                    ['ri-gift-line', __('For free'), __('People you let in without paying.'), $this->known(fn () => (new Core([]))->freeInUse()), null, $may(Paywarr\PaywarrFree::class), [__('In use'), __('Not in use')]],
                    ['ri-hourglass-line', __('Waiting list'), __('For when every place is taken.'), $this->known(fn () => Core::waitlistOpen()), count(Core::waitlist()), $may(Paywarr\PaywarrWaitlist::class)],
                ]];
        } catch (Throwable $e) {
            report($e);

            return ['error' => true, 'manage' => Paywarr\PaywarrShopAccess::getUrl()];
        }
    }
}
