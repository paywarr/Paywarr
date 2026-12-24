<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

use App\Helpers\ExtensionHelper;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The calendar's ledger: one row per opened door, which the database itself keeps to one per customer, year and
 * door, and how many are left of the gifts that are limited. ChristmasCalendar::open() writes it in the gift's own
 * transaction, beside the record on the customer, so an older version still finds every opened door.
 *
 * OFF until staff turn it on under Publish in Calendar Studio (switchOn), which also makes its tables: a shop that
 * never does so has none.
 */
final class Ledger
{
    public const ON_KEY = 'calendar-ledger';

    private const BUDGET = 'budget';

    /** Ask before the transaction starts: a read inside it would fix what the transaction sees before it holds its locks. */
    public static function on(): bool
    {
        return self::setting(self::ON_KEY) !== null;
    }

    /** The limits real doors follow in a year. */
    public static function limits(int $year): array
    {
        return Draw::limits(self::on() ? self::setting(ChristmasCalendar::REAL_LIMITS_KEY . '-' . $year) : null);
    }

    /** What is left of a year's limited gifts (the budget in free days), by gift. */
    public static function left(int $year): array
    {
        $left = DB::table('paywarr_calendar_stock')->where('year', $year)->pluck('left', 'gift')->map(fn ($n) => (int) $n)->all();

        return isset($left[self::BUDGET]) ? [self::BUDGET => $left[self::BUDGET] / 100] + $left : $left;
    }

    /** SQLite has one writer and no row locks: there the shop's cache lock stays. */
    public static function rowLocks(): bool
    {
        return DB::connection()->getDriverName() !== 'sqlite';
    }

    /** The row openings share and publishing takes alone. Made outside the transaction, so two never make it at once inside one. */
    public static function year(int $year): void
    {
        DB::table('paywarr_calendar_years')->insertOrIgnore(['year' => $year]);
    }

    /** First statement of a transaction: openings pass together ($alone false); a publish or new limits wait for them and hold them back. */
    public static function hold(int $year, bool $alone): void
    {
        $row = DB::table('paywarr_calendar_years')->where('year', $year);
        if (!self::rowLocks()) {
            // SQLite refuses at once ("database is locked") when a transaction reads first and writes later while another writes. One that starts by writing waits.
            $row->update(['year' => $year]);

            return;
        }
        ($alone ? $row->lockForUpdate() : $row->sharedLock())->first();
    }

    /**
     * What Draw needs to know for this customer and door, with the limited gifts the door can give locked in one
     * order: two openings never wait for each other in a circle, and the last piece is drawn by one of them.
     *
     * @return array{opened: int[], limits: array, state: array}
     */
    public static function before(int $user, int $year, array $door, array $rules): array
    {
        $limits = Draw::limits(self::setting(ChristmasCalendar::REAL_LIMITS_KEY . '-' . $year));
        $state = Draw::START;
        $mine = DB::table('paywarr_calendar_openings')->where('user_id', $user)->where('year', $year)->get(['door', 'type', 'amount', 'rarity']);
        foreach ($mine as $row) {
            $state = Draw::after($state, (array) $row);
        }
        $can = [...(Calendar::withPool($door, $rules['pool'])['choices'] ?? [$door]), ...($limits['instead'] === 'pool' ? $rules['pool'] : [])];
        $rows = DB::table('paywarr_calendar_stock')->where('year', $year)->whereIn('gift', [self::BUDGET, ...array_map(Draw::key(...), $can)])->orderBy('gift')->lockForUpdate()->get()->keyBy('gift');
        // What is left stands for the limit, so what others were given counts as nothing here.
        [$state['given'], $state['spent'], $limits['stock']] = [[], 0.0, $rows->except(self::BUDGET)->map(fn ($row) => (int) $row->left)->all()];
        if ($budget = $rows->get(self::BUDGET)) {
            [$limits['budget'], $state['spent']] = [$budget->total / 100, ($budget->total - $budget->left) / 100];
        }

        return ['opened' => $mine->pluck('door')->map(fn ($n) => (int) $n)->all(), 'limits' => $limits, 'state' => $state];
    }

    /** Writes the opened door and takes its gift from what is left. In the opening's transaction: it throws, and nothing is kept, if there is none left. */
    public static function write(int $user, int $year, int $door, array $record, ?string $why): void
    {
        DB::table('paywarr_calendar_openings')->insert(self::row($user, $year, $door, $record) + ['why' => $why]);
        if ($record['type'] === 'note') {
            return;
        }
        foreach ([self::BUDGET => self::value($record), Draw::key($record) => 1] as $gift => $n) {
            $stock = fn () => DB::table('paywarr_calendar_stock')->where('year', $year)->where('gift', $gift);
            if ($stock()->where('left', '>=', $n)->decrement('left', $n) === 0 && $n > 0 && $stock()->exists()) {
                throw new RuntimeException('Nothing left of ' . $gift . '.');
            }
        }
    }

    /** Sets a year's limits. What was given already counts. */
    public static function saveLimits(int $year, array $limits): void
    {
        $limits = Draw::limits($limits);
        self::alone($year, function () use ($year, $limits) {
            self::count($year, $limits);
            self::put(ChristmasCalendar::REAL_LIMITS_KEY . '-' . $year, $limits);
        });
    }

