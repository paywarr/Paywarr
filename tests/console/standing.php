<?php

// The one list of how the shop is doing (Admin\Standing), against the real database: each state for each source,
// and that every place reads the same.
use App\Models\FailedJob;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Waiting;
use Paymenter\Extensions\Others\PaywarrConsole\Board;
use Paymenter\Extensions\Others\PaywarrConsole\Directory;
use Paymenter\Extensions\Others\PaywarrConsole\Queue;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

$check = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
$fresh = function (): void {
    Standing::forget();
    request()->attributes->remove('paywarr.console.queue');
};
$state = function (string $id) use ($fresh): string {
    $fresh();

    return Standing::find($id)['state'] ?? 'none';
};
$answers = fn (int $id, bool $ok, int $ago) => Cache::put('paywarr:admin:inventory:answers', [$id => ['ok' => $ok, 'text' => $ok ? 'It answers.' : 'Refused.', 'at' => time() - $ago]], 3600);
$run = fn (int $ago, int $failed) => Cache::put('paywarr:retry-pending:summary', ['started_at' => time() - $ago - 1, 'finished_at' => time() - $ago, 'retried' => 1, 'failed' => $failed], 3600);
$found = fn (array $rows, int $ago = 0, bool $silent = false) => Cache::put('paywarr:standing:found', ['at' => time() - $ago, 'found' => $rows, 'silent' => $silent, 'servers' => 1], 3600);

