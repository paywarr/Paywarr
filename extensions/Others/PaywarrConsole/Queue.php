<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages as Paywarr;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Throwable;

/** What waits for a person, most urgent first. Each source asks its own page whether this person may see it. */
final class Queue
{
    public const WHEN = ['now' => 'Now', 'today' => 'Today', 'later' => 'When you have time'];

    public const KINDS = ['customers' => 'Customers', 'money' => 'Money', 'media' => 'Media', 'system' => 'System'];

    private const NAMED = 25;

    /** Where Standing's "look" is: it works, but something could be better. */
    public const ADVICE = 8;

    /** source => [how soon, what it is about] */
    private const PLACES = [1 => ['now', 'system'], 3 => ['now', 'customers'], 4 => ['today', 'media'], 5 => ['today', 'customers'], 6 => ['today', 'money'], 7 => ['later', 'customers'], 9 => ['later', 'money']];

    /** What waits now: what this person put off or hid is not in it, for them alone. */
    public static function items(): array
    {
        return array_values(array_filter(self::all(), fn (array $item) => $item['until'] === null && !$item['hidden']));
    }

    /** Puts one thing off until tomorrow morning, for this person. It comes back sooner when it changes. */
    public static function putOff(string $key): bool
    {
        if (!in_array($key, array_filter(array_column(self::all(), 'key')), true)) {
            return false;
        }
        Prefs::put('later', [$key => now()->addDay()->setTime(6, 0)->getTimestamp()] + Prefs::get('later'));
        request()->attributes->remove('paywarr.console.queue');

        return true;
    }

    /** Hides one recommendation for good, for this person. Something that is wrong can only be put off; Health and colleagues still see it. */
    public static function hide(string $key): bool
    {
        if (!in_array($key, array_column(array_filter(self::all(), fn (array $item) => $item['order'] === self::ADVICE), 'key'), true)) {
            return false;
        }
        Prefs::put('hidden', [...Prefs::get('hidden'), $key]);
        request()->attributes->remove('paywarr.console.queue');

        return true;
    }

    public static function takeBack(string $key): void
    {
        Prefs::put('hidden', array_diff(Prefs::get('hidden'), [$key]));
        Prefs::put('later', array_diff_key(Prefs::get('later'), [$key => 0]));
        request()->attributes->remove('paywarr.console.queue');
    }

    /** What it is, not when it was written: a new error, another amount or one more person is something else. */
    private static function key(array $item): string
    {
        return md5(implode('|', [$item['order'], $item['url'], $item['title'], $item['tone'], $item['n'], in_array($item['order'], [1, self::ADVICE], true) ? preg_replace('/\d+/', '#', $item['text']) : '']));
    }

