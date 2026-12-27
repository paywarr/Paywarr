<?php

namespace Paywarr\Studio;

use App\Models\User;
use InvalidArgumentException;

/** Request-local, never supplied by a document. Synthetic audiences have no database reader. */
final class Audience
{
    public const STAGES = ['guest', 'new', 'active', 'many', 'unpaid', 'expired'];

    /** How a connected service answers in a preview. */
    public const ANSWERS = ['ready', 'empty', 'loading', 'stale', 'away'];

    private array $memo = [];

    private function __construct(private ?User $customer, private ?string $fixture, private string $answer = 'ready', private bool $readOnly = false) {}

    public static function readOnlyPreview(User $user): self
    {
        return new self($user, null, readOnly: true);
    }

    public function readOnly(): bool
    {
        return $this->readOnly;
    }

    public static function sample(string $stage, string $answer = 'ready'): self
    {
        if (!in_array($stage, self::STAGES, true) || !in_array($answer, self::ANSWERS, true)) {
            throw new InvalidArgumentException('Unknown customer stage');
        }

        return new self(null, $stage, $answer);
    }

    /** How the services answer here; a real customer's parts say it themselves. */
    public function answer(): string
    {
        return $this->answer;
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
        if ($this->readOnly || !$this->isLive()) {
            return false;
        }
        $media = (require dirname(__DIR__) . '/media.php')();
        $field = MediaFragments::SOURCES[$type] ?? 'servers';

        return !empty($media['later']) && config('settings.theme_' . config('settings.theme') . '_media_' . $field, true)
            && !empty(array_filter($media['services'], fn ($row) => $row['status'] === 'active'
                && $row['service']->user_id === $this->customer?->getKey() && !$row['extra']));
    }

    /** The customer in view; null in a preview and for a visitor. */
    public function customer(): ?User
    {
        return $this->isLive() ? $this->customer : null;
    }

    /** Whether a condition holds. The kind of screen is left to the stylesheet: the server cannot know it. */
    public function meets(array $when): bool
    {
        if (isset($when['stages']) && !in_array($this->stage(), $when['stages'], true)) {
            return false;
        }
        foreach ($when['needs'] ?? [] as $need) {
            if (!Capabilities::has($need)) {
                return false;
            }
        }
        $products = $when['products'] ?? [];
        $categories = $when['categories'] ?? [];
        if (!$products && !$categories) {
            return true;
        }
        if ($this->fixture !== null) {
            return in_array($this->fixture, ['active', 'many', 'unpaid'], true);
        }
        $this->memo['products'] ??= $this->customer()?->services()->where('status', 'active')->with('product:id,category_id')->get(['id', 'product_id'])
            ->map(fn ($service) => [(int) $service->product_id, (int) $service->product?->category_id])->all() ?? [];
        foreach ($this->memo['products'] as [$product, $category]) {
            if (in_array($product, $products, true) || in_array($category, $categories, true)) {
                return true;
            }
        }

        return false;
    }

    /** One detail as plain text; null when it is not known, or not this customer's to see. */
    public function detail(string $field, string $format): ?string
    {
        if (!isset(Details::all()[$field])) {
            return null;
        }
        $own = Extensions::of('details')[$field] ?? null;
        if ($own !== null) {
            if ($this->fixture !== null) {
                return is_string($own['sample'] ?? null) ? $own['sample'] : null;
            }
            try {
                $value = !$this->readOnly && is_callable($own['value'] ?? null) && $this->isLive() ? $own['value']($this->customer, $format) : null;

                return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
            } catch (\Throwable $error) {
                report($error);

                return null;
            }
        }
        if ($field === 'shop.name') {
            return function_exists('config') ? (string) config('app.name') ?: null : null;
        }
        if ($this->fixture !== null) {
            $signed = $this->fixture !== 'guest';
            $has = in_array($this->fixture, ['active', 'many', 'unpaid'], true);

            return match ($field) {
                'customer.first' => $signed ? 'Sam' : null,
                'customer.credit' => $signed && $this->fixture !== 'new' ? '$8.00' : null,
                'service.name' => $has ? 'Family' : null,
                'service.renews' => $has && $this->fixture !== 'unpaid' ? Details::date(new \DateTimeImmutable('+19 days'), $format) : null,
                'service.count' => $has ? ($this->fixture === 'many' ? '3' : '1') : null,
                'invoice.total' => $this->fixture === 'unpaid' ? '$12.00' : null,
                'invoice.due' => $this->fixture === 'unpaid' ? Details::date(new \DateTimeImmutable('-2 days'), $format) : null,
                default => null,
            };
        }
        $user = $this->customer();
        if (!$user) {
            return null;
        }
        if (str_starts_with($field, 'invoice.')) {
            $this->memo['owed'] ??= [$user->invoices()->where('status', 'pending')->orderBy('due_at')->first()];
            $invoice = $this->memo['owed'][0];
            if (!$invoice || !$user->can('view', $invoice)) {
                return null;
            }

            return $field === 'invoice.total' ? (string) $invoice->formattedRemaining : ($invoice->due_at ? Details::date($invoice->due_at, $format) : null);
        }

        return match ($field) {
            'customer.first' => trim((string) $user->first_name) ?: null,
            'customer.credit' => implode(', ', array_column($this->rows('shop.credit') ?? [], 'title')) ?: null,
            'service.name' => $this->renewal()?->label,
            'service.renews' => ($next = $this->renewal()) ? Details::date($next->expires_at, $format) : null,
            'service.count' => ($this->memo['count'] ??= $user->services()->where('status', 'active')->count()) ?: null,
            default => null,
        };
    }

