<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\Audits\AuditResource;
use App\Admin\Resources\InvoiceResource;
use App\Admin\Resources\InvoiceTransactions\InvoiceTransactionResource;
use App\Admin\Resources\ServiceCancellationResource;
use App\Admin\Resources\ServiceResource;
use App\Admin\Resources\TicketResource;
use App\Admin\Resources\UserResource;
use App\Enums\InvoiceTransactionStatus;
use App\Models\Audit;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrCustomers;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrShopAccess;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/** One customer with everything this staff member may see, for the side pane and the full page. */
final class Person
{
    /** @param int $story how many events of the story to read; 0 reads none */
    public static function of(User $user, int $story = 0): array
    {
        abort_unless(UserResource::canView($user) || UserResource::canEdit($user), 403);
        $data = ['person' => $user, 'services' => null, 'invoices' => null, 'tickets' => null, 'access' => null, 'events' => [], 'older' => false, 'links' => []];
        if (ServiceResource::canViewAny()) {
            $data['services'] = $user->services()->with(['product', 'plan', 'currency', 'cancellation'])->latest('id')->get();
            $data['monthly'] = Figures::monthly($data['services']);
        }
        if (InvoiceResource::canViewAny()) {
            $data['invoices'] = $user->invoices()->with(['items', 'transactions', 'currency', 'snapshot'])->latest('created_at')->limit(max(50, $story + 1))->get();
            $data['owes'] = [];
            foreach ($user->invoices()->where('status', Invoice::STATUS_PENDING)->with(['items', 'transactions', 'currency', 'snapshot'])->get() as $invoice) {
                $data['owes'][$invoice->currency_code] = ($data['owes'][$invoice->currency_code] ?? 0) + (float) $invoice->remaining;
            }
            $paid = Figures::paidBy($user);
            $data['paid'] = Figures::sum($paid);
            // What was paid in each of the last twelve months, in the shop's own currency.
            $data['rhythm'] = [];
            for ($i = 11; $i >= 0; $i--) {
                $data['rhythm'][now()->startOfMonth()->subMonths($i)->format('Y-m')] = 0.0;
            }
            foreach ($paid[Figures::currency()] ?? [] as $day => $sum) {
                if (isset($data['rhythm'][substr($day, 0, 7)])) {
                    $data['rhythm'][substr($day, 0, 7)] += $sum;
                }
            }
        }
        if (TicketResource::canViewAny()) {
            $data['tickets'] = $user->tickets()->latest('updated_at')->limit(20)->get();
        }
        try {
            if (class_exists(PaywarrShopAccess::class) && PaywarrShopAccess::canAccess()) {
                $data['access'] = (new AdmissionStore)->find((string) $user->email)['state'] ?? 'none';
            }
        } catch (Throwable $e) {
            report($e);
        }
        if ($story > 0) {
            $events = self::story($user, $data, $story + 1);
            $data['events'] = array_slice($events, 0, $story);
            $data['older'] = count($events) > $story;
        }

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
     * What happened, newest first, from what Paymenter and Paywarr keep already. Each source asks its own page whether this person may see it.
     * Every source gives its newest $take, so the newest $take of them all are right.
     *
     * @return list<array{0: ?\Carbon\CarbonInterface, 1: string, 2: string}>
     */
    private static function story(User $user, array $data, int $take): array
    {
        $events = [[$user->created_at, 'ri-user-add-line', __('Created an account')]];
        $add = function (string $icon, iterable $rows, callable $say, string $at = 'created_at') use (&$events) {
            foreach ($rows as $row) {
                $events[] = [$row->{$at}, $icon, $say($row)];
            }
        };
        $name = fn (?Service $service) => $service->product->name ?? __('a subscription');
        $add('ri-add-circle-line', $data['services'] ?? [], fn (Service $service) => __('Started :name', ['name' => $name($service)]));
        $add('ri-bill-line', $data['invoices'] ?? [], fn (Invoice $invoice) => __('Invoice :number for :amount', ['number' => $invoice->number ?? $invoice->id, 'amount' => $invoice->formattedTotal]));
        if ($data['tickets'] !== null) {
            $add('ri-chat-3-line', $user->tickets()->latest('created_at')->limit($take)->get(), fn ($ticket) => __('Asked: :subject', ['subject' => $ticket->subject]));
        }
        if (InvoiceTransactionResource::canViewAny()) {
            $add('ri-bank-card-line', InvoiceTransactionResource::getEloquentQuery()->reorder()->whereHas('invoice', fn ($q) => $q->where('user_id', $user->id))->with(['invoice', 'gateway'])->latest('created_at')->limit($take)->get(), function (InvoiceTransaction $payment) {
                $with = ['amount' => Figures::money((float) $payment->amount, $payment->invoice->currency_code), 'method' => $payment->gateway->name ?? __('By hand'), 'back' => Figures::money((float) $payment->refunded_amount, $payment->invoice->currency_code)];

                return match (true) {
                    $payment->status === InvoiceTransactionStatus::Failed => __('A payment of :amount failed (:method)', $with),
                    $payment->status === InvoiceTransactionStatus::Processing => __('A payment of :amount is on its way (:method)', $with),
                    (bool) $payment->is_credit_transaction => __('Used :amount of account credit', $with),
                    $payment->refunded_amount > 0 => __('Paid :amount (:method), :back of it refunded since', $with),
                    default => __('Paid :amount (:method)', $with),
                };
            });
        }
        if (ServiceCancellationResource::canViewAny()) {
            $add('ri-logout-box-r-line', ServiceCancellationResource::getEloquentQuery()->reorder()->whereHas('service', fn ($q) => $q->where('user_id', $user->id))->with('service.product')->latest('created_at')->limit($take)->get(),
                fn ($cancellation) => __('Cancellation of :name', ['name' => $name($cancellation->service)]));
        }
        if (AuditResource::canViewAny()) {
            $add('ri-edit-line', self::changes($user, $take), fn (Audit $audit) => self::change($audit));
        }
        if (class_exists(PaywarrCustomers::class) && PaywarrCustomers::canAccess()) {
            foreach (json_decode((string) $user->properties()->where('key', Paywarr::PROP_LOG)->value('value'), true) ?: [] as $line) {
                $events[] = [Carbon::createFromTimestamp((int) ($line['at'] ?? 0), config('app.timezone')), 'ri-key-2-line', trim(($line['what'] ?? '') . (filled($line['by'] ?? '') ? ' (' . $line['by'] . ')' : ''))];
            }
        }
        usort($events, fn ($a, $b) => $b[0] <=> $a[0]);

        return array_slice($events, 0, $take);
    }

    /** From the audit log: what somebody else changed for this customer, and every new status of a subscription, also by the system. */
    private static function changes(User $user, int $take)
    {
        $service = (new Service)->getMorphClass();

        return Audit::with(['user', 'auditable'])->where('event', 'updated')
            ->where(function ($query) use ($user, $service) {
                $query->where(fn ($q) => $q->where('auditable_type', $user->getMorphClass())->where('auditable_id', $user->id));
                if (ServiceResource::canViewAny()) {
                    $query->orWhere(fn ($q) => $q->where('auditable_type', $service)->whereIn('auditable_id', Service::where('user_id', $user->id)->select('id')));
                }
                if (InvoiceResource::canViewAny()) {
                    $query->orWhere(fn ($q) => $q->where('auditable_type', (new Invoice)->getMorphClass())->whereIn('auditable_id', Invoice::where('user_id', $user->id)->select('id')));
                }
            })
            ->where(fn ($query) => $query->where('user_id', '!=', $user->id)->orWhere(fn ($q) => $q->where('auditable_type', $service)->where('new_values', 'like', '%"status"%')))
            ->latest('created_at')->latest('id')->limit($take)->get();
    }

    /** What was changed is said by name; of the values only a subscription's status. */
    private static function change(Audit $audit): string
    {
        $new = (array) $audit->new_values;
        $what = __(Str::headline(class_basename((string) $audit->auditable_type))) . ' ' . $audit->auditable_id;
        $who = $audit->user->name ?? __('The system');
        if ($audit->auditable instanceof Service && isset($new['status'])) {
            return __(':what: :from to :to (:who)', ['what' => $what, 'from' => __(ucfirst((string) ($audit->old_values['status'] ?? ''))), 'to' => __(ucfirst((string) $new['status'])), 'who' => $who]);
        }

        return __(':who changed :what: :fields', ['who' => $who, 'what' => $what, 'fields' => implode(', ', array_map(fn ($field) => mb_strtolower(__(Str::of((string) $field)->beforeLast('_id')->replace('_', ' ')->ucfirst()->toString())), array_keys($new)))]);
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
