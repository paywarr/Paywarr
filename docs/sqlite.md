# Writing to SQLite

SQLite lets one connection write at a time. The web server, the queue and the scheduler are separate connections.

**The fault.** SQLite gives a transaction the right to write at its first write, not when it begins. When a transaction
had read something, and another one was writing by then, SQLite refused it at once with "database is locked", without
waiting. Laravel's queue works like that for every job, and so do Paymenter's checkout and refunds.

**The fix.** `SqliteConnection` (in `extensions/Servers/Paywarr/Security`) begins every transaction with
`BEGIN IMMEDIATE`: it takes the right to write first, and waits up to a minute for it (PHP's default). Reading needs no
turn. `SecurityServiceProvider` turns it on before the first connection is made. MariaDB keeps its own way.

- Laravel's own setting for this, `transaction_mode`, does nothing before PHP 8.4, and Paymenter's image has PHP 8.3.
  When the image has 8.4, that setting can take the place of the class.
- A transaction that only reads now takes a turn too.
- A refund asks the payment provider inside Paymenter's transaction. Others wait to write until it has answered. Before,
  the refund could be paid out and then fail to be recorded.

`tests/access-control/integration/sqlite-lock.php` shows the fault without the class, in a real Paymenter.
