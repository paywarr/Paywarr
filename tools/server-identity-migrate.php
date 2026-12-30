<?php

declare(strict_types=1);

/**
 * Change only the persisted server discriminator, inside a caller-owned
 * transaction. The caller must stop all writers/workers and stage the
 * canonical runtime before committing on a real installation.
 *
 * Used by the explicit guarded canonical startup migration and isolated rehearsal.
 */
function paywarrMigrateServerIdentity(PDO $db): int
{
    if (!$db->inTransaction()) {
        throw new LogicException('Server identity migration requires a transaction.');
    }

    $rows = $db->query("SELECT id, extension FROM extensions WHERE type = 'server' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $legacy = [];
    $canonical = false;

    // Inspect even soft-deleted records, using exact case independent of the
    // database collation. Never silently normalize unexpected spellings.
    foreach ($rows as $row) {
        $name = $row['extension'];
        if ($name === 'Wizarr') {
            $legacy[] = $row['id'];
        } elseif ($name === 'Paywarr') {
            $canonical = true;
        } elseif (in_array(strtolower((string) $name), ['wizarr', 'paywarr'], true)) {
            throw new RuntimeException('Unexpected server identity spelling; inspect before migration.');
        }
    }

    if ($canonical && $legacy !== []) {
        throw new RuntimeException('Mixed legacy and canonical server identities; inspect before migration.');
    }

    $update = $db->prepare("UPDATE extensions SET extension = 'Paywarr' WHERE id = ? AND type = 'server' AND extension = 'Wizarr'");
    foreach ($legacy as $id) {
        $update->execute([$id]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Server identity changed during migration; roll back.');
        }
    }

    return count($legacy);
}
