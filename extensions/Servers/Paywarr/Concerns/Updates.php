<?php

namespace Paymenter\Extensions\Servers\Wizarr\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Is there a newer Paywarr? Asks GitHub for the version on main and the
 * changelog, every 6 hours, for Paywarr → Updates. Paywarr Stats and Paywarr
 * Seasons are in the same repository and update with it.
 * Part of Wizarr (Paywarr).
 */
trait Updates
{
    public const UPDATE_SOURCES = [
        'paywarr' => ['name' => 'Paywarr', 'repo' => 'paywarr/Paywarr', 'file' => 'extensions/Servers/Paywarr/Paywarr.php', 'folder' => '/opt/paywarr',
            'class' => \Paymenter\Extensions\Servers\Wizarr\Wizarr::class],
    ];

    /** The version in an extension's PHP file ("version: '1.2.3'"). */
    public static function versionIn(string $php): ?string
    {
        return preg_match("/version:\\s*'(\\d+\\.\\d+\\.\\d+(?:-beta\\.[1-9][0-9]*)?)'/", $php, $m) ? $m[1] : null;
    }

    /** Image metadata records the actual published build, independently of extension metadata. */
    public static function installedImageVersion(string $metadata, string $fallback): string
    {
        if (preg_match('/^paywarr=(v?\d+\.\d+\.\d+(?:-beta\.[1-9][0-9]*|-dev\.[0-9a-f]{12})?|dev(?:\.[0-9a-f]{40})?)\r?$/m', $metadata, $m)) {
            return ltrim($m[1], 'v');
        }

        return $fallback;
    }

    /** A Docker installation must have exactly one valid Paywarr version record.
     * Missing or ambiguous metadata is not evidence that the image is stable.
     * Null means a non-Docker installation, which uses extension metadata.
     *
     * @return array{version:string,channel:string}
     */
    public static function releaseIdentity(string $fallback, ?string $metadata): array
    {
        if ($metadata === null) {
            return ['version' => $fallback, 'channel' => self::updateChannel($fallback)];
        }

        preg_match_all('/^paywarr=(.*)\r?$/m', $metadata, $records);
        if (count($records[1]) !== 1) {
            return ['version' => $fallback, 'channel' => 'unknown'];
        }

        $version = self::installedImageVersion($metadata, '');
        if ($version === '') {
            return ['version' => $fallback, 'channel' => 'unknown'];
        }

        return ['version' => $version, 'channel' => self::updateChannel($version)];
    }

    public static function updateChannel(string $version): string
    {
        if (str_starts_with($version, 'dev') || str_contains($version, '-dev.')) {
            return 'dev';
        }

        return str_contains($version, '-beta.') ? 'beta' : 'stable';
    }

    /** The changelog's sections newer than $installed, as [version => markdown]. */
    public static function newerSections(string $changelog, string $installed): array
    {
        if (self::updateChannel($installed) === 'dev') {
            return [];
        }
        $sections = [];
        $parts = preg_split('/^## /m', $changelog);
        foreach (array_slice($parts, 1) as $part) {
            if (preg_match('/^(\d+\.\d+\.\d+(?:-beta\.[1-9][0-9]*)?)(?=\s|$)/', $part, $m)
                && (!str_contains($m[1], '-beta.') || str_contains($installed, '-beta.'))
                && version_compare($m[1], $installed, '>')) {
                $sections[$m[1]] = trim(preg_replace('/^[^\n]*\n/', '', $part, 1));
            }
        }

        return $sections;
    }

    /** What is installed and what is on GitHub: [key => [name, installed, latest, newer (sections), folder, error]]. */
    public static function updateStatus(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('paywarr:updates:v3');
        }

