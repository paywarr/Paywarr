<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * What Prowlarr, Bazarr and Uptime Kuma say about themselves, for staff. Only read: nothing here changes a service.
 *
 * A line is [text, with], translated where it is shown, because an answer is kept for everybody. No address and no
 * setting of an indexer is ever taken along: they can hold keys.
 */
final class MediaTools
{
    public const TYPES = ['prowlarr' => 'Prowlarr', 'bazarr' => 'Bazarr', 'uptimekuma' => 'Uptime Kuma'];

    /** At most this many problems of one service; the rest are counted. */
    private const MANY = 20;

    /** @return array{version: string, notes: list<array{0: string, 1: array}>, problems: list<array{0: string, 1: array}>} */
    public static function read(string $type, string $url, string $key, int $timeout = 5): array
    {
        $answer = match ($type) {
            'prowlarr' => self::prowlarr(new ArrClient($url, $key, $timeout, 'v1')),
            'bazarr' => self::bazarr(rtrim($url, '/') . '/api/', $key, $timeout),
            default => self::uptimeKuma(rtrim($url, '/'), $key, $timeout),
        };
        if (($more = count($answer['problems']) - self::MANY) > 0) {
            $answer['problems'] = [...array_slice($answer['problems'], 0, self::MANY), ['And :count more.', ['count' => $more]]];
        }

        return $answer;
    }

    private static function prowlarr(ArrClient $client): array
    {
        $on = [];
        foreach ($client->list('indexer') as $indexer) {
            if (is_array($indexer) && !empty($indexer['enable'])) {
                $on[(int) ($indexer['id'] ?? 0)] = self::text($indexer['name'] ?? '');
            }
        }
        $problems = $on === [] ? [['No indexer is turned on.', []]] : [];
        $stopped = 0;
        foreach ($client->list('indexerstatus') as $status) {
            $until = strtotime((string) ($status['disabledTill'] ?? ''));
            if (isset($on[(int) ($status['indexerId'] ?? 0)]) && $until !== false && $until > time()) {
                $stopped++;
                $problems[] = [':name failed and is left alone until :time UTC.', ['name' => $on[(int) $status['indexerId']], 'time' => gmdate('Y-m-d H:i', $until)]];
            }
        }
        foreach ($client->list('health') as $row) {
            if (in_array($row['type'] ?? '', ['warning', 'error'], true)) {
                $problems[] = [self::text($row['message'] ?? ''), []];
            }
        }

        return ['version' => (string) ($client->status()['version'] ?? ''), 'notes' => $on === [] ? [] : [[':count of :total indexers can be used.', ['count' => count($on) - $stopped, 'total' => count($on)]]], 'problems' => $problems];
    }

    private static function bazarr(string $url, string $key, int $timeout): array
    {
        $ask = function (string $path) use ($url, $key, $timeout): array {
            $answer = self::ask('Bazarr', $url . $path, ['X-API-KEY' => $key, 'Accept' => 'application/json'], $timeout)->json();

            return is_array($answer) ? $answer : throw new RuntimeException('Bazarr returned an invalid response.');
        };
        $list = fn (string $path): array => is_array($rows = $ask($path)['data'] ?? null) ? array_filter($rows, 'is_array') : throw new RuntimeException('Bazarr returned an invalid response.');
        $version = $ask('system/status')['data']['bazarr_version'] ?? throw new RuntimeException('Bazarr returned an invalid response.');
        $missing = $ask('badges');
        $problems = [];
        $providers = $list('providers');
        foreach ($providers as $provider) {
            if (($provider['status'] ?? 'Good') !== 'Good') {
                $problems[] = [':name is not used now: :reason.', ['name' => self::text($provider['name'] ?? ''), 'reason' => self::text($provider['status'])]];
            }
        }
        if ($providers === []) {
            $problems[] = ['No subtitle provider is turned on.', []];
        }
        foreach ($list('system/health') as $row) {
            $problems[] = [':name: :reason', ['name' => self::text($row['object'] ?? ''), 'reason' => self::text($row['issue'] ?? '')]];
        }
        $counted = is_int($missing['episodes'] ?? null) && is_int($missing['movies'] ?? null);

        return ['version' => (string) $version, 'notes' => $counted ? [['Subtitles are missing for :episodes episodes and :movies movies.', ['episodes' => $missing['episodes'], 'movies' => $missing['movies']]]] : [], 'problems' => $problems];
    }

    /** Its numbers for Prometheus: the only thing an API key of Uptime Kuma opens. The user name is not looked at. */
    private static function uptimeKuma(string $url, string $key, int $timeout): array
    {
        try {
            $text = self::ask('Uptime Kuma', $url . '/metrics', ['Authorization' => 'Basic ' . base64_encode(':' . $key)], $timeout)->body();
        } catch (RuntimeException $e) {
            throw $e->getCode() === 404 ? new RuntimeException('Nothing is at /metrics. Check the address, and that the Prometheus API is on in the settings of Uptime Kuma.') : $e;
        }
        if (!str_contains($text, 'monitor_status')) {
            throw new RuntimeException('Another program answers at this address, not Uptime Kuma.');
        }
        $up = $all = 0;
        $problems = [];
        preg_match_all('/^monitor_status\{(.*)\} (\d+)\s*$/m', $text, $rows, PREG_SET_ORDER);
        foreach ($rows as [, $labels, $status]) {
            preg_match_all('/(\w+)="((?:\\\\.|[^"\\\\])*)"/', $labels, $found);
            $about = array_combine($found[1], $found[2]);
            // A group is up when what is in it is: only the monitors themselves count.
            if (($about['monitor_type'] ?? '') === 'group') {
                continue;
            }
            $all++;
            $up += $status === '1' ? 1 : 0;
            $name = ['name' => self::text(strtr($about['monitor_name'] ?? '', ['\\\\' => '\\', '\\"' => '"', '\\n' => ' ']))];
            match ($status) {
                '0' => array_unshift($problems, [':name is down.', $name]),
                '2' => $problems[] = [':name did not answer the last time and is tried again.', $name],
                default => null, // Up, or in maintenance that was planned.
            };
        }

        return ['version' => '', 'notes' => [$all === 0 ? ['It has no monitors yet.', []] : [':count of :total monitors are up.', ['count' => $up, 'total' => $all]]], 'problems' => $problems];
    }

    private static function ask(string $name, string $url, array $headers, int $timeout): \Illuminate\Http\Client\Response
    {
        try {
            $response = Http::withHeaders($headers)->timeout($timeout)->withoutRedirecting()->get($url);
        } catch (Throwable) {
            throw new RuntimeException("Could not reach $name.");
        }

        return $response->successful() ? $response : throw new RuntimeException("$name answered " . $response->status() . '.', $response->status());
    }

    private static function text(mixed $value): string
    {
        // A message can name an address with a key in it.
        return mb_substr((string) preg_replace('~\bhttps?://\S+~i', '…', trim(is_scalar($value) ? (string) $value : '')), 0, 300);
    }
}
