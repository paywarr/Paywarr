<?php
/*
 * php copy-database.php /app/var/database.sqlite
 *
 * Before an upgrade that has no way back: a copy of the SQLite database beside it, checked before it counts.
 * One copy, never one for each restart: when an upgrade stopped halfway, the copy from before it is kept.
 */
$source = $argv[1] ?? '';
$copy = preg_replace('/\.sqlite$/', '', $source) . '-before-upgrade.sqlite';
$part = $copy . '.part';
umask(0077);

$open = function (string $file): PDO {
    if (! is_file($file)) {
        throw new RuntimeException("$file does not exist");
    }

    return new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 30]);
};
$steps = fn (PDO $db) => (int) $db->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
$sound = fn (PDO $db) => $db->query('PRAGMA integrity_check')->fetchColumn() === 'ok';

try {
    $db = $open($source);
    if (is_file($copy)) {
        try {
            $earlier = $open($copy);
            $keep = $sound($earlier) && $steps($earlier) < $steps($db);
        } catch (PDOException) {
            $keep = false;
        }
        unset($earlier);
        if ($keep) {
            echo "Paywarr: the copy from before the upgrade is kept: $copy\n";
            exit(0);
        }
    }
    if (is_file($part) && ! unlink($part)) {
        throw new RuntimeException("$part is in the way");
    }
    $db->exec('VACUUM INTO ' . $db->quote($part));
    $new = $open($part);
    if (! $sound($new) || $steps($new) !== $steps($db)) {
        throw new RuntimeException('the copy is not complete');
    }
    unset($new);
    if (! rename($part, $copy)) {
        throw new RuntimeException("$copy cannot be written");
    }
    echo "Paywarr: the database was copied before the upgrade: $copy\n";
} catch (Throwable $e) {
    @unlink($part);
    fwrite(STDERR, 'Paywarr: the database could not be copied: ' . $e->getMessage() . "\n");
    exit(1);
}
