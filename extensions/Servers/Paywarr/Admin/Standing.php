<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Admin\Resources\FailedJobResource;
use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\ServerResource;
use App\Helpers\ExtensionHelper;
use App\Models\FailedJob;
use App\Models\Gateway;
use App\Models\Product;
use App\Models\Server;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\ActionCenter\RetryObservation;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/**
 * How the shop is doing: the one list the dashboard, Needs action, Health and the Integration Center read.
 * No page works out a state of its own.
 *
 * Reading it never asks a service: it shows what the hourly look, a test or a page found last. What was never
 * asked, cannot be asked, could not be read, or is older than two hours is "unknown", and unknown is never good.
 */
final class Standing
{
    /** Worst first. */
    public const STATES = ['error', 'look', 'unknown', 'good'];

    /** state => [word, its color in the console, its color in Filament] */
    public const WORDS = ['error' => ['Fix', 'bad', 'danger'], 'look' => ['Look', 'warn', 'warning'], 'unknown' => ['Unknown', 'calm', 'gray'], 'good' => ['Works', 'good', 'success']];

    public const AREAS = ['media' => 'Media servers', 'connections' => 'Connections', 'payments' => 'Payments', 'running' => 'The daily running', 'shop' => 'The shop'];

    /** An answer older than this says nothing about now. */
    public const OLD = 7200;

    private const FOUND = 'paywarr:standing:found';

    /** What adminHealth() goes through: part => [area, name, what it says when nothing is wrong]. */
    private const PARTS = [
        'design' => ['shop', 'The design', 'The chosen design is installed.'],
        'pages' => ['running', 'Pages', 'No page failed in the last 24 hours.'],
        'accounts' => ['shop', 'Customer accounts', 'Every email address belongs to one account.'],
        'verified' => ['media', 'Media servers behind the connections', 'Every one of them is verified.'],
        'servers' => ['media', 'Server settings', 'Public address and Discord are in order.'],
        'products' => ['shop', 'Products', 'Every product has what it needs.'],
        'mail' => ['shop', 'Confirmed email addresses', 'Customers confirm their address.'],
        'access' => ['shop', 'Access for paying customers', 'Everyone who paid has an invitation.'],
    ];

    /**
     * Every row there is, worst first. Only rows() may be shown: it leaves out what this person may not see.
     *
     * @return list<array{id: string, area: string, name: string, state: string, says: string, at: ?int, url: ?string, page: class-string}>
     */
    public static function all(?int $now = null): array
    {
        $now ??= time();
        $rows = [];
        // One source that cannot be read is unknown by itself, and hides none of the others.
        foreach (['media' => self::servers(...), 'connections' => self::connections(...), 'payments' => self::gateways(...), 'running' => self::running(...), 'shop' => self::found(...)] as $area => $source) {
            try {
                array_push($rows, ...$source($now));
            } catch (Throwable $e) {
                report($e);
                $rows[] = self::row("$area:unread", $area, __(self::AREAS[$area]), 'unknown', __('Could not be read. The details are in the error log.'), null, null, Pages\PaywarrChecks::class);
            }
        }
        $order = array_flip(self::STATES);
        usort($rows, fn ($a, $b) => $order[$a['state']] <=> $order[$b['state']]);

        return $rows;
    }

    /** What this person may see: each row belongs to a page, and that page decides. */
    public static function rows(): array
    {
        $rows = self::kept();
        $may = [];
        foreach (array_unique(array_column($rows, 'page')) as $page) {
            $may[$page] = $page::canAccess();
        }

        return array_values(array_filter($rows, fn (array $row) => $may[$row['page']]));
    }

    /** @return array{error: int, look: int, unknown: int, good: int} */
    public static function counts(?array $rows = null): array
    {
        return array_replace(array_fill_keys(self::STATES, 0), array_count_values(array_column($rows ?? self::rows(), 'state')));
    }

