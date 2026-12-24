<?php

// The calendar's ledger in a real Paymenter, one step (IT_DO) at a time; ledger.sh runs them. Doors open in next
// year's December, so a publish may still change the ones nobody opened. Prints JSON last.
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Others\PaywarrSeasons\CalendarRefused;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;
use Paymenter\Extensions\Others\PaywarrSeasons\Ledger;
use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;

$year = (int) ChristmasCalendar::now()->format('Y') + 1;
$people = fn () => User::where('email', 'like', 'ledger-%@example.com')->orderBy('id')->pluck('id')->all();
$mine = fn () => array_values(array_filter($people(), fn ($i) => $i % (int) (getenv('IT_OF') ?: 1) === (int) getenv('IT_PART'), ARRAY_FILTER_USE_KEY));
$eve = new DateTimeImmutable($year . '-12-24 12:00', PaywarrSeasons::zone());
$open = function (int $user, int $door) use ($eve): string {
    try {
        ChristmasCalendar::open(User::findOrFail($user), $door, $eve);

        return 'opened';
    } catch (CalendarRefused $e) {
        return 'refused:' . $e->reason;
    } catch (Throwable $e) {
        return 'error:' . class_basename($e) . ' ' . substr($e->getMessage(), 0, 120);
    }
};
$rows = fn () => DB::table('paywarr_calendar_openings')->where('year', $year);
$stock = fn () => DB::table('paywarr_calendar_stock')->where('year', $year)->pluck('left', 'gift')->all();
$opened = fn () => Property::where('key', ChristmasCalendar::OPENED_KEY . $year)->orderBy('model_id')->pluck('value', 'model_id')->all();
// Everything an opening may touch.
$all = fn () => hash('sha256', json_encode([$opened(), Property::where('key', ChristmasCalendar::DISCOUNT_KEY)->orderBy('id')->pluck('value')->all(), Coupon::count(),
    Service::orderBy('id')->toBase()->get(['id', 'expires_at'])->all(), $rows()->orderBy('id')->get()->all(), $stock()]));

