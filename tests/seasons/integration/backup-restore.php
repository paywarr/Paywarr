<?php

// Real Paymenter database (SQLite/MariaDB), disposable integration container.
use App\Models\Property;
use Paymenter\Extensions\Servers\Wizarr\Wizarr;

$first = 'it_backup_first';
$second = 'it_backup_second';
Wizarr::storePut($first, ['original']);
Wizarr::storePut($second, ['original']);
Property::saving(function (Property $row) use ($second) {
    if ($row->model_type === 'paywarr' && $row->key === $second) {
        throw new RuntimeException('integration restore write failure');
    }
});
try {
    $failed = false;
    try {
        Wizarr::restoreBackup(['paywarr' => '2.28.0', 'data' => [$first => ['changed'], $second => ['changed']]]);
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'integration restore write failure') {
            throw $e;
        }
        $failed = true;
    }
    if (!$failed || Wizarr::storeGet($first) !== ['original'] || Wizarr::storeGet($second) !== ['original']) {
        throw new RuntimeException('Restore was not atomic');
    }
} finally {
    Property::where('model_type', 'paywarr')->where('model_id', 0)->whereIn('key', [$first, $second])->delete();
}
echo "backup-rollback-ok\n";
