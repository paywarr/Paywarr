<?php

namespace Paymenter\Extensions\Servers\Paywarr\Security;

use Illuminate\Database\SQLiteConnection as Base;
use Throwable;

/**
 * A transaction on SQLite takes the right to write when it begins, and waits for its turn. SQLite's own way takes it at the
 * first write, and refuses at once ("database is locked") when the transaction has read and another one is writing by then:
 * the queue, the scheduler and a checkout do that to each other. Laravel's `transaction_mode` does this from PHP 8.4 only.
 */
class SqliteConnection extends Base
{
    protected function executeBeginTransactionStatement()
    {
        $pdo = $this->getPdo();
        // Before PHP 8.4, PDO only knows of a transaction it began itself: let it begin one, and put the other in its place.
        $pdo->beginTransaction();
        try {
            $pdo->exec('COMMIT; BEGIN IMMEDIATE TRANSACTION');
        } catch (Throwable $e) {
            $pdo->exec('BEGIN');
            $pdo->rollBack();
            throw $e;
        }
    }
}