    /** The customer's active services, the next to end first. */
    private function services(): \Illuminate\Support\Collection
    {
        // Asked for whole: a limit would leave out the one that renews next when others have no date.
        return $this->memo['services'] ??= collect($this->customer?->services()->where('status', 'active')->with(['product', 'plan', 'cancellation', 'currency'])
            ->orderByRaw('expires_at is null')->orderBy('expires_at')->get())->filter(fn ($row) => $this->customer->can('view', $row))->values();
    }

    private function renewal(): ?\App\Models\Service
    {
        return $this->services()->first(fn ($service) => $service->plan?->type === 'recurring' && !$service->cancellation && $service->expires_at?->isFuture());
    }

    private static function sampleRows(string $type, string $stage): ?array
    {
        if ($stage === 'guest') {
            return null;
        }
        if ($stage === 'new') {
            return [];
        }
        $row = static fn (string $title, string $note = '', string $value = '', string $state = '', array $more = []) => compact('title', 'note', 'value', 'state') + $more;
        $days = [120, 0, 45, 90, 30, 0, 160, 75, 60, 20, 110, 95, 0, 140];

        return match ($type) {
            'shop.subscriptions' => match ($stage) {
                'many' => [$row('Family', 'Renews in 19 days', '$12.00', 'good', ['url' => '#']), $row('Web hosting', 'Renews in 27 days', '$6.00', 'good', ['url' => '#']), $row('Business', 'Renews in 160 days', '$90.00', 'good', ['url' => '#'])],
                'expired' => [],
                default => [$row('Family', $stage === 'unpaid' ? 'Payment due' : 'Renews in 19 days', '$12.00', $stage === 'unpaid' ? 'warn' : 'good', ['url' => '#'])],
            },
            'shop.renewal' => in_array($stage, ['unpaid', 'expired'], true) ? [] : [$row('Family', '', '19 days', '', ['days' => 19])],
            'shop.invoices' => [...($stage === 'unpaid' ? [$row('#1042', 'Payment due', '$12.00', 'warn', ['url' => '#'])] : []), $row('#1041', 'Paid', '$12.00', 'good', ['url' => '#']), $row('#1036', 'Paid', '$12.00', 'good', ['url' => '#'])],
            'shop.credit' => [$row('$8.00')],
            'media.continue' => [$row('Low Tide', '38 min left', '', '', ['percent' => 62, 'art' => true]), $row('Night Shift', '12 min left', '', '', ['percent' => 81, 'art' => true]), $row('Paper Moons', '51 min left', '', '', ['percent' => 24, 'art' => true])],
            'media.added' => array_map(fn (string $title) => $row($title, '', '', '', ['art' => true]), ['After Hours', 'Blue Mountain', 'The Long Field', 'Seven Lamps', 'Small Hours']),
            'media.requests' => [$row('Rivers', '', 'Pending', 'quiet'), $row('Northbound', '', 'Ready', 'good')],
            'media.coming' => [$row('Summer rain', 'in 4 days', '', '', ['art' => true]), $row('Salt', 'in 11 days', '', '', ['art' => true])],
            'media.libraries' => [$row('Films'), $row('Series')],
            'media.status' => [$row('Main server', '', 'Online', 'good')],
            'stats.spend' => [$row('144.00 USD')],
            'stats.minutes' => [$row('16 hours', 'in the last 30 days', '', '', ['bars' => $days])],
            default => null,
        };
    }

