<?php

declare(strict_types=1);

/**
 * Exercise the discriminator change against the restored real installation.
 * No runtime cutover: never commit, and don't invoke extension discovery
 * while the persisted identity is temporarily canonical.
 */
function paywarrRehearseServerIdentityMigration(): void
{
    $db = \Illuminate\Support\Facades\DB::connection();
    $require = static function (bool $ok, string $message): void {
        if (!$ok) {
            throw new RuntimeException($message);
        }
    };
    $db->beginTransaction();

    try {
        $pdo = $db->getPdo();
        $server = (array) $db->table('extensions')->where('type', 'server')
            ->where('name', 'Upgrade fixture (not connected)')->sole();
        $product = $db->table('products')->where('slug', 'upgrade-monthly')->sole();
        $services = $db->table('services')->where('product_id', $product->id)->pluck('id');
        $require($product->server_id == $server['id'] && $services->count() === 1, 'Expected linked fixture.');

        // Include a soft-deleted server and a non-server using the same name.
        // Clone the known real schema without model events.
        $extra = $server;
        unset($extra['id']);
        $extra['name'] = 'Upgrade identity deleted fixture';
        $extra['deleted_at'] = now();
        $deleted = $db->table('extensions')->insertGetId($extra);
        $extra['name'] = 'Upgrade identity unrelated fixture';
        $extra['type'] = 'other';
        $extra['deleted_at'] = null;
        $unrelated = $db->table('extensions')->insertGetId($extra);

        $snapshot = static fn () => [
            'servers' => $db->table('extensions')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all(),
            'product' => $db->table('products')->where('id', $product->id)->sole(),
            'services' => $db->table('services')->whereIn('id', $services)->orderBy('id')->get()->all(),
            'settings' => $db->table('settings')->where('key', 'upgrade_identity_fixture')->orderBy('id')->get()->all(),
            'properties' => $db->table('properties')->whereIn('key', ['wizarr_users:1', 'wizarr_user_ids:1', 'wizarr_servers'])->orderBy('id')->get()->all(),
            'jobs' => $db->table('jobs')->where('queue', 'paywarr-identity-fixture')->get()->all(),
            'failed' => $db->table('failed_jobs')->where('queue', 'paywarr-identity-fixture')->get()->all(),
        ];
        $before = $snapshot();
        $require(count($before['settings']) === 1 && count($before['properties']) >= 3
            && count($before['jobs']) === 1 && count($before['failed']) === 1, 'Incomplete preservation fixture.');

        $expect = $before;
        $expectedCount = 0;
        foreach ($expect['servers'] as &$row) {
            if ($row['type'] === 'server' && $row['extension'] === 'Wizarr') {
                $row['extension'] = 'Paywarr';
                $expectedCount++;
            }
        }
        unset($row);
        $require($expectedCount >= 2, 'Expected active and soft-deleted legacy records.');

        $require(paywarrMigrateServerIdentity($pdo) === $expectedCount, 'Wrong migrated row count.');
        $require(paywarrMigrateServerIdentity($pdo) === 0, 'Migration is not idempotent.');
        $require(serialize($snapshot()) === serialize($expect), 'Migration changed data beyond the server discriminator.');
        $require($db->table('extensions')->where('id', $deleted)->value('extension') === 'Paywarr', 'Soft-deleted identity lost.');
        $require($db->table('extensions')->where('id', $unrelated)->value('extension') === 'Wizarr', 'Unrelated extension changed.');

        // A mixed identity or unexpected case must refuse without writing.
        foreach (['Wizarr', 'pAyWaRr'] as $conflict) {
            $db->table('extensions')->where('id', $server['id'])->update(['extension' => $conflict]);
            $mixed = $snapshot();
            $rejected = false;
            try {
                paywarrMigrateServerIdentity($pdo);
            } catch (RuntimeException $error) {
                $rejected = str_contains($error->getMessage(), $conflict === 'Wizarr' ? 'Mixed' : 'Unexpected');
            }
            $require($rejected && serialize($snapshot()) === serialize($mixed), 'Conflict was not rejected before writes.');
            $db->table('extensions')->where('id', $server['id'])->update(['extension' => 'Paywarr']);
        }
    } finally {
        $db->rollBack();
    }

    $require($db->table('extensions')->where('id', $server['id'])->value('extension') === 'Wizarr'
        && !$db->table('extensions')->whereIn('id', [$deleted, $unrelated])->exists(), 'Rehearsal rollback failed.');
    echo 'identity-discriminator-rehearsal-passed';
}