    /** What this person may see, area by area: the worst state there, and the rows in it. @return array<string, array{state: string, rows: list<array>}> */
    public static function areas(): array
    {
        $areas = [];
        foreach (self::rows() as $row) { // Worst first, so the first row of an area sets its state.
            $areas[$row['area']] ??= ['state' => $row['state'], 'rows' => []];
            if ($row['state'] === $areas[$row['area']]['state']) {
                $areas[$row['area']]['rows'][] = $row;
            }
        }

        return array_intersect_key(array_replace(self::AREAS, $areas), $areas);
    }

    /** Servers that did not answer, for a badge on every page. One nobody has asked is unknown, not down. */
    public static function down(): int
    {
        return count(array_filter(self::servers(time()), fn ($row) => $row['state'] === 'error'));
    }

    public static function find(string $id): ?array
    {
        return array_column(self::kept(), null, 'id')[$id] ?? null;
    }

    /** The next reading starts over; for after a test or a look in the same request. */
    public static function forget(): void
    {
        request()->attributes->remove(self::FOUND);
    }

    /** Asks the media servers and goes through the setup. Hourly, and when somebody opens Health. */
    public static function look(): void
    {
        try {
            $inventory = PaywarrInventory::get();
            $servers = Server::where('extension', 'Paywarr')->with('settings')->get();
            $products = Product::whereHas('server', fn ($query) => $query->where('extension', 'Paywarr'))->with(['settings', 'configOptions.children'])->get();
            $found = (new Paywarr([]))->adminHealth($inventory, $servers, $products, PaywarrInventory::services());
            // Nothing to check is not "all set": the dashboard asks for a product too.
            if ($servers->isNotEmpty() && $products->isEmpty()) {
                $found[] = ['level' => 'warning', 'what' => 'No product yet', 'detail' => 'Customers can buy nothing until a product uses a Paywarr server.', 'where' => 'new-product', 'part' => 'products'];
            }
            Cache::put(self::FOUND, ['at' => time(), 'found' => $found, 'silent' => array_filter($inventory, fn ($backend) => !$backend['ok']) !== [], 'servers' => $servers->count()], 7 * 86400);
        } catch (Throwable $e) {
            report($e); // The last look stays, and gets old by itself.
        }
        self::forget();
    }

    /** Good only while it is fresh. */
    public static function aged(string $state, ?int $at, int $now): string
    {
        return $at === null || $at <= 0 || $now - $at > self::OLD ? 'unknown' : $state;
    }

    private static function kept(): array
    {
        $request = request()->attributes;
        if (!$request->has(self::FOUND)) {
            $request->set(self::FOUND, self::all());
        }

        return $request->get(self::FOUND);
    }

    private static function row(string $id, string $area, string $name, string $state, string $says, ?int $at, ?string $url, string $page): array
    {
        return compact('id', 'area', 'name', 'state', 'says', 'at', 'url', 'page');
    }

    /** A row for something that is asked: its last answer, or why there is none. */
    private static function asked(string $id, string $area, string $name, ?array $answer, bool $testable, int $now, ?string $url, string $page): array
    {
        $at = $answer['at'] ?? null;
        $state = self::aged(match (true) { !empty($answer['unsure']) => 'unknown', empty($answer['ok']) => 'error', default => 'good' }, $at, $now);
        $says = match (true) {
            $answer === null && !$testable => __('Paywarr cannot test this one.'),
            $answer === null => __('Not tested yet.'),
            self::aged('good', $at, $now) === 'unknown' => __('The last answer is too old to say how it is now.'),
            default => __((string) $answer['text'], $answer['with'] ?? []),
        };

        return self::row($id, $area, $name, $state, $says, $at, $url, $page);
    }

    private static function servers(int $now): array
    {
        $asked = Connections::health();
        $seen = PaywarrInventory::answers();
        $rows = [];
        foreach (Server::where('type', 'server')->get() as $server) {
            // The newer of a test by hand and the look at the media servers.
            [$test, $look] = [$asked["server:$server->id"] ?? null, $seen[$server->id] ?? null];
            $own = $server->extension === 'Paywarr';
            $rows[] = self::asked("server:$server->id", 'media', $server->name, ($test['at'] ?? 0) >= ($look['at'] ?? 0) ? $test ?? $look : $look, $own || self::testable($server), $now,
                self::link("server:$server->id"), $own ? Pages\PaywarrStatus::class : ServerResource::class);
        }

        return $rows;
    }

