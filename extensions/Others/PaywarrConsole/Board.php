<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources;
use App\Models\Audit;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use InvalidArgumentException;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrChecks;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrShopAccess;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Throwable;

/** Dashboard Studio: the parts a dashboard can have, the starting dashboards, and the rules for a person's own. */
final class Board
{
    /** part => [name, what it tells, columns of twelve to start with, the least it needs, the page that decides who may see it] */
    public const PARTS = [
        'money' => ['Money line', 'What came in, against the period before, and what is on its way', 8, 6, Resources\InvoiceTransactions\InvoiceTransactionResource::class],
        'figures' => ['Key figures', 'Expected, monthly and unpaid amounts', 4, 3, Resources\InvoiceResource::class],
        'queue' => ['Needs action', 'Tickets, applications, late payments and problems', 7, 4, null],
        'state' => ['How the shop is doing', 'Servers, connections, payments and jobs: what works, what does not and what is unknown', 5, 4, PaywarrChecks::class],
        'coming' => ['Two weeks ahead', 'Subscriptions that renew, day by day', 7, 5, Resources\ServiceResource::class],
        'growth' => ['New customers', 'Accounts created each day', 6, 4, Resources\UserResource::class],
        'standing' => ['Subscriptions by status', 'Active, waiting, suspended and cancelled', 6, 3, Resources\ServiceResource::class],
        'sellers' => ['What sells', 'Products by monthly income', 6, 4, Resources\ServiceResource::class],
        'orders' => ['Latest orders', 'The newest orders and who placed them', 6, 4, Resources\OrderResource::class],
        'late' => ['Unpaid by age', 'How late the open invoices are', 6, 5, Resources\InvoiceResource::class],
        'methods' => ['How people paid', 'Payment methods in the last 90 days', 6, 3, Resources\InvoiceTransactions\InvoiceTransactionResource::class],
        'tickets' => ['Open tickets', 'Conversations that are not closed', 6, 4, Resources\TicketResource::class],
        'access' => ['Asks for access', 'New applications to the shop', 6, 4, PaywarrShopAccess::class],
        'activity' => ['Just happened', 'The newest changes from the audit log', 7, 4, Resources\Audits\AuditResource::class],
    ];

    /** Dashboards everyone can start from. */
    public const STARTS = [
        'Overview' => [['money', 8], ['figures', 4], ['queue', 7], ['state', 5], ['coming', 7], ['standing', 5], ['activity', 12]],
        'Finance' => [['money', 8], ['figures', 4], ['late', 7], ['methods', 5], ['sellers', 6], ['orders', 6]],
        'Support' => [['queue', 6], ['tickets', 6], ['access', 6], ['activity', 6]],
        'Growth' => [['growth', 7], ['standing', 5], ['sellers', 6], ['coming', 6], ['orders', 12]],
    ];

    private const MOST = 24;

    /** Every part this person may add: Paywarr's, then widgets other modules give the panel. @return array<string, array{name: string, about: string, size: int, least: int}> */
    public static function parts(): array
    {
        $parts = [];
        foreach (self::PARTS as $id => [$name, $about, $size, $least, $page]) {
            if ($page === null || (class_exists($page) && $page::canAccess())) {
                $parts[$id] = ['name' => __($name), 'about' => __($about), 'size' => $size, 'least' => $least];
            }
        }
        foreach (self::widgets() as $id => $class) {
            $name = (string) str(class_basename($class))->headline();
            $parts[$id] = ['name' => __($name), 'about' => __('A widget from the classic dashboard or a module'), 'size' => 6, 'least' => 4];
        }

        return $parts;
    }

