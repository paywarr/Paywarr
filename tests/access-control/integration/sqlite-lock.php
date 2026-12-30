<?php

// A transaction that reads first and then writes, while another connection writes in between: what the queue, the
// scheduler and a checkout do to each other. On SQLite the first one failed at once with "database is locked".
use Illuminate\Support\Facades\DB;

(static function (): void {
    $check = static function (bool $ok, string $what): void {
        $ok || throw new RuntimeException("SQLite lock: $what");
        echo "ok $what\n";
    };
    if (DB::connection()->getDriverName() !== 'sqlite') {
        echo "SQLITE-LOCK-INTEGRATION-OK\n";

        return;
    }
    config(['database.connections.it_lock' => config('database.connections.' . config('database.default'))]);
    $other = DB::connection('it_lock');
    $other->getPdo()->exec('PRAGMA busy_timeout = 300');
    $row = static fn ($connection) => $connection->table('settings')->where('key', 'it_sqlite_lock');
    DB::table('settings')->insert(['key' => 'it_sqlite_lock', 'value' => '0', 'type' => 'string', 'created_at' => now(), 'updated_at' => now()]);
    $caught = static function (callable $do): string {
        try {
            $do();

            return '';
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    };
    $blocked = '';
    try {
        $failed = $caught(function () use ($row, $other, $caught, &$blocked): void {
            DB::transaction(function () use ($row, $other, $caught, &$blocked): void {
                $value = (int) $row(DB::connection())->value('value');
                $blocked = $caught(fn () => $other->transaction(fn () => $row($other)->update(['value' => '10'])));
                $row(DB::connection())->update(['value' => (string) ($value + 1)]);
            });
        });
        $check($failed === '', 'a transaction that has read can still write' . ($failed === '' ? '' : ': ' . substr($failed, 0, 90)));
        $check(str_contains($blocked, 'database is locked'), 'the other one waits, and gives up only when its own time is out');
        $check($row(DB::connection())->value('value') === '1', 'nothing is written from an old reading');

        // The connection that gave up is as good as new.
        $check($other->transactionLevel() === 0 && !$other->getPdo()->inTransaction(), 'no transaction is left open after giving up');
        $other->transaction(fn () => $row($other)->update(['value' => '2']));
        $check($row(DB::connection())->value('value') === '2', 'it writes when its turn comes');
        $check($caught(fn () => $other->transaction(function () use ($other, $row): void {
            $row($other)->update(['value' => '3']);
            $caughtInside = false;
            try {
                $other->transaction(function () use ($other, $row): void {
                    $row($other)->update(['value' => '4']);
                    throw new RuntimeException('inner');
                });
            } catch (RuntimeException) {
                $caughtInside = $row($other)->value('value') === '3';
            }
            throw new RuntimeException($caughtInside ? 'outer' : 'the inner change stayed');
        })) === 'outer', 'a transaction in a transaction is undone alone');
        $check($row(DB::connection())->value('value') === '2', 'an undone transaction leaves nothing');
    } finally {
        DB::disconnect('it_lock');
        DB::purge('it_lock');
        $row(DB::connection())->delete();
    }
    echo "SQLITE-LOCK-INTEGRATION-OK\n";
})();