    /**
     * What a part shows, as rows of plain text: title, note, value, state (good, warn, bad, quiet), and where it has them url, days, percent, src and bars.
     * Null denies rendering. Empty means the owner has no matching records.
     */
    public function rows(string $type): ?array
    {
        if ($this->fixture !== null) {
            return self::sampleRows($type, $this->fixture);
        }
        $user = $this->customer;
        if (!$user || auth()->id() !== $user->getKey()) {
            return null;
        }
        if ($this->readOnly && isset(MediaFragments::SOURCES[$type])) {
            return $this->memo[$type] ??= $this->previewMedia($type);
        }
        $row = static fn (string $title, string $note = '', string $value = '', string $state = '', array $more = []) => compact('title', 'note', 'value', 'state') + $more;
        if ($type === 'media.status') {
            if (!$this->mediaEnabled($type)) {
                return null;
            }
            $rows = [];
            foreach ((require dirname(__DIR__) . '/media.php')()['services'] as $service) {
                if ($service['service']->user_id !== $user->getKey() || $service['status'] !== 'active' || $service['extra']) {
                    continue;
                }
                foreach ($service['servers'] as $server) {
                    [$says, $state] = match ($server['up'] ?? null) {
                        true => [__('Online'), 'good'], false => [__('Offline'), 'bad'], default => [__('Not checked'), 'quiet'],
                    };
                    $rows[] = $row($server['name'], '', $says, $state);
                }
            }

            return $rows;
        }
        if ($type === 'shop.renewal') {
            $next = $this->renewal();

            return $next ? [$row((string) $next->label, $next->expires_at->isoFormat('D MMMM'), Details::date($next->expires_at, 'days'), '',
                ['days' => (int) now()->startOfDay()->diffInDays($next->expires_at->copy()->startOfDay()), 'url' => route('services.show', $next)])] : [];
        }

        return $this->memo[$type] ??= match ($type) {
            'shop.subscriptions' => $this->services()->map(fn ($service) => $row((string) $service->label,
                $service->cancellation ? __('Cancelled') . ($service->expires_at ? ', ' . __('ends :date', ['date' => $service->expires_at->isoFormat('D MMMM')]) : '')
                    : ($service->plan?->type === 'recurring' && $service->expires_at ? __('Renews :date', ['date' => $service->expires_at->isoFormat('D MMMM')]) : ''),
                (string) $service->formattedPrice, $service->cancellation ? 'quiet' : 'good', ['url' => route('services.show', $service)]))->all(),
            'shop.invoices' => $user->invoices()->with(['items', 'currency', 'transactions'])->latest()->limit(5)->get()->filter(fn ($invoice) => $user->can('view', $invoice))
                ->map(fn ($invoice) => $row('#' . ($invoice->number ?: $invoice->id), __(ucfirst($invoice->status)), (string) $invoice->formattedTotal,
                    ['paid' => 'good', 'pending' => 'warn'][$invoice->status] ?? 'quiet', ['url' => route('invoices.show', $invoice)]))->values()->all(),
            'stats.spend' => $user->invoices()->where('invoices.status', 'paid')
                ->join('invoice_transactions as payment', 'payment.invoice_id', '=', 'invoices.id')
                ->where('payment.status', 'succeeded')
                ->where('payment.created_at', '>=', now()->startOfYear())
                ->where('payment.created_at', '<=', now())
                ->selectRaw('invoices.currency_code, SUM(payment.amount - payment.refunded_amount) as net')
                ->groupBy('invoices.currency_code')->orderBy('invoices.currency_code')->get()
                ->map(fn ($sum) => $row(number_format((float) $sum->net, 2, '.', '') . ' ' . $sum->currency_code))->all(),
            'shop.credit' => $user->credits()->with('currency')->get()->map(fn ($credit) => $row((string) $credit->formattedAmount))->all(),
            default => null,
        };
    }

    /** The public showcase's already cached titles. The preview never refreshes providers or loads poster endpoints. */
    private function previewMedia(string $type): ?array
    {
        $gate = \Paymenter\Extensions\Servers\Paywarr\ShopGate::class;
        $paywarr = class_exists($gate) ? $gate::$extension : null;
        if ($type !== 'media.added' || !$paywarr?->showcaseOn()) {
            return null;
        }
        $shelves = \Illuminate\Support\Facades\Cache::get(\Paymenter\Extensions\Servers\Paywarr\Shared::SHELVES);
        if (!is_array($shelves)) {
            return null;
        }

        return array_map(fn (array $item) => ['title' => (string) $item['title'], 'art' => true], array_slice($shelves['new'] ?? [], 0, 12));
    }
}