    /** @return list<array{order: int, tone: string, icon: string, title: string, text: string, url: string, action: string, when: string, kind: string, n: int, key: ?string, until: ?int, hidden: bool}> */
    public static function all(): array
    {
        $kept = request()->attributes;
        if ($kept->has('paywarr.console.queue')) {
            return $kept->get('paywarr.console.queue');
        }
        $items = [];
        $unread = false;
        $add = function (int $order, callable $may, callable $find) use (&$items, &$unread) {
            [$when, $kind] = self::PLACES[$order];
            try {
                if ($may()) {
                    foreach ($find() as $item) {
                        $items[] = $item + ['order' => $order, 'tone' => 'calm', 'when' => $when, 'kind' => $kind, 'n' => 1];
                    }
                }
            } catch (Throwable $e) {
                report($e);
                $unread = true;
            }
        };
        $may = fn (string $class) => fn () => Map::reaches($class);

        // The state of the shop, from the one list. What is unknown waits for nobody and is said on Health.
        $add(1, fn () => class_exists(Standing::class), fn () => array_map(fn ($row) => ['order' => $row['state'] === 'error' ? 1 : self::ADVICE, 'when' => $row['state'] === 'error' ? 'now' : 'later', 'kind' => in_array($row['area'], ['media', 'payments'], true) ? ['media' => 'media', 'payments' => 'money'][$row['area']] : 'system',
            'tone' => $row['state'] === 'error' ? 'bad' : 'warn', 'icon' => preg_match('/^(server|connection|gateway):/', $row['id']) ? 'ri-plug-2-line' : 'ri-pulse-line',
            'title' => $row['state'] === 'error' && preg_match('/^(server|connection|gateway):/', $row['id']) ? __(':name does not answer as it should', ['name' => $row['name']]) : $row['name'], 'text' => $row['says'], 'url' => $row['url'] ?? url('admin/paywarr-checks'), 'action' => __('Look at it')],
            array_filter(Standing::rows(), fn ($row) => in_array($row['state'], ['error', 'look'], true))));
        $add(3, $may(Resources\TicketResource::class), fn () => self::named(Resources\TicketResource::getEloquentQuery()->where('status', 'open')->with('user')->oldest('updated_at'), fn (Ticket $ticket) => ['tone' => 'ask', 'icon' => 'ri-chat-3-line',
            'title' => $ticket->subject, 'text' => __(':name is waiting since :when', ['name' => $ticket->user->name ?? __('A customer'), 'when' => $ticket->updated_at->diffForHumans()]), 'url' => Resources\TicketResource::getUrl('edit', ['record' => $ticket]), 'action' => __('Reply')],
            '{1} One more conversation is open|[2,*] :count more conversations are open', Resources\TicketResource::getUrl()));
        // Counted once an hour: the queue does not wait for Seerr, Sonarr or Radarr.
        $add(4, $may(Paywarr\PaywarrMediaOperations::class), fn () => ($count = (int) (Cache::get('paywarr:flow:counts')['person'] ?? 0)) ? [['tone' => 'ask', 'icon' => 'ri-film-line',
            'title' => trans_choice('{1} One request needs a person|[2,*] :count requests need a person', $count), 'text' => __('Approve them, or see why they stopped.'), 'url' => Paywarr\PaywarrMediaOperations::getUrl(), 'action' => __('See the requests')]] : []);
        $add(5, $may(Paywarr\PaywarrShopAccess::class), fn () => ($count = (new AdmissionStore)->pendingCount()) ? [['tone' => 'ask', 'icon' => 'ri-user-add-line',
            'title' => trans_choice('{1} One person asks for access|[2,*] :count people ask for access', $count), 'text' => __('Read the answers and decide.'), 'url' => Paywarr\PaywarrShopAccess::getUrl(), 'action' => __('Review')]] : []);
        $add(6, $may(Resources\InvoiceResource::class), fn () => self::named(Resources\InvoiceResource::getEloquentQuery()->where('status', Invoice::STATUS_PENDING)->where('due_at', '<', now())->with('user')->oldest('due_at'), fn (Invoice $invoice) => ['tone' => 'warn', 'icon' => 'ri-bill-line',
            'title' => __(':name owes :amount', ['name' => $invoice->user->name ?? __('A customer'), 'amount' => $invoice->formattedRemaining]), 'text' => __('Invoice :number was due :when', ['number' => $invoice->number ?? $invoice->getKey(), 'when' => $invoice->due_at->diffForHumans()]), 'url' => Resources\InvoiceResource::getUrl('edit', ['record' => $invoice]), 'action' => __('Open invoice')],
            '{1} One more invoice is late|[2,*] :count more invoices are late', Resources\InvoiceResource::getUrl()));
        $add(7, $may(Resources\ServiceCancellationResource::class), fn () => ($count = Resources\ServiceCancellationResource::getEloquentQuery()->whereHas('service', fn ($q) => $q->where('status', Service::STATUS_ACTIVE))->count()) ? [['icon' => 'ri-logout-box-r-line',
            'title' => trans_choice('{1} One customer is leaving|[2,*] :count customers are leaving', $count), 'text' => __('See why, while there is still time to help.'), 'url' => Resources\ServiceCancellationResource::getUrl(), 'action' => __('See reasons')]] : []);
        $add(9, $may(Resources\ServiceResource::class), fn () => ($count = Resources\ServiceResource::getEloquentQuery()->where('status', Service::STATUS_PENDING)->where('created_at', '<', now()->subHour())->count()) ? [['tone' => 'warn', 'icon' => 'ri-hourglass-line',
            'title' => trans_choice('{1} One order is still waiting|[2,*] :count orders are still waiting', $count), 'text' => __('Not paid, or not set up yet.'), 'url' => Resources\ServiceResource::getUrl(), 'action' => __('Check')]] : []);
        if ($unread) {
            $items[] = ['order' => 0, 'tone' => 'warn', 'when' => 'now', 'kind' => 'system', 'n' => 1, 'icon' => 'ri-error-warning-line', 'title' => __('Some of this could not be read'), 'text' => __('More may be waiting than you see here. The details are in the error log.'), 'url' => Admin\Pages\Waiting::getUrl(), 'action' => __('Try again')];
        }
        [$later, $hidden] = [Prefs::get('later'), Prefs::get('hidden')];
        $items = array_map(function (array $item) use ($later, $hidden) {
            $key = $item['order'] === 0 ? null : self::key($item); // That something is unread cannot be put off.

            return $item + ['key' => $key, 'until' => $key !== null && ($later[$key] ?? 0) > time() ? $later[$key] : null, 'hidden' => $item['order'] === self::ADVICE && in_array($key, $hidden, true)];
        }, $items);
        usort($items, fn ($a, $b) => $a['order'] <=> $b['order']);
        $kept->set('paywarr.console.queue', $items);

        return $items;
    }

    /** How many things wait, those behind a "more" line too. */
    public static function count(): int
    {
        return array_sum(array_column(self::items(), 'n'));
    }

    /** The first ones by name, and one line for the rest: nothing is left out without saying so. */
    private static function named(Builder $query, callable $item, string $more, string $url): array
    {
        $total = (clone $query)->count();
        $items = $query->limit(self::NAMED)->get()->map($item)->all();
        if (($rest = $total - count($items)) > 0) {
            $items[] = ['icon' => 'ri-more-line', 'title' => trans_choice($more, $rest), 'text' => __('Only the oldest are listed one by one.'), 'url' => $url, 'action' => __('See all'), 'n' => $rest];
        }

        return $items;
    }
}