    /** Panel widgets this person may see. The classic overview is left out: its parts are here one by one. @return array<string, class-string> */
    public static function widgets(): array
    {
        $widgets = [];
        foreach (Filament::getPanel('admin')->getWidgets() as $widget) {
            $class = is_string($widget) ? $widget : $widget->widget;
            try {
                if ($class !== 'App\\Admin\\Widgets\\Overview' && $class::canView()) {
                    $widgets['widget:' . substr(md5($class), 0, 10)] = $class;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $widgets;
    }

    /** @return array{0: string, 1: list<array{w: string, s: int}>, 2: bool} name, parts, whether it is the person's own */
    public static function current(): array
    {
        $own = Prefs::get('boards');
        $name = Prefs::get('board') ?? self::shopStart();
        if (isset($own[$name])) {
            return [$name, $own[$name], true];
        }
        $name = isset(self::STARTS[$name]) ? $name : 'Overview';

        return [$name, self::start($name), false];
    }

    public static function start(string $name): array
    {
        return array_map(fn (array $part) => ['w' => $part[0], 's' => $part[1]], self::STARTS[$name] ?? self::STARTS['Overview']);
    }

    public static function shopStart(): string
    {
        $name = (string) Shell::setting('board');

        return isset(self::STARTS[$name]) ? $name : 'Overview';
    }

    /** @throws InvalidArgumentException */
    public static function name(mixed $name): string
    {
        $name = is_string($name) ? trim(preg_replace('/\s+/u', ' ', strip_tags($name)) ?? '') : '';
        if ($name === '' || mb_strlen($name) > 40) {
            throw new InvalidArgumentException('Give the dashboard a name of at most 40 characters.');
        }

        return $name;
    }

    /** Checked parts of one dashboard. Unknown ones are kept out, not stored: a file may come from another shop. @return list<array{w: string, s: int}> */
    public static function items(mixed $items): array
    {
        $clean = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $id = is_array($item) ? (string) ($item['w'] ?? '') : '';
            if (isset($clean[$id]) || !(isset(self::PARTS[$id]) || preg_match('/^widget:[0-9a-f]{10}$/', $id))) {
                continue;
            }
            $clean[$id] = ['w' => $id, 's' => max(self::PARTS[$id][3] ?? 4, min(12, (int) ($item['s'] ?? 6)))];
        }

        return array_slice(array_values($clean), 0, self::MOST);
    }

    public static function boards(mixed $boards): array
    {
        $clean = [];
        foreach (is_array($boards) ? $boards : [] as $name => $items) {
            $clean[self::name((string) $name)] = self::items($items);
        }
        if (count($clean) > 12) {
            throw new InvalidArgumentException('Twelve dashboards is the most one person can have.');
        }

        return $clean;
    }

    /** What a part shows. The caller has checked parts(). */
    public static function data(string $id, int $days): array
    {
        $now = CarbonImmutable::now();
        $services = Resources\ServiceResource::canAccess();

        return match ($id) {
            'money' => self::money($now, $days, $services),
            'figures' => ['expected' => $services ? Figures::sum(Figures::renewals($now, $now->addDays((int) ceil($days / 2))->endOfDay())) : null, 'span' => (int) ceil($days / 2),
                'monthly' => $services ? Figures::monthly() : null, 'active' => $services ? Resources\ServiceResource::getEloquentQuery()->where('status', Service::STATUS_ACTIVE)->count() : 0, 'outstanding' => Figures::outstanding()],
            'queue' => ['queue' => array_slice(Queue::items(), 0, 5), 'waiting' => Queue::count()],
            'state' => ['areas' => Standing::areas()],
            'coming' => ['coming' => self::coming($now)],
            'growth' => ['days' => self::perDay(Resources\UserResource::getEloquentQuery(), $now, $days)],
            'standing' => ['states' => array_replace(['active' => 0, 'pending' => 0, 'suspended' => 0, 'cancelled' => 0], Resources\ServiceResource::getEloquentQuery()->reorder()->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status')->map(fn ($n) => (int) $n)->all())],
            'sellers' => ['sellers' => Figures::sellers()],
            'orders' => ['orders' => Resources\OrderResource::getEloquentQuery()->with(['user', 'services.product'])->latest('id')->limit(6)->get()],
            'late' => ['outstanding' => Figures::outstanding()],
            'methods' => ['methods' => Figures::methods($now->subDays(90))],
            'tickets' => ['tickets' => Resources\TicketResource::getEloquentQuery()->where('status', '!=', 'closed')->with('user')->latest('updated_at')->limit(6)->get()],
            'access' => ['pending' => (new AdmissionStore)->recent(limit: 6, state: 'pending')['items']],
            'activity' => ['activity' => Audit::with('user')->latest('id')->limit(8)->get()],
            default => [],
        };
    }

    private static function money(CarbonImmutable $now, int $days, bool $services): array
    {
        $code = Figures::currency();
        $received = Figures::received($now->subDays($days - 1)->startOfDay(), $now);
        $earlier = Figures::received($now->subDays(2 * $days - 1)->startOfDay(), $now->subDays($days)->endOfDay());
        $ahead = $services ? Figures::renewals($now, $now->addDays((int) ceil($days / 2))->endOfDay()) : [];
        $sum = array_sum($received[$code] ?? []);
        $before = array_sum($earlier[$code] ?? []);

        return ['received' => Figures::sum($received), 'expected' => Figures::sum($ahead), 'change' => $before > 0 ? ($sum - $before) / $before : null,
            'line' => self::line($received[$code] ?? [], $ahead[$code] ?? [], $earlier[$code] ?? [], $now, $days)];
    }

    /** Received and expected money on one axis with today between them, as running totals beside the period before. */
    private static function line(array $received, array $ahead, array $earlier, CarbonImmutable $now, int $days): array
    {
        $bars = [];
        $run = 0;
        $before = 0;
        for ($i = 1 - $days; $i <= (int) ceil($days / 2); $i++) {
            $day = $now->addDays($i);
            $sum = max(0, ($i <= 0 ? $received : $ahead)[$day->toDateString()] ?? 0);
            $bars[] = ['day' => $day, 'sum' => $sum, 'run' => $run += $sum, 'before' => $i <= 0 ? $before += max(0, $earlier[$day->subDays($days)->toDateString()] ?? 0) : null];
        }

        return ['bars' => $bars, 'peak' => max(1, $run, $before), 'now' => $days - 1];
    }

    /** The next two weeks: who renews each day and for how much. */
    private static function coming(CarbonImmutable $now): array
    {
        $services = Resources\ServiceResource::getEloquentQuery()->where('status', Service::STATUS_ACTIVE)->whereBetween('expires_at', [$now->startOfDay(), $now->addDays(13)->endOfDay()]);
        $sums = (clone $services)->reorder()->selectRaw('date(expires_at) as day, currency_code as code, count(*) as people, sum(price * quantity) as total')->groupBy('day', 'code')->toBase()->get()->groupBy('day');
        // A name where one renews; the day's page has the rest.
        /** @var \Illuminate\Support\Collection<string, Service> $names */
        $names = (clone $services)->whereIn(\Illuminate\Support\Facades\DB::raw('date(expires_at)'), $sums->filter(fn ($rows) => $rows->sum('people') == 1)->keys())->with('user')->get()->keyBy(fn ($service) => substr((string) $service->getAttribute('expires_at'), 0, 10));
        $days = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $now->addDays($i);
            $rows = $sums[$day->toDateString()] ?? collect();
            $days[] = ['day' => $day, 'people' => (int) $rows->sum('people'), 'name' => $names[$day->toDateString()]->user->name ?? null, 'sums' => $rows->mapWithKeys(fn ($row) => [$row->code => (float) $row->total])->all()];
        }

        return $days;
    }

    private static function perDay($query, CarbonImmutable $now, int $days): array
    {
        $counts = $query->reorder()->where('created_at', '>=', $now->subDays($days - 1)->startOfDay())->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->toBase()->pluck('total', 'day');
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $out[] = ['day' => $day = $now->subDays($i), 'count' => (int) ($counts[$day->toDateString()] ?? 0)];
        }

        return $out;
    }
}