Auth::login(User::whereRelation('role', 'permissions', 'like', '%"*"%')->firstOrFail());
DB::beginTransaction();
try {
    $server = Server::where('extension', 'Paywarr')->firstOrFail();
    $id = "server:$server->id";
    Paywarr::storePut('connection-health', []);
    Cache::flush();

    // A server whose extension was removed: unknown, and the menu of every page still opens.
    $gone = Server::forceCreate(['name' => 'Gone', 'extension' => 'NotInstalledAnyMore', 'type' => 'server', 'enabled' => true]);
    $check($state("server:$gone->id") === 'unknown' && Standing::down() === 0 && Directory::all() !== [], 'a server without its extension takes nothing down');
    $gone->delete();

    // Nobody has asked: not good, not down, not in the menu.
    foreach ([$id, 'run', 'retries', 'part:products'] as $row) {
        $check($state($row) === 'unknown', "$row is unknown before anything was asked");
    }
    $check(Standing::down() === 0, 'unknown is not down');
    $check(!in_array($server->name, array_column(Queue::items(), 'title'), true), 'unknown waits for nobody');

    // A media server: good, down, and too old for either.
    $answers($server->id, true, 60);
    $check($state($id) === 'good', 'a fresh answer');
    $answers($server->id, false, 60);
    $check($state($id) === 'error' && Standing::down() === 1, 'a server that does not answer');
    $answers($server->id, true, Standing::OLD + 60);
    $check($state($id) === 'unknown', 'an old good answer is unknown');
    $answers($server->id, false, Standing::OLD + 60);
    $check($state($id) === 'unknown' && Standing::down() === 0, 'an old bad answer is unknown too');
    $answers($server->id, false, 600);
    Connections::remember($id, ['ok' => true, 'text' => 'It answers.', 'with' => []]);
    $check($state($id) === 'good', 'a newer test wins over the hourly look');
    PaywarrInventory::forget();

    // A test that failed to run, and one that does not exist, say nothing.
    Connections::remember($id, ['ok' => false, 'unsure' => true, 'text' => 'The test could not finish.', 'with' => []]);
    $check($state($id) === 'unknown', 'a test that could not finish');
    $untested = array_key_first(array_filter(Connections::types(), fn ($type) => $type['test'] === null));
    $check($untested === null || !empty(Connections::test($untested, [])['unsure']), 'without a test nothing is known');

    // The hourly run.
    $run(60, 0);
    $check($state('run') === 'good' && $state('retries') === 'good', 'a run without failures');
    $run(60, 2);
    $check($state('run') === 'good' && $state('retries') === 'error', 'subscriptions that could not be stopped');
    $run(Standing::OLD + 60, 0);
    $check($state('run') === 'error' && $state('retries') === 'unknown', 'a stopped run is a fault, and what it counted is unknown');
    $run(60, 0);

    // Failed jobs.
    FailedJob::query()->delete();
    $check($state('jobs') === 'good', 'no failed jobs');
    DB::table('failed_jobs')->insert(['uuid' => 'standing', 'connection' => 'x', 'queue' => 'x', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
    $check($state('jobs') === 'error', 'a failed job');

    // What was found in the setup: every level, too old, and a server that is silent.
    $row = fn (string $level) => ['level' => $level, 'what' => 'Something', 'detail' => 'About it.', 'where' => '', 'part' => 'products'];
    foreach (['error' => 'error', 'warning' => 'look', 'unknown' => 'unknown'] as $level => $is) {
        $found([$row($level)]);
        $check($state('found:products:0') === $is && $state('part:products') === 'none' && $state('part:mail') === 'good', "a finding: $level");
    }
    $found([], 0, true);
    $check($state('part:products') === 'unknown' && $state('part:mail') === 'good', 'products cannot be compared with a silent server');
    $found([$row('error')], Standing::OLD + 60);
    $check($state('found:products:0') === 'none' && $state('part:products') === 'unknown', 'an old look is unknown');

    // Every finding of the setup has a part Standing knows.
    // The note about the new design is only for a shop that still has it.
    App\Models\Setting::updateOrCreate(['key' => 'paywarr_retired_theme', 'settingable_type' => null], ['value' => json_encode(['from' => 'paywarr', 'at' => time()]), 'type' => 'string']);
    $theme = config('settings.theme');
    $noted = function (string $design): bool {
        config(['settings.theme' => $design]);

        return str_contains(json_encode((new Paywarr([]))->adminHealth([], [], [], [])), 'The shop has a new design');
    };
    $check($noted('paywarr-default') && !$noted('paywarr-crimson'), 'the note about the new design');
    config(['settings.theme' => $theme]);
    $all = (new Paywarr([]))->adminHealth([], Server::where('extension', 'Paywarr')->with('settings')->get(), [], []);
    Product::whereNotNull('server_id')->update(['server_id' => $server->id]);
    $parts = array_keys((new ReflectionClassConstant(Standing::class, 'PARTS'))->getValue());
    $check(array_diff(array_column($all, 'part'), $parts) === [], 'every finding has a place');
    Standing::look();
    $check(Standing::find('part:accounts') !== null || Standing::find('found:accounts:0') !== null, 'the look is kept');

    // The same everywhere: Needs action, the dashboard and the Integration Center.
    $found([]);
    $answers($server->id, false, 60);
    Paywarr::storePut('connection-health', []);
    $fresh();
    $bad = array_filter(Standing::rows(), fn ($row) => in_array($row['state'], ['error', 'look'], true));
    $check(count(array_filter(Queue::items(), fn ($item) => in_array($item['order'], [1, 8], true))) === count($bad), 'Needs action has every row that is wrong');
    $check(Standing::areas()['media']['state'] === 'error' && Board::data('state', 30)['areas'] == Standing::areas(), 'the dashboard says the same');
    $items = array_column(Directory::all(), null, 'id');
    $check($items[$id]['standing'] === Standing::find($id) && Directory::needsLook($items[$id]), 'and so does the Integration Center');

    // More than fits: the number is right, and the rest has a line of its own.
    $one = Invoice::where('status', 'pending')->where('due_at', '<', now())->firstOrFail();
    $before = Invoice::where('status', 'pending')->where('due_at', '<', now())->count();
    Invoice::withoutEvents(function () use ($one) {
        for ($i = 0; $i < 30; $i++) {
            Invoice::create(['user_id' => $one->user_id, 'currency_code' => $one->currency_code, 'status' => 'pending', 'due_at' => now()->subDay()]);
        }
    });
    $fresh();
    $late = array_filter(Queue::items(), fn ($item) => $item['order'] === 6);
    $check(count($late) === 26 && array_sum(array_column($late, 'n')) === $before + 30, 'every late invoice is counted');
    $check(Waiting::getNavigationBadge() === (string) Queue::count(), 'the menu has the same number');
    $check(count(Board::data('queue', 30)['queue']) === 5 && Board::data('queue', 30)['waiting'] === Queue::count(), 'the dashboard shows five and says how many');

    // A person sees only what belongs to their pages.
    Auth::login(User::where('email', 'desk@example.com')->firstOrFail());
    $fresh();
    $check(Standing::rows() === [], 'the ticket desk sees no servers, payments or jobs');
} finally {
    DB::rollBack();
    Cache::flush();
}
echo 'standing-agrees';
