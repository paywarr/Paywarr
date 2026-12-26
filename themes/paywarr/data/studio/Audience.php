<?php

namespace Paywarr\Studio;

use App\Models\User;
use InvalidArgumentException;

/** Request-local, never supplied by a document. Synthetic audiences have no database reader. */
final class Audience
{
    public const STAGES = ['guest', 'new', 'active', 'many', 'unpaid', 'expired'];

    private array $memo = [];

    private function __construct(private ?User $customer, private ?string $fixture) {}

    public static function sample(string $stage): self
    {
        if (!in_array($stage, self::STAGES, true)) {
            throw new InvalidArgumentException('Unknown customer stage');
        }

        return new self(null, $stage);
    }

    public static function current(): self
    {
        $user = auth()->user();
        if (!$user instanceof User || !$user->exists) {
            return self::sample('guest');
        }
        $key = 'paywarr.studio.audience.' . $user->getKey();
        $attributes = request()->attributes;
        if (!$attributes->has($key)) {
            $attributes->set($key, new self($user, null));
        }

        return $attributes->get($key);
    }

    public static function classify(bool $signed, bool $due, int $active, bool $had): string
    {
        return match (true) {
            !$signed => 'guest',
            $due => 'unpaid',
            $active > 1 => 'many',
            $active === 1 => 'active',
            $had => 'expired',
            default => 'new',
        };
    }

    public function stage(): string
    {
        if ($this->fixture !== null) {
            return $this->fixture;
        }
        if (!isset($this->memo['stage'])) {
            $user = $this->customer;
            if (!$user) {
                return 'guest';
            }
            $due = $user->invoices()->where('status', 'pending')->where('due_at', '<=', now())->exists();
            $counts = $user->services()->whereIn('status', ['active', 'cancelled', 'suspended'])
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $this->memo['stage'] = self::classify(true, $due, (int) ($counts['active'] ?? 0), $counts->isNotEmpty());
        }

        return $this->memo['stage'];
    }

    public function isLive(): bool
    {
        return $this->customer !== null && auth()->id() === $this->customer->getKey();
    }

    public function hasActiveMedia(): bool
    {
        return $this->isLive() && $this->customer !== null
            && $this->customer->services()->where('status', 'active')
                ->whereHas('product.server', fn ($query) => $query->where('extension', 'Paywarr'))->exists();
    }

    public function mediaEnabled(string $type): bool
    {
        if (!$this->isLive()) {
            return false;
        }
        $media = (require dirname(__DIR__) . '/media.php')();
        $field = MediaFragments::SOURCES[$type] ?? 'servers';

        return !empty($media['later']) && config('settings.theme_' . config('settings.theme') . '_media_' . $field, true)
            && !empty(array_filter($media['services'], fn ($row) => $row['status'] === 'active'
                && $row['service']->user_id === $this->customer?->getKey() && !$row['extra']));
    }

    /** Null denies rendering. Empty means the owner has no matching records. */
    public function rows(string $type): ?array
    {
        if ($this->fixture !== null) {
            if ($this->fixture === 'guest') {
                return null;
            }
            if ($this->fixture === 'new') {
                return [];
            }

            return match ($type) {
                'shop.subscriptions' => match ($this->fixture) {
                    'many' => ['Family', 'Web hosting', 'Business'],
                    'expired' => [],
                    default => ['Family'],
                },
                'shop.renewal' => in_array($this->fixture, ['unpaid', 'expired'], true) ? [] : ['Family · 19 days'],
                'shop.invoices' => [$this->fixture === 'unpaid' ? '#1042 · Payment due' : '#1041 · Paid'],
                'shop.credit' => ['$8.00'],
                'media.continue' => ['Low Tide', 'Night Shift'],
                'media.added' => ['After Hours', 'Blue Mountain'],
                'media.requests' => ['Rivers · Pending'],
                'media.coming' => ['Summer rain'],
                'media.libraries' => ['Films', 'Series'],
                'media.status' => ['Main server · Online'],
                'stats.spend' => ['124.50 EUR'],
                'stats.minutes' => ['820 minutes in the last 30 days'],
                default => null,
            };
        }
        $user = $this->customer;
        if (!$user || auth()->id() !== $user->getKey()) {
            return null;
        }
        if ($type === 'media.status') {
            if (!$this->mediaEnabled($type)) {
                return null;
            }
            $rows = [];
            foreach ((require dirname(__DIR__) . '/media.php')()['services'] as $row) {
                if ($row['service']->user_id !== $user->getKey() || $row['status'] !== 'active' || $row['extra']) {
                    continue;
                }
                foreach ($row['servers'] as $server) {
                    $rows[] = $server['name'] . ' · ' . match ($server['up'] ?? null) {
                        true => __('Online'), false => __('Offline'), default => __('Not checked'),
                    };
                }
            }

            return $rows;
        }
        if (in_array($type, ['shop.subscriptions', 'shop.renewal'], true)) {
            $this->memo['services'] ??= $user->services()->where('status', 'active')->with(['product', 'plan', 'cancellation'])
                ->orderBy('expires_at')->limit(5)->get()->filter(fn ($row) => $user->can('view', $row));
            $services = $this->memo['services'];
            if ($type === 'shop.renewal') {
                return $services->filter(fn ($service) => $service->plan?->type === 'recurring' && !$service->cancellation && $service->expires_at?->isFuture())
                    ->take(1)->map(fn ($service) => $service->label . ' · ' . $service->expires_at->toDateString())->values()->all();
            }

            return $services->map(fn ($service) => (string) $service->label)->values()->all();
        }

        return $this->memo[$type] ??= match ($type) {
            'shop.invoices' => $user->invoices()->latest()->limit(5)->get()->filter(fn ($row) => $user->can('view', $row))
                ->map(fn ($row) => '#' . ($row->number ?: $row->id) . ' · ' . __(ucfirst($row->status)))->values()->all(),
            'stats.spend' => $user->invoices()->where('invoices.status', 'paid')
                ->join('invoice_transactions as payment', 'payment.invoice_id', '=', 'invoices.id')
                ->where('payment.status', 'succeeded')
                ->where('payment.created_at', '>=', now()->startOfYear())
                ->where('payment.created_at', '<=', now())
                ->selectRaw('invoices.currency_code, SUM(payment.amount - payment.refunded_amount) as net')
                ->groupBy('invoices.currency_code')->orderBy('invoices.currency_code')->get()
                ->map(fn ($row) => number_format((float) $row->net, 2, '.', '') . ' ' . $row->currency_code)->all(),
            'shop.credit' => $user->credits()->with('currency')->get()->map(fn ($row) => (string) $row->formattedAmount)->all(),
            default => null,
        };
    }
}
