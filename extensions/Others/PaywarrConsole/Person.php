<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\InvoiceResource;
use App\Admin\Resources\ServiceResource;
use App\Admin\Resources\TicketResource;
use App\Admin\Resources\UserResource;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrCustomers;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrShopAccess;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/** One customer with everything this staff member may see, for the side pane and the full page. */
final class Person
{
    public static function of(User $user): array
    {
        abort_unless(UserResource::canView($user) || UserResource::canEdit($user), 403);
        $data = ['person' => $user, 'services' => null, 'invoices' => null, 'tickets' => null, 'access' => null, 'events' => [], 'links' => []];
        if (ServiceResource::canViewAny()) {
            $data['services'] = $user->services()->with(['product', 'plan', 'currency', 'cancellation'])->latest('id')->get();
            $data['monthly'] = Figures::monthly($data['services']);
            foreach ($data['services'] as $service) {
                $data['events'][] = [$service->created_at, 'ri-add-circle-line', __('Started :name', ['name' => $service->product->name ?? __('a subscription')])];
            }
        }
        if (InvoiceResource::canViewAny()) {
            $data['invoices'] = $user->invoices()->with(['items', 'transactions', 'currency', 'snapshot'])->latest('created_at')->limit(50)->get();
            $data['owes'] = [];
            $data['paid'] = [];
            // What was paid in each of the last twelve months, in the shop's own currency.
            $data['rhythm'] = [];
            for ($i = 11; $i >= 0; $i--) {
                $data['rhythm'][now()->startOfMonth()->subMonths($i)->format('Y-m')] = 0.0;
            }
            foreach ($data['invoices'] as $invoice) {
                $month = $invoice->created_at?->format('Y-m');
                if ($invoice->status === Invoice::STATUS_PAID && $invoice->currency_code === Figures::currency() && isset($data['rhythm'][$month])) {
                    $data['rhythm'][$month] += (float) $invoice->total;
                }
                $kind = match ($invoice->status) { Invoice::STATUS_PENDING => 'owes', Invoice::STATUS_PAID => 'paid', default => null };
                if ($kind) {
                    $data[$kind][$invoice->currency_code] = ($data[$kind][$invoice->currency_code] ?? 0) + (float) ($kind === 'owes' ? $invoice->remaining : $invoice->total);
                }
                $data['events'][] = [$invoice->created_at, 'ri-bill-line', __('Invoice :number for :amount', ['number' => $invoice->number ?? $invoice->id, 'amount' => $invoice->formattedTotal])];
            }
        }
        if (TicketResource::canViewAny()) {
            $data['tickets'] = $user->tickets()->latest('updated_at')->limit(20)->get();
            foreach ($data['tickets'] as $ticket) {
                $data['events'][] = [$ticket->created_at, 'ri-chat-3-line', __('Asked: :subject', ['subject' => $ticket->subject])];
            }
        }
        try {
            if (class_exists(PaywarrShopAccess::class) && PaywarrShopAccess::canAccess()) {
                $data['access'] = (new AdmissionStore)->find((string) $user->email)['state'] ?? 'none';
            }
        } catch (Throwable $e) {
            report($e);
        }
        $data['events'][] = [$user->created_at, 'ri-user-add-line', __('Created an account')];
        usort($data['events'], fn ($a, $b) => $b[0] <=> $a[0]);
        $data['events'] = array_slice($data['events'], 0, 14);

        if (UserResource::canEdit($user)) {
            $data['links'][] = [__('Edit account'), 'ri-pencil-line', UserResource::getUrl('edit', ['record' => $user])];
        }
        foreach ([[InvoiceResource::class, __('New invoice'), 'ri-bill-line'], [ServiceResource::class, __('New subscription'), 'ri-add-line'], [TicketResource::class, __('Write a ticket'), 'ri-chat-new-line']] as [$resource, $label, $icon]) {
            if ($resource::canCreate()) {
                $data['links'][] = [$label, $icon, $resource::getUrl('create', ['user_id' => $user->id])];
            }
        }

        return $data;
    }

    /**
     * The access to the media servers, one line per server, from what the shop has stored. Null when this person may not see it.
     *
     * @return ?list<array{service: Service, server: string, user: string, word: string, tone: string, can: ?string}>
     */
    public static function media(User $user): ?array
    {
        if (!class_exists(PaywarrCustomers::class) || !PaywarrCustomers::canAccess()) {
            return null;
        }
        $lines = [];
        $services = $user->services()->whereIn('status', ['active', 'pending', 'suspended'])->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))
            ->with(['user', 'product.server', 'product.settings', 'properties'])->latest('id')->get();
        foreach ($services as $service) {
            try {
                $summary = (new Paywarr([]))->adminSummary($service);
            } catch (Throwable $e) {
                report($e);
                $lines[] = ['service' => $service, 'server' => (string) $service->product->server->name, 'user' => '', 'word' => __('Unknown'), 'tone' => 'calm', 'can' => null];

                continue;
            }
            $active = $service->status === Service::STATUS_ACTIVE && !$summary['paused'];
            foreach ($summary['grants'] ?: [['server' => '', 'users' => [], 'invite_url' => '', 'invite_expires' => '']] as $grant) {
                $until = $grant['invite_expires'] !== '' ? strtotime($grant['invite_expires']) : false;
                [$word, $tone] = match (true) {
                    (bool) $summary['paused'] => [__('Paused'), 'calm'],
                    $service->status === Service::STATUS_SUSPENDED => [__('Suspended'), 'bad'],
                    (bool) $grant['users'] => [__('Has access'), 'good'],
                    $grant['invite_url'] === '' => [__('No invitation yet'), 'warn'],
                    $until !== false && $until < time() => [__('The invitation has expired'), 'bad'],
                    default => [__('Invited, no user yet'), 'warn'],
                };
                $lines[] = ['service' => $service, 'server' => $grant['server'] !== '' ? $grant['server'] : (string) $service->product->server->name, 'user' => implode(', ', $grant['users']),
                    'word' => $word, 'tone' => $tone, 'can' => $active && !$summary['gift'] ? ($grant['users'] ? 'password' : 'invite') : null];
            }
        }

        return $lines;
    }

    /** Initials and a steady color number, instead of a drawn avatar. @return array{0: string, 1: int} */
    public static function face(User $user): array
    {
        $name = trim($user->first_name . ' ' . $user->last_name) ?: (string) $user->email;
        $words = preg_split('/\s+/u', $name) ?: [];

        return [mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : '')), $user->id % 5];
    }

    /** The word for a customer's standing, and its tone. @return array{0: string, 1: string} */
    public static function standing(User $user): array
    {
        return match (true) {
            $user->role_id !== null => [__('Staff'), 'calm'],
            (int) ($user->late_count ?? 0) > 0 => [__('Payment late'), 'warn'],
            (int) ($user->active_count ?? 0) > 0 => [__('Active'), 'good'],
            (int) ($user->paused_count ?? 0) > 0 => [__('Suspended'), 'bad'],
            default => [__('No subscription'), 'calm'],
        };
    }

    /** @param \Illuminate\Database\Eloquent\Builder<User> $query */
    public static function counted($query)
    {
        return $query->withCount([
            'services as active_count' => fn ($q) => $q->where('status', Service::STATUS_ACTIVE),
            'services as paused_count' => fn ($q) => $q->where('status', Service::STATUS_SUSPENDED),
            'invoices as late_count' => fn ($q) => $q->where('status', Invoice::STATUS_PENDING)->where('due_at', '<', now()),
        ]);
    }
}