    /** Whether it can be asked at all. One whose extension is no longer installed cannot, and must not take the menu down with it. */
    public static function testable(Server|Gateway $record): bool
    {
        try {
            return ExtensionHelper::hasFunction($record, 'testConfig');
        } catch (Throwable) {
            return false;
        }
    }

    private static function connections(int $now): array
    {
        $rows = [];
        $asked = Connections::health();
        $types = Connections::types();
        foreach (Connections::all() as $id => $connection) {
            if (!$connection['on']) {
                continue;
            }
            $rows[] = $connection['ready']
                ? self::asked("connection:$id", 'connections', $connection['name'], $asked[$id] ?? null, $types[$connection['type']]['test'] !== null, $now, self::link("connection:$id"), Pages\PaywarrSettings::class)
                : self::row("connection:$id", 'connections', $connection['name'], 'look', __('Something is still missing in its settings.'), $now, self::link("connection:$id"), Pages\PaywarrSettings::class);
        }
        if ($left = array_filter(StatsConnections::left(), fn (array $one) => !$one['same'])) {
            $rows[] = self::row('stats:own', 'connections', 'Paywarr Stats', 'look', isset($left['silo']) && !in_array('silo', StatsConnections::movable(), true)
                ? __('It has an address of its own for Silo, and the shop has no Silo server with a key. Add the server under Servers.')
                : __('It has an address of its own for :services, which wins over the one in the shop. Checks can move it.', ['services' => implode(' + ', array_map('ucfirst', array_keys($left)))]),
                $now, isset($left['silo']) && !in_array('silo', StatsConnections::movable(), true) ? self::link('page:servers') : self::link('page:paywarr-checks'), Pages\PaywarrChecks::class);
        }

        return $rows;
    }

    private static function gateways(int $now): array
    {
        $rows = [];
        $asked = Connections::health();
        foreach (Gateway::with('settings')->get() as $gateway) {
            if ($gateway->enabled) {
                $rows[] = self::asked("gateway:$gateway->id", 'payments', $gateway->name, $asked["gateway:$gateway->id"] ?? null,
                    $gateway->extension === 'PaywarrBTCPay' || self::testable($gateway), $now, self::link("gateway:$gateway->id"), GatewayResource::class);
            }
        }

        return $rows;
    }

    private static function running(int $now): array
    {
        $checks = Pages\PaywarrChecks::class;
        $run = RetryObservation::summarize(Paywarr::retryPendingSummary(), $now);
        $at = $run['finished_at'];
        $when = $at === null ? '' : date('Y-m-d H:i', $at);
        $rows = [match ($run['state']) {
            'unknown' => self::row('run', 'running', __('The hourly run'), 'unknown', __('It has not reported yet.'), null, null, $checks),
            'stale' => self::row('run', 'running', __('The hourly run'), 'error', __('Stopped. It last ran :when. Check that the scheduler is running.', ['when' => $when]), $at, null, $checks),
            default => self::row('run', 'running', __('The hourly run'), 'good', __('It runs. Last :when.', ['when' => $when]), $at, null, $checks),
        }];
        $counted = $at === null ? '' : ' ' . __('Last run: :time. Stopped on a new try: :done. Still failing: :failed.', ['time' => $when, 'done' => $run['retried'], 'failed' => $run['failed']]);
        $rows[] = self::row('retries', 'running', __('Subscriptions that could not be stopped'), ...match ($run['state']) {
            'attention' => ['error', __('Some customers still have access after their subscription was paused or cancelled, because the media server did not accept the change. Paywarr tries again every hour. Check below that every media server answers.') . $counted],
            'observed_clear' => ['good', __('Nothing failed in the last hourly run.') . $counted],
            'stale' => ['unknown', __('Unknown while the hourly run stands still.') . $counted],
            default => ['unknown', __('Unknown: the hourly run has not reported yet.')],
        }, ...['at' => $at, 'url' => null, 'page' => $checks]);

        $ran = (int) Cache::get('paywarr:queue:ran', 0);
        $stuck = Paywarr::queueStuckSince($now);
        $rows[] = self::row('queue', 'running', __('Paymenter\'s queue'), ...match (true) {
            config('queue.default') === 'sync' => ['good', __('Jobs run at once, without a queue.'), $now],
            $stuck !== null => ['error', __('It stands still since :when: invitations and mails wait. Start Paymenter\'s queue worker again; its log says why it stopped.', ['when' => date('Y-m-d H:i', $stuck)]), $stuck],
            self::aged('good', $ran, $now) === 'good' => ['good', __('Invitations and mails go out.'), $ran],
            default => ['unknown', __('No job has shown that it runs in the last two hours.'), $ran ?: null],
        }, ...['url' => null, 'page' => $checks]);

        $failed = FailedJob::count();
        $rows[] = self::row('jobs', 'running', __('Failed jobs'), $failed ? 'error' : 'good',
            $failed ? trans_choice('{1} A background job failed|[2,*] :count background jobs failed', $failed) . '. ' . __('Mail or provisioning may be missing.') : __('None.'), $now, FailedJobResource::getUrl(), FailedJobResource::class);

        $address = Paywarr::addressMismatch((string) config('app.url'), app()->runningInConsole() ? '' : request()->getHost());
        $rows[] = self::row('address', 'shop', __('The shop\'s address'), $address === null ? 'good' : 'look', $address === null ? __('It is the one this page was opened on.') : __($address) . '.', $now, url('admin/settings'), $checks);

        return $rows;
    }

