<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        require_once base_path('bootstrap/paywarr-server-identity-migrate.php');
        DB::transaction(function (): void {
            $db = DB::connection()->getPdo();
            // The migration helper validates all spellings and rejects mixed
            // identities. For the one existing installation, require the
            // operator's explicit backup / stopped-writers confirmation.
            $hasLegacy = DB::table('extensions')->where('type', 'server')
                ->whereRaw('LOWER(extension) = ?', ['wizarr'])->exists();
            if ($hasLegacy && getenv('PAYWARR_SERVER_IDENTITY_CUTOVER') !== '1') {
                throw new RuntimeException('Legacy Paywarr server records require a verified backup, stopped writers and PAYWARR_SERVER_IDENTITY_CUTOVER=1.');
            }
            paywarrMigrateServerIdentity($db);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the verified pre-cutover database and matching old image; a destructive reverse identity migration is not supported.');
    }
};
