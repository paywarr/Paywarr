<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use LogicException;

final class InvoiceReservation
{
    /** Acquire the shared invoice reservation lock inside the caller's short transaction. */
    public static function lock(int $invoiceId, ?int $actorId = null): Invoice
    {
        if (DB::connection()->transactionLevel() < 1) {
            throw new LogicException('Invoice reservation requires a transaction');
        }

        // SQLite ignores SELECT FOR UPDATE. Acquire its writer lock before the
        // first transactional read, avoiding a shared-read-to-write upgrade
        // deadlock between competing checkouts. No invoice values are changed.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('invoices')->where('id', $invoiceId)
                ->when($actorId !== null, fn ($query) => $query->where('user_id', $actorId))
                ->update(['status' => DB::raw('status')]);
        }

        return Invoice::query()->whereKey($invoiceId)
            ->when($actorId !== null, fn ($query) => $query->where('user_id', $actorId))
            ->lockForUpdate()->firstOrFail();
    }
}
