<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources;
use App\Models\FailedJob;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages as Paywarr;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Throwable;

/** What waits for a person, most urgent first. Each source asks its own page whether this person may see it. */
final class Queue
{
    /** @return list<array{tone: string, icon: string, title: string, text: string, url: string, action: string}> */
    public static function items(): array
    {
        $items = [];
        $add = function (int $order, callable $may, callable $find) use (&$items) {
            try {
                if ($may()) {
                    foreach ($find() as $item) {
                        $items[] = $item + ['order' => $order, 'tone' => 'calm'];
                    }
                }
            } catch (Throwable $e) {
                report($e);
            }
        };
        $may = fn (string $class) => fn () => class_exists($class) && $class::canAccess();

        $add(1, $may(Paywarr\PaywarrStatus::class), fn () => ($down = PaywarrInventory::downCount()) ? [['tone' => 'bad', 'icon' => 'ri-wifi-off-line',
            'title' => trans_choice('{1} A media connection does not answer|[2,*] :count media connections do not answer', $down), 'text' => __('Customers may not get access until it does.'), 'url' => Paywarr\PaywarrStatus::getUrl(), 'action' => __('See connection')]] : []);
        $add(2, $may(Resources\FailedJobResource::class), fn () => ($count = FailedJob::count()) ? [['tone' => 'bad', 'icon' => 'ri-error-warning-line',
            'title' => trans_choice('{1} A background job failed|[2,*] :count background jobs failed', $count), 'text' => __('Mail or provisioning may be missing.'), 'url' => Resources\FailedJobResource::getUrl(), 'action' => __('Look at it')]] : []);
        $add(3, $may(Resources\TicketResource::class), fn () => self::tickets()->map(fn ($ticket) => ['tone' => 'ask', 'icon' => 'ri-chat-3-line',
            'title' => $ticket->subject, 'text' => __(':name is waiting since :when', ['name' => $ticket->user->name ?? __('A customer'), 'when' => $ticket->updated_at->diffForHumans()]), 'url' => Resources\TicketResource::getUrl('edit', ['record' => $ticket]), 'action' => __('Reply')]));
        // Counted once an hour: the queue does not wait for Seerr, Sonarr or Radarr.
        $add(4, $may(Paywarr\PaywarrMediaOperations::class), fn () => ($count = (int) (Cache::get('paywarr:flow:counts')['person'] ?? 0)) ? [['tone' => 'ask', 'icon' => 'ri-film-line',
            'title' => trans_choice('{1} One request needs a person|[2,*] :count requests need a person', $count), 'text' => __('Approve them, or see why they stopped.'), 'url' => Paywarr\PaywarrMediaOperations::getUrl(), 'action' => __('See the requests')]] : []);
        $add(4, $may(Paywarr\PaywarrShopAccess::class), fn () => ($count = (new AdmissionStore)->pendingCount()) ? [['tone' => 'ask', 'icon' => 'ri-user-add-line',
            'title' => trans_choice('{1} One person asks for access|[2,*] :count people ask for access', $count), 'text' => __('Read the answers and decide.'), 'url' => Paywarr\PaywarrShopAccess::getUrl(), 'action' => __('Review')]] : []);
        $add(5, $may(Resources\InvoiceResource::class), fn () => self::late()->map(fn ($invoice) => ['tone' => 'warn', 'icon' => 'ri-bill-line',
            'title' => __(':name owes :amount', ['name' => $invoice->user->name ?? __('A customer'), 'amount' => $invoice->formattedRemaining]), 'text' => __('Invoice :number was due :when', ['number' => $invoice->number ?? $invoice->getKey(), 'when' => $invoice->due_at->diffForHumans()]), 'url' => Resources\InvoiceResource::getUrl('edit', ['record' => $invoice]), 'action' => __('Open invoice')]));
        $add(6, $may(Resources\ServiceCancellationResource::class), fn () => ($count = Resources\ServiceCancellationResource::getEloquentQuery()->whereHas('service', fn ($q) => $q->where('status', Service::STATUS_ACTIVE))->count()) ? [['icon' => 'ri-logout-box-r-line',
            'title' => trans_choice('{1} One customer is leaving|[2,*] :count customers are leaving', $count), 'text' => __('See why, while there is still time to help.'), 'url' => Resources\ServiceCancellationResource::getUrl(), 'action' => __('See reasons')]] : []);
        $add(7, $may(Resources\ServiceResource::class), fn () => ($count = Resources\ServiceResource::getEloquentQuery()->where('status', Service::STATUS_PENDING)->where('created_at', '<', now()->subHour())->count()) ? [['tone' => 'warn', 'icon' => 'ri-hourglass-line',
            'title' => trans_choice('{1} One order is still waiting|[2,*] :count orders are still waiting', $count), 'text' => __('Not paid, or not set up yet.'), 'url' => Resources\ServiceResource::getUrl(), 'action' => __('Check')]] : []);
        usort($items, fn ($a, $b) => $a['order'] <=> $b['order']);

        return $items;
    }

    /** @return Collection<int, Ticket> */
    private static function tickets(): Collection
    {
        /** @var Collection<int, Ticket> $open */
        $open = Resources\TicketResource::getEloquentQuery()->where('status', 'open')->with('user')->oldest('updated_at')->limit(3)->get();

        return $open;
    }

    /** @return Collection<int, Invoice> */
    private static function late(): Collection
    {
        /** @var Collection<int, Invoice> $late */
        $late = Resources\InvoiceResource::getEloquentQuery()->where('status', Invoice::STATUS_PENDING)->where('due_at', '<', now())->with('user')->oldest('due_at')->limit(3)->get();

        return $late;
    }
}
