<?php
/* php tests/copy-database.php: the copy the image takes of a SQLite database before an upgrade (docker/copy-database.php). */
$dir = sys_get_temp_dir() . '/paywarr-copy-' . bin2hex(random_bytes(4));
mkdir($dir);
$file = "$dir/database.sqlite";
$copy = "$dir/database-before-upgrade.sqlite";
$run = function (string $of) {
    exec('php ' . escapeshellarg(__DIR__ . '/../docker/copy-database.php') . ' ' . escapeshellarg($of) . ' 2>&1', $out, $code);

    return [$code, implode("\n", $out)];
};
$same = function ($expected, $actual, string $what) {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL $what: " . json_encode([$expected, $actual]) . "\n");
        exit(1);
    }
};
$name = fn (string $of) => (new PDO("sqlite:$of"))->query('SELECT name FROM shop')->fetchColumn();

$db = new PDO("sqlite:$file");
$db->exec('PRAGMA journal_mode=WAL; CREATE TABLE migrations (id INTEGER PRIMARY KEY); CREATE TABLE shop (name TEXT); INSERT INTO migrations VALUES (1)');
$db->exec("INSERT INTO shop VALUES ('first')");

$same(0, $run($file)[0], 'a copy is made');
$same('first', $name($copy), 'also of what is only in the write-ahead log');
$same('0600', substr(sprintf('%o', fileperms($copy)), -4), 'only the owner reads it');

$db->exec("UPDATE shop SET name = 'later'");
$same(0, $run($file)[0], 'again, before anything was upgraded');
$same('later', $name($copy), 'an old copy is renewed');

$db->exec("INSERT INTO migrations VALUES (2); UPDATE shop SET name = 'halfway'");
$same(0, $run($file)[0], 'again, after an upgrade that stopped halfway');
$same('later', $name($copy), 'the copy from before the upgrade is kept');

file_put_contents($copy, 'not a database');
$same(0, $run($file)[0], 'a broken copy is no copy');
$same('halfway', $name($copy), 'it is made again');

$same(1, $run("$dir/none.sqlite")[0], 'no database: refused');
$same(false, is_file("$dir/none.sqlite"), 'and none is made');
file_put_contents("$dir/bad.sqlite", str_repeat('broken', 1000));
$same(1, $run("$dir/bad.sqlite")[0], 'a broken database: refused');
$same([], glob("$dir/bad-before*"), 'and nothing is left behind');

unset($db);
array_map('unlink', glob("$dir/*"));
rmdir($dir);
echo "The copy before an upgrade passed.\n";
