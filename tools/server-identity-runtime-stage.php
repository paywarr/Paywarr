<?php

declare(strict_types=1);

/**
 * Disposable candidate rehearsal only. No database or live container mounts,
 * no production startup hook. Transform the real server source in a fresh
 * networkless container to exercise canonical native discovery and old jobs.
 */
if (getenv('PAYWARR_IDENTITY_STAGE_FIXTURE') !== '1' || ($argc ?? 0) !== 2) {
    throw new RuntimeException('Identity staging is only for the isolated upgrade fixture.');
}

$appPath = '/app';
$legacyPath = $appPath . '/extensions/Servers/Wizarr';
$canonicalPath = $appPath . '/extensions/Servers/Paywarr';
$legacy = 'Paymenter\\Extensions\\Servers\\Wizarr';
$canonical = 'Paymenter\\Extensions\\Servers\\Paywarr';

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$check(is_file($legacyPath . '/Wizarr.php') && !file_exists($canonicalPath), 'Expected unstaged candidate layout.');

$payload = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$oldJob = $legacy . '\\Jobs\\QueueHeartbeat';
$newJob = $canonical . '\\Jobs\\QueueHeartbeat';
$oldRoot = $legacy . '\\Wizarr';
$newRoot = $canonical . '\\Paywarr';
$command = $payload['data']['command'] ?? null;
$check(($payload['data']['commandName'] ?? null) === $oldJob && is_string($command), 'Expected the synthetic legacy heartbeat payload.');

// Docker overlay filesystems may reject renaming a lower-layer directory
// with EXDEV. Copy the complete fixture tree instead, then remove the old
// tree in this disposable container only. Keep the old path actually absent:
// stale Composer classmap entries must not rediscover Wizarr.
$check(mkdir($canonicalPath, 0755), 'Could not create canonical extension path.');
$sourceFiles = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($legacyPath, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST,
);
foreach ($sourceFiles as $entry) {
    $relative = substr($entry->getPathname(), strlen($legacyPath) + 1);
    $target = $canonicalPath . '/' . ($relative === 'Wizarr.php' ? 'Paywarr.php' : $relative);
    $check(!$entry->isLink(), 'Unexpected symlink in staged extension.');
    if ($entry->isDir()) {
        $check(mkdir($target, 0755), 'Could not create staged extension directory.');
    } else {
        $check($entry->isFile() && copy($entry->getPathname(), $target), 'Could not copy staged extension file.');
    }
}
$check(is_file($canonicalPath . '/Paywarr.php'), 'Canonical root file was not copied.');
$oldFiles = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($legacyPath, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST,
);
foreach ($oldFiles as $entry) {
    $check($entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()),
        'Could not remove a staged legacy fixture entry.');
}
$check(rmdir($legacyPath) && !file_exists($legacyPath), 'Legacy fixture path still exists.');

// Rewrite PHP namespace references and the exact ROOT class; never rewrite
// property keys, database discriminator strings, route names, provider names
// or other classes such as WizarrException. This is a staged source rehearsal,
// not a production upgrade mechanism or a global persisted-value replacement.
$rewrite = static function (string $source) use ($legacy, $canonical): string {
    foreach (['\\', '\\\\'] as $separator) {
        $old = str_replace('\\', $separator, $legacy);
        $new = str_replace('\\', $separator, $canonical);
        $root = $old . $separator . 'Wizarr';
        $source = preg_replace_callback(
            '~' . preg_quote($root, '~') . '(?![A-Za-z0-9_])~',
            static fn () => $new . $separator . 'Paywarr',
            $source,
        );
        $source = preg_replace_callback(
            '~' . preg_quote($old, '~') . '(?![A-Za-z0-9_])~',
            static fn () => $new,
            $source,
        );
    }

    $tokens = token_get_all($source);
    return implode('', array_map(
        static fn ($token) => is_array($token)
            ? ($token[0] === T_STRING && $token[1] === 'Wizarr' ? 'Paywarr' : $token[1])
            : $token,
        $tokens,
    ));
};

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($canonicalPath, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $path = $file->getPathname();
    $source = file_get_contents($path);
    $check($source !== false, 'Could not read staged PHP source.');
    $rewritten = $rewrite($source);
    $check(file_put_contents($path, $rewritten) !== false, 'Could not write staged PHP source.');
}

// Use the candidate's real Composer and Paymenter helper, not a fake discovery
// implementation. Do not boot the application's DB-dependent providers yet.
require $appPath . '/vendor/autoload.php';
$app = require $appPath . '/bootstrap/app.php';

$check(class_exists($newRoot) && class_exists($newJob), 'Canonical classes did not autoload.');
$check(!class_exists($oldRoot, false) && !class_exists($oldJob, false), 'Legacy class was loaded independently.');
$check(class_alias($newRoot, $oldRoot) && class_alias($newJob, $oldJob), 'Could not register explicit legacy aliases.');

$extensions = array_values(array_filter(
    \App\Helpers\ExtensionHelper::getExtensions('server'),
    static fn (array $extension): bool => in_array($extension['name'], ['Wizarr', 'Paywarr'], true)
        || ($extension['meta']->name ?? null) === 'Paywarr',
));
$check(count($extensions) === 1 && $extensions[0]['name'] === 'Paywarr'
    && ($extensions[0]['meta']->name ?? null) === 'Paywarr', 'Native discovery did not expose exactly one canonical server.');
$instance = \App\Helpers\ExtensionHelper::getExtension('server', 'Paywarr', ['fixture' => 'canonical']);
$legacyInstance = \App\Helpers\ExtensionHelper::getExtension('server', 'Wizarr', ['fixture' => 'legacy']);
$check(get_class($instance) === $newRoot && get_class($legacyInstance) === $newRoot,
    'Native lookup did not resolve both names to the same canonical class.');
$check((new ReflectionClass($instance))->getFileName() === $canonicalPath . '/Paywarr.php', 'Root class has the wrong runtime path.');

// Deserialize only the job generated by our own upgrade fixture. Execute its
// real handle() against an isolated in-memory cache, not a DB or live worker.
$job = unserialize($command, ['allowed_classes' => [$oldJob, $newJob]]);
$check(is_object($job) && get_class($job) === $newJob, 'Legacy heartbeat could not rehydrate to the canonical class.');
$cache = new \Illuminate\Cache\Repository(new \Illuminate\Cache\ArrayStore());
$app->instance('cache', $cache);
\Illuminate\Support\Facades\Facade::setFacadeApplication($app);
\Illuminate\Support\Facades\Facade::clearResolvedInstance('cache');
$before = time();
$job->handle();
$check((int) $cache->get('paywarr:queue:ran') >= $before, 'Rehydrated canonical heartbeat did not run.');
$check(str_contains(serialize(new $newJob), $newJob), 'New heartbeat does not serialize with canonical identity.');
echo "canonical-runtime-stage-passed\n";
