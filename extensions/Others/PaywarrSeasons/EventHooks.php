<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Event cards and votes in the shop, and the effect preview for admins:
 *   - the event card on the front page (Paywarr's theme: under the top; other
 *     themes: where they show "pages.home") and on the customer's dashboard
 *     (where the Christmas calendar's card is);
 *   - the vote on the dashboard, and POST /paywarr-seasons/vote/{id};
 *   - /?seasons-preview=<effect>: the front page with an effect, for the
 *     preview on the admin page Seasons (staff only).
 * A card or vote that can't be shown is left out; it never stops a page.
 */
final class EventHooks
{
    private static bool $registered = false;

    private static bool $styled = false;

    private static bool $shownOnTop = false;

    public static function register(PaywarrSeasons $extension): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        Route::middleware(['web', 'auth'])->group(function () use ($extension) {
            Route::post('/paywarr-seasons/vote/{id}', [self::class, 'vote'])->where('id', '[a-f0-9]{12}')
                ->middleware('throttle:10,1,paywarr-seasons-vote')->name('paywarr-seasons.vote');
        });

        // Paywarr's themes have a place right under the top of the front page; other themes get the card where they show pages.home.
        Event::listen('pages.home.top', function () {
            self::$shownOnTop = true;

            return self::shopCard();
        });
        Event::listen('pages.home', fn () => self::$shownOnTop ? [] : self::shopCard());
        Event::listen('pages.dashboard', fn () => self::dashboard());
    }

    private static function shopCard(): array
    {
        try {
            $card = Events::card(EventStore::all('card'), time(), 'shop');
        } catch (Throwable $e) {
            return [];
        }

        return $card ? ['view' => new HtmlString(self::styled() . Events::cardHtml($card, 'shop'))] : [];
    }

    /** The dashboard: the event card, then the vote. */
    private static function dashboard(): array
    {
        $html = '';
        try {
            $now = time();
            if ($card = Events::card(EventStore::all('card'), $now, 'dashboard')) {
                $html .= Events::cardHtml($card, 'dashboard');
            }
            $user = Auth::user();
            if ($user && ($vote = Events::vote(EventStore::all('vote'), $now))) {
                $open = Events::running($vote, $now);
                $message = (string) session()->get('paywarr-seasons-vote', '');
                $html .= ($message !== '' ? '<p class="pws-vote-note" role="alert">' . e(self::refusal($message)) . '</p>' : '')
                    . Events::voteHtml($vote, $now, EventStore::myVote($user, $vote['id']),
                        !$open || empty($vote['subscribers']) || EventStore::subscriber($user),
                        route('paywarr-seasons.vote', ['id' => $vote['id']]), csrf_token(), $open ? [] : EventStore::counts($vote['id']));
            }
        } catch (Throwable $e) {
            // What was made so far still shows.
        }

        return $html !== '' ? ['view' => new HtmlString(self::styled() . $html)] : [];
    }

    private static function styled(): string
    {
        if (self::$styled) {
            return '';
        }
        self::$styled = true;

        return Events::styles();
    }

    /** POST /paywarr-seasons/vote/{id} */
    public static function vote(string $id)
    {
        $option = request()->input('option');
        $result = is_scalar($option) && ctype_digit((string) $option)
            ? EventStore::vote(Auth::user(), $id, (int) $option, time())
            : 'option';
        $back = redirect()->to(route('dashboard') . '#pws-vote');

        return $result === 'voted' ? $back : $back->with('paywarr-seasons-vote', $result);
    }

    public static function refusal(string $reason): string
    {
        return match ($reason) {
            'voted_before' => PaywarrSeasons::t('You have already voted.'),
            'not_allowed' => PaywarrSeasons::t('Customers with an active subscription can vote.'),
            'option' => PaywarrSeasons::t('Choose one of the answers.'),
            default => PaywarrSeasons::t('The vote is closed.'),
        };
    }

    /**
     * The effect the page Seasons shows on the shop's front page (/?seasons-preview=winter, or "none"), for staff who
     * may open that page; null for everyone else, who see the shop as it is.
     */
    public static function previewed(): ?string
    {
        $effect = request()->query('seasons-preview');

        return is_string($effect) && ($effect === 'none' || array_key_exists($effect, PaywarrSeasons::EFFECTS)) && Auth::user()?->hasPermission('admin.services.view') ? $effect : null;
    }
}