        return Cache::remember('paywarr:updates:v3', 6 * 3600, function () {
            $out = [];
            foreach (self::UPDATE_SOURCES as $key => $source) {
                if (!class_exists($source['class'])) {
                    continue;
                }
                try {
                    $installed = self::versionIn((string) file_get_contents((new \ReflectionClass($source['class']))->getFileName())) ?? '0.0.0';
                } catch (Throwable $e) {
                    continue;
                }
                $identity = self::releaseIdentity($installed, self::inDocker() ? (string) @file_get_contents('/app/paywarr-versions.txt') : null);
                $installed = $identity['version'];
                $channel = $identity['channel'];
                $row = ['channel' => $channel, 'name' => $source['name'], 'installed' => $installed, 'latest' => null, 'newer' => [], 'folder' => $source['folder'], 'repo' => $source['repo'], 'error' => ''];
                if ($channel !== 'stable') {
                    // GitHub main is not proof of a published dev or beta image.
                    $row['error'] = $channel === 'unknown'
                        ? 'Docker image version could not be verified. Check the installed image and configured channel before updating.'
                        : 'Check your configured Docker channel for updates. Published prerelease discovery is not available here.';
                    $out[$key] = $row;
                    continue;
                }
                try {
                    $raw = 'https://raw.githubusercontent.com/' . $source['repo'] . '/main/';
                    $php = Http::timeout(10)->get($raw . $source['file']);
                    $log = Http::timeout(10)->get($raw . 'CHANGELOG.md');
                    $row['latest'] = $php->successful() ? self::versionIn($php->body()) : null;
                    $row['newer'] = $log->successful() ? self::newerSections($log->body(), $installed) : [];
                    if ($row['latest'] === null) {
                        $row['error'] = 'GitHub answered ' . $php->status() . '.';
                    }
                } catch (Throwable $e) {
                    $row['error'] = 'GitHub could not be reached right now.';
                }
                $out[$key] = $row;
            }

            return $out;
        });
    }

    /** How many have a newer version (for the menu badge); a newer Paymenter only once Paywarr was checked with it. */
    public static function updatesWaiting(): int
    {
        try {
            $paymenter = self::paymenterStatus();
            $paymenterReady = $paymenter['latest'] !== null && version_compare($paymenter['latest'], $paymenter['installed'], '>') && $paymenter['state'] === 'release_approved';

            return count(array_filter(self::updateStatus(), fn ($r) => $r['latest'] && version_compare($r['latest'], $r['installed'], '>'))) + ($paymenterReady ? 1 : 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** Paywarr's Docker image (it writes this file). */
    public static function inDocker(): bool
    {
        return is_file('/app/paywarr-versions.txt');
    }

    /** Candidate evidence cannot grant release approval. A current failure takes precedence. */
    public static function paymenterCompatibilityState(?string $version, array $approved, array $record): string
    {
        if ($version === null || !preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
            return 'unknown';
        }
        if (in_array($version, (array) ($approved['broken'] ?? []), true)) {
            return 'blocked';
        }
        $valid = ($record['version'] ?? null) === 'v' . $version
            && is_string($record['revision'] ?? null) && preg_match('/^[0-9a-f]{40}$/D', $record['revision'])
            && is_string($record['run_id'] ?? null) && preg_match('/^\d+$/D', $record['run_id'])
            && is_string($record['checked_at'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $record['checked_at']);
        if ($valid && in_array($record['result'] ?? null, ['failure', 'cancelled', 'skipped'], true)) {
            return 'blocked';
        }
        if (in_array($version, (array) ($approved['tested'] ?? []), true)) {
            return 'release_approved';
        }

        return $valid && ($record['result'] ?? null) === 'success' ? 'candidate_passed' : 'unchecked';
    }

    /**
     * Paymenter itself: the installed and the newest release, and whether
     * Paywarr was checked with the newest (paymenter-compat.json on GitHub,
     * kept separately from daily candidate evidence). Every 6 hours.
     *
     * @return array{installed: string, latest: ?string, state: string, tested: list<string>, error: string, checked_at: string, run_id: string, evidence_error: string}
     */
    public static function paymenterStatus(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('paywarr:paymenter-update:v2');
        }

        return Cache::remember('paywarr:paymenter-update:v2', 6 * 3600, function () {
            $installed = ltrim((string) config('app.version'), 'v');
            if (self::inDocker() && preg_match('/^paymenter=v?(\d+\.\d+\.\d+)\r?$/m', (string) @file_get_contents('/app/paywarr-versions.txt'), $m)) {
                $installed = $m[1];
            }
            $row = ['installed' => $installed, 'latest' => null, 'state' => 'unknown', 'tested' => [], 'error' => '', 'checked_at' => '', 'run_id' => '', 'evidence_error' => ''];
            try {
                $release = Http::timeout(10)->withHeaders(['Accept' => 'application/vnd.github+json'])->get('https://api.github.com/repos/Paymenter/Paymenter/releases/latest');
                $tag = $release->successful() ? (string) ($release->json()['tag_name'] ?? '') : '';
                $row['latest'] = preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $m) ? $m[1] : null;
                $compat = Http::timeout(10)->get('https://raw.githubusercontent.com/' . self::UPDATE_SOURCES['paywarr']['repo'] . '/main/paymenter-compat.json');
                $data = $compat->successful() ? $compat->json() : null;
                if (is_array($data)) {
                    $row['tested'] = array_values(array_filter((array) ($data['tested'] ?? []), 'is_string'));
                    $record = [];
                    if ($row['latest'] !== null) {
                        try {
                            $evidence = Http::timeout(10)->get('https://raw.githubusercontent.com/' . self::UPDATE_SOURCES['paywarr']['repo'] . '/compatibility-status/paymenter-status.json');
                            $history = $evidence->successful() ? $evidence->json() : null;
                            $record = is_array($history) && is_array($history['versions']['v' . $row['latest']] ?? null)
                                ? $history['versions']['v' . $row['latest']] : [];
                            if ($record === []) {
                                $row['evidence_error'] = 'No candidate evidence recorded for this version.';
                            }
                        } catch (Throwable) {
                            $row['evidence_error'] = 'Candidate evidence could not be reached.';
                        }
                    }
                    $row['state'] = self::paymenterCompatibilityState($row['latest'], $data, $record);
                    if (is_string($record['checked_at'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $record['checked_at'])) {
                        $row['checked_at'] = $record['checked_at'];
                    }
                    if (is_string($record['run_id'] ?? null) && preg_match('/^\d+$/D', $record['run_id'])) {
                        $row['run_id'] = $record['run_id'];
                    }
                }
                if ($row['latest'] === null) {
                    $row['error'] = 'GitHub answered ' . $release->status() . '.';
                }
            } catch (Throwable $e) {
                $row['error'] = 'GitHub could not be reached right now.';
            }

            return $row;
        });
    }
}