    /** What is left of a year's limited gifts, from the limits and the doors in the ledger. While no door opens. */
    private static function count(int $year, array $limits): void
    {
        $given = DB::table('paywarr_calendar_openings')->where('year', $year)->where('type', '!=', 'note')->groupBy('type', 'amount')
            ->get(['type', 'amount', DB::raw('count(*) as n'), DB::raw('sum(value) as spent')])->keyBy(fn ($row) => Draw::key((array) $row));
        $rows = [];
        foreach ($limits['stock'] as $gift => $total) {
            $rows[] = ['year' => $year, 'gift' => $gift, 'total' => $total, 'left' => max(0, $total - (int) ($given->get($gift)->n ?? 0))];
        }
        if ($limits['budget'] > 0) {
            $total = (int) round($limits['budget'] * 100);
            $rows[] = ['year' => $year, 'gift' => self::BUDGET, 'total' => $total, 'left' => max(0, $total - (int) $given->sum('spent'))];
        }
        DB::table('paywarr_calendar_stock')->where('year', $year)->delete();
        DB::table('paywarr_calendar_stock')->insert($rows);
    }

    /** Runs $do in a transaction no opening of the year overlaps. */
    public static function alone(int $year, callable $do): mixed
    {
        self::year($year);

        return Cache::lock('seasons:calendar:publish-' . $year, 30)->block(10, fn () => DB::transaction(function () use ($year, $do) {
            self::hold($year, true);

            return $do();
        }));
    }

    /**
     * Copies every opened door from the customers to the ledger. Can run again; changes and deletes nothing on the
     * customers.
     *
     * @return array{doors: int, copied: int, problems: string[]} problems: what could not be read, or differs from a row already there
     */
    public static function copy(): array
    {
        $report = ['doors' => 0, 'copied' => 0, 'problems' => []];
        Property::where('model_type', (new User)->getMorphClass())->where('key', 'like', ChristmasCalendar::OPENED_KEY . '%')->chunkById(200, function ($properties) use (&$report) {
            foreach ($properties as $property) {
                $year = substr((string) $property->key, strlen(ChristmasCalendar::OPENED_KEY));
                if (preg_match('/^20\d\d$/D', $year) !== 1) {
                    continue; // the waiting discount
                }
                $where = 'customer ' . $property->model_id . ', ' . $year;
                $doors = json_decode((string) $property->value, true);
                if (!is_array($doors)) {
                    $report['problems'][] = $where . ': not readable';

                    continue;
                }
                $rows = [];
                foreach ($doors as $door => $record) {
                    if (!is_array($record) || (int) $door < 1 || (int) $door > 24 || !isset(Calendar::TYPES[$record['type'] ?? ''])) {
                        $report['problems'][] = $where . ', door ' . $door . ': not readable';

                        continue;
                    }
                    $rows[(int) $door] = self::row((int) $property->model_id, (int) $year, (int) $door, $record);
                }
                $report['doors'] += count($rows);
                $report['copied'] += DB::table('paywarr_calendar_openings')->insertOrIgnore(array_values($rows));
                $kept = DB::table('paywarr_calendar_openings')->where('user_id', $property->model_id)->where('year', (int) $year)->pluck('data', 'door');
                foreach ($rows as $door => $row) {
                    if (json_decode((string) $kept->get($door), true) != json_decode($row['data'], true)) {
                        $report['problems'][] = $where . ', door ' . $door . ': the ledger has something else';
                    }
                }
            }
        });

        return $report;
    }

    /** From now on doors open through the ledger. Refused while a door cannot be copied. */
    public static function switchOn(): array
    {
        if (!Schema::hasTable('paywarr_calendar_stock')) {
            ExtensionHelper::runMigrations('extensions/Others/PaywarrSeasons/migrations');
        }
        // Paymenter reports a migration that failed and carries on.
        if (!Schema::hasTable('paywarr_calendar_stock')) {
            throw new RuntimeException(PaywarrSeasons::t('The tables could not be made. The error is in Paymenter\'s log.'));
        }
        $report = self::copy();
        if (self::on()) {
            return $report;
        }
        $year = (int) ChristmasCalendar::now()->format('Y');

        // Doors still open the old way under this lock: the second copy takes the last of them.
        return Cache::lock('seasons:calendar:publish-' . $year, 600)->block(30, function () use ($report) {
            $report = ['copied' => $report['copied'] + ($last = self::copy())['copied']] + $last;
            if ($report['problems'] === []) {
                // Doors opened while the ledger was off have taken their gifts too.
                foreach (DB::table('paywarr_calendar_stock')->distinct()->pluck('year') as $limited) {
                    DB::transaction(fn () => self::count((int) $limited, Draw::limits(self::setting(ChristmasCalendar::REAL_LIMITS_KEY . '-' . $limited))));
                }
                self::put(self::ON_KEY, ['since' => time()]);
            }

            return $report;
        });
    }

    /** Doors open the old way again. The ledger keeps its rows; switchOn() copies what was opened meanwhile. */
    public static function switchOff(): void
    {
        Property::where('model_type', 'paywarr-seasons')->where('model_id', 0)->where('key', self::ON_KEY)->delete();
    }

    private static function value(array $gift): int
    {
        return (int) round(Rewards::estimate($gift) * 100);
    }

    private static function row(int $user, int $year, int $door, array $record): array
    {
        return ['user_id' => $user, 'year' => $year, 'door' => $door, 'type' => (string) $record['type'], 'amount' => (int) ($record['amount'] ?? 0), 'rarity' => Calendar::rarity($record),
            'value' => self::value($record), 'data' => json_encode($record, JSON_THROW_ON_ERROR), 'opened_at' => (int) ($record['at'] ?? 0)];
    }

    /** Not caught, unlike the calendar's own reads: a database that fails must not look like "off" or "no limits". */
    private static function setting(string $key): ?array
    {
        $decoded = json_decode((string) Property::where('model_type', 'paywarr-seasons')->where('model_id', 0)->where('key', $key)->value('value'), true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function put(string $key, array $value): void
    {
        Property::updateOrCreate(['model_type' => 'paywarr-seasons', 'model_id' => 0, 'key' => $key], ['name' => 'Paywarr Seasons: ' . $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR)]);
    }
}