$out = (function () use ($year, $people, $mine, $open, $rows, $stock, $opened, $all) {
    $door = (int) getenv('IT_DOOR');
    switch (getenv('IT_DO')) {
        case 'setup':
            $product = Product::whereHas('server', fn ($q) => $q->where('extension', 'Paywarr'))->whereHas('plans')->firstOrFail();
            for ($i = 1; $i <= (int) getenv('IT_PEOPLE'); $i++) {
                $user = User::create(['first_name' => 'Ledger', 'last_name' => (string) $i, 'email' => "ledger-$i@example.com", 'password' => 'not-a-login', 'email_verified_at' => now()]);
                Service::create(['user_id' => $user->id, 'product_id' => $product->id, 'plan_id' => $product->plans()->first()->id, 'status' => 'active', 'price' => 100, 'quantity' => 1, 'currency_code' => 'USD', 'expires_at' => now()->addDays(20)]);
            }
            ChristmasCalendar::saveRules(['everyone' => false, 'trial' => true, 'free' => true, 'catch_up' => true] + ChristmasCalendar::rules());
            ChristmasCalendar::copyPlan(null, $year);

            return ['people' => count($people()), 'may' => count(array_filter($people(), fn ($id) => ChristmasCalendar::mayOpen(User::find($id)))), 'on' => Ledger::on()];
        case 'plan': // IT_PLAN: day => door
            foreach (json_decode((string) getenv('IT_PLAN'), true, 9, JSON_THROW_ON_ERROR) as $day => $what) {
                ChristmasCalendar::saveDoor((int) $day, $what + ['text' => 'Door ' . $day], $year);
            }

            return true;
        case 'limits':
            Ledger::saveLimits($year, json_decode((string) getenv('IT_LIMITS'), true, 9, JSON_THROW_ON_ERROR));

            return Ledger::left($year);
        case 'open': // IT_DOOR for each of this worker's customers, or IT_TIMES times for the first
            if ((float) getenv('IT_AT') > 0) {
                time_sleep_until((float) getenv('IT_AT'));
            }
            $begin = microtime(true);
            $doors = array_map(intval(...), explode(',', (string) getenv('IT_DOOR')));
            $did = [];
            foreach (getenv('IT_TIMES') ? array_fill(0, (int) getenv('IT_TIMES'), $people()[0]) : $mine() as $user) {
                if (count($doors) > 1) {
                    shuffle($doors);
                }
                foreach ($doors as $one) {
                    $one = $open($user, $one);
                    $did[$one] = ($did[$one] ?? 0) + 1;
                }
            }

            return ['did' => $did, 'from' => $begin, 'to' => microtime(true)];
        case 'publish': // drafts with new texts, published until IT_UNTIL
            time_sleep_until((float) getenv('IT_AT'));
            $done = ['published' => 0, 'errors' => []];
            while (microtime(true) < (float) getenv('IT_UNTIL')) {
                try {
                    ChristmasCalendar::copyIntoDraft($year, $year);
                    foreach (ChristmasCalendar::changeableDays($year) as $day) {
                        ChristmasCalendar::saveDraftDoor($year, $day, ['text' => 'Version ' . $done['published']] + ChristmasCalendar::draft($year)['doors'][$day]);
                    }
                    ChristmasCalendar::publishDraft($year);
                    $done['published']++;
                } catch (Throwable $e) {
                    $done['errors'][] = class_basename($e) . ' ' . substr($e->getMessage(), 0, 120);
                }
            }

            return $done;
        case 'copy':
            $before = $opened();
            $report = Ledger::copy();

            return $report + ['customers_untouched' => $before === $opened(), 'rows' => $rows()->count()];
        case 'switch':
            return Ledger::switchOn() + ['on' => Ledger::on()];
        case 'tables':
            return Schema::hasTable('paywarr_calendar_openings');
        case 'off':
            Ledger::switchOff();

            return ['on' => Ledger::on()];
        case 'break': // one customer's record cannot be read; IT_MEND puts it back
            $property = Property::where('key', ChristmasCalendar::OPENED_KEY . $year)->orderBy('id')->firstOrFail();
            $property->update(['value' => getenv('IT_MEND') ?: substr((string) $property->value, 0, -3)]);

            return $property->getOriginal('value') === $property->value;
        case 'first':
            return ['value' => Property::where('key', ChristmasCalendar::OPENED_KEY . $year)->orderBy('id')->firstOrFail()->value];
        case 'fail': // after every write of an opening in turn: nothing may be left
            $user = $people()[0];
            $before = $all();
            $GLOBALS['ledger_fail'] = [0, 0];
            DB::listen(function ($query) {
                if ($GLOBALS['ledger_fail'][0] > 0 && preg_match('/^(insert|update|delete)/i', $query->sql) && ++$GLOBALS['ledger_fail'][1] === $GLOBALS['ledger_fail'][0]) {
                    throw new RuntimeException('Failing on purpose after: ' . $query->sql);
                }
            });
            $left = [];
            for ($nth = 1; ; $nth++) {
                $GLOBALS['ledger_fail'] = [$nth, 0];
                $said = $open($user, $door);
                $GLOBALS['ledger_fail'] = [0, 0];
                if ($said === 'opened') {
                    return ['failed_after_writes' => $nth - 1, 'left_behind' => $left, 'then_opened' => $all() !== $before];
                }
                if (!str_contains($said, 'Failing on purpose') || $all() !== $before) {
                    $left[] = $said;
                }
                if ($nth > 60) {
                    return ['never opened' => $said];
                }
            }
        case 'check': // the ledger against the customers, the stock and the published plan
            $wrong = [];
            $texts = array_column(ChristmasCalendar::plan($year), 'text');
            $count = 0;
            foreach ($opened() as $user => $value) {
                $kept = $rows()->where('user_id', $user)->pluck('data', 'door')->map(fn ($data) => json_decode($data, true))->all();
                $doors = json_decode((string) $value, true);
                $count += count($doors);
                ksort($kept);
                if ($kept != $doors) {
                    $wrong[] = "customer $user differs";
                }
                if (getenv('IT_TEXTS')) {
                    foreach ($doors as $day => $record) {
                        if ($record['text'] !== $texts[$day - 1]) {
                            $wrong[] = "door $day: opened as '{$record['text']}', now '{$texts[$day - 1]}'";
                        }
                    }
                }
            }
            $door && $by = $rows()->where('door', $door)->get()->countBy(fn ($row) => $row->type . ':' . $row->amount . ($row->why ? ' ' . $row->why : ''))->sortKeys()->all();

            // The storm's limit of one per customer.
            $many = getenv('IT_TEXTS') ? $rows()->whereBetween('door', [11, 20])->where('type', 'days')->where('amount', 3)->groupBy('user_id')->havingRaw('count(*) > 1')->pluck('user_id')->map(fn ($id) => "customer $id has too many")->all() : [];

            return ['too_many' => $many, 'doors' => $count, 'rows' => $rows()->count(), 'wrong' => array_slice($wrong, 0, 5), 'stock' => $stock(), 'spent' => (int) $rows()->sum('value'), 'door' => $by ?? null,
                'days_given' => (int) round(Service::whereIn('user_id', $people())->get()->sum(fn ($s) => now()->startOfDay()->diffInDays($s->expires_at->copy()->startOfDay()) - 20))];
    }
    throw new RuntimeException('Which step?');
})();
echo json_encode($out, JSON_UNESCAPED_SLASHES), "\n";