    /** What the last look through the setup found, and the parts where it found nothing. */
    private static function found(int $now): array
    {
        $checks = Pages\PaywarrChecks::class;
        $last = Cache::get(self::FOUND);
        $at = is_array($last) ? (int) $last['at'] : null;
        $old = self::aged('good', $at, $now) === 'unknown';
        $rows = [];
        $with = [];
        foreach ($old ? [] : $last['found'] as $i => $row) {
            $part = $row['part'];
            $with[$part] = true;
            $rows[] = self::row("found:$part:$i", self::PARTS[$part][0], __($row['what']), match ($row['level']) { 'error' => 'error', 'unknown' => 'unknown', default => 'look' }, __($row['detail']), $at, self::link($row['where']), $checks);
        }
        foreach (array_diff_key(self::PARTS, $with) as $part => [$area, $name, $fine]) {
            if (!$old && $last['servers'] === 0 && in_array($part, ['servers', 'products', 'verified'], true)) {
                continue; // Nothing is set up, so there is nothing to call right.
            }
            // A product's servers and libraries cannot be compared with a server that is silent.
            $silent = !$old && $last['silent'] && in_array($part, ['products', 'verified'], true);
            $rows[] = self::row("part:$part", $area, __($name), $old || $silent ? 'unknown' : 'good', match (true) {
                $at === null => __('Not looked at yet.'),
                $old => __('The last look is too old to say how it is now.'),
                $silent => __('Cannot be looked at while a media server does not answer.'),
                default => __($fine),
            }, $at, null, $checks);
        }

        return $rows;
    }

    /** Where something is put right. */
    private static function link(string $where): ?string
    {
        [$kind, $id] = array_pad(explode(':', $where, 2), 2, '');
        $connection = 'Paymenter\\Extensions\\Others\\PaywarrConsole\\Admin\\Pages\\Connection';

        return match ($kind) {
            'server' => route('filament.admin.resources.servers.edit', ['record' => $id]),
            'gateway' => route('filament.admin.resources.gateways.edit', ['record' => $id]),
            'product' => route('filament.admin.resources.products.edit', ['record' => $id]),
            'option' => route('filament.admin.resources.config-options.edit', ['record' => $id]),
            'connection' => app()->bound('paywarr.console') && app('paywarr.console')() ? $connection::getUrl(['connection' => str_replace(':', '-', $id)]) : Pages\PaywarrSettings::getUrl(),
            'page' => url('admin/' . $id),
            'new-product' => route('filament.admin.resources.products.create'),
            default => null,
        };
    }
}
