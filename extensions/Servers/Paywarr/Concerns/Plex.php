<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\Paywarr\PlexClient;
use RuntimeException;
use Throwable;

/**
 * Paywarr → Plex: compares the shares of the shop's Plex servers with the
 * customers: who has a share without paying, and which customers have no
 * share. Each is read with the connection its media server already has.
 * Part of Wizarr (Paywarr).
 */
trait Plex
{
    /** This Paymenter's own ID towards plex.tv (made once). */
    public static function plexClientId(): string
    {
        $id = self::storeGet('plex_client_id');
        if (!is_string($id) || $id === '') {
            $id = 'paywarr-' . bin2hex(random_bytes(16));
            self::storePut('plex_client_id', $id);
        }

        return $id;
    }

    /** @return array{plex_tv: string, clients: string} plex.tv's addresses (the tests use their own) */
    protected function plexUrls(): array
    {
        return ['plex_tv' => 'https://plex.tv', 'clients' => 'https://clients.plex.tv'];
    }

    /**
     * The Plex servers whose shares can be read: the shop's media servers, with the connection they already have, and last
     * the address and token of the audit's own from before ('own'), for a shop whose Plex is behind Wizarr and as a reserve.
     *
     * @return list<array{name: string, url: string, token: string, servers: list<int>, own: bool}>
     */
    public function plexSources(): array
    {
        $sources = [];
        foreach ($this->additionalServerRecords() as $server) {
            $settings = self::serverSettings($server);
            if (self::serverType($settings) !== 'plex') {
                continue;
            }
            $ext = new static($settings);
            [$url, $token] = [rtrim(trim((string) $ext->config('host')), '/'), trim((string) $ext->config('api_key'))];
            if ($url !== '' && $token !== '') {
                $sources[strtolower($url)] ??= ['name' => (string) $server->name, 'url' => $url, 'token' => $token, 'servers' => [], 'own' => false];
                $sources[strtolower($url)]['servers'][] = (int) $server->id;
            }
        }
        $sources = array_values($sources);
        [$url, $token] = [rtrim(trim((string) $this->config('plex_url')), '/'), (string) $this->config('plex_token')];
        if ($url !== '' && $token !== '') {
            $sources[] = ['name' => 'Plex', 'url' => $url, 'token' => $token, 'servers' => [], 'own' => true];
        }

        return $sources;
    }

    public function plexConfigured(): bool
    {
        return $this->plexSources() !== [];
    }

    public function plex(?string $url = null, ?string $token = null): PlexClient
    {
        $url ??= trim((string) $this->config('plex_url'));
        $token ??= (string) $this->config('plex_token');
        if ($url === '' || $token === '') {
            throw new RuntimeException('Plex is not set up yet: sign in with Plex, or enter the address and token.');
        }
        if (!preg_match('~^https?://[^\s/@]+(:\d+)?/?$~', $url)) {
            throw new RuntimeException('The Plex address must look like http://192.168.1.10:32400.');
        }
        $urls = $this->plexUrls();

        return new PlexClient($url, $token, self::plexClientId(), $urls['plex_tv'], $urls['clients']);
    }

    /** Tests the server and remembers its machine ID. @return array{name: string, version: string, machine: string, owner: string} */
    public function plexTest(?string $url = null, ?string $token = null): array
    {
        $info = $this->plex($url, $token)->test();
        self::storePut('plex_machines', [self::plexAt($url ?? (string) $this->config('plex_url')) => $info['machine']] + (array) self::storeGet('plex_machines', []));

        return $info;
    }

    private static function plexAt(string $url): string
    {
        return strtolower(rtrim(trim($url), '/'));
    }

    /** The shares of one server. Throws when its token is not the owner's: Plex then answers with an empty list, as if nobody had one. */
    private function plexSharesOf(array $source): array
    {
        $client = $this->plex($source['url'], $source['token']);
        $machine = (string) (((array) self::storeGet('plex_machines', []))[self::plexAt($source['url'])] ?? '') ?: $this->plexTest($source['url'], $source['token'])['machine'];
        $shares = $client->shares($machine);
        if ($shares === []) {
            // None, or another server on this address by now, or not the owner.
            $now = $this->plexTest($source['url'], $source['token'])['machine'];
            $shares = $now === $machine ? [] : $client->shares($now);
            $machine = $now;
            if ($shares === [] && !$client->owns($machine)) {
                throw new RuntimeException('The Plex token of "' . $source['name'] . '" is not from the account that owns the server, so its shares cannot be read. Connect the server again as its owner.');
            }
        }

        return ['machine' => $machine, 'shares' => $shares, 'client' => $client];
    }

    /**
     * Every server's shares, each by itself. The audit's own token is asked only for what the media servers' could not answer.
     *
     * @return array{read: array<string, array{machine: string, shares: list<array>, client: PlexClient, name: string, servers: list<int>}>, failed: array<string, string>, lost: list<int>}
     */
    public function plexShares(): array
    {
        $read = $failed = [];
        foreach ($this->plexSources() as $source) {
            $machines = (array) self::storeGet('plex_machines', []);
            $machine = $machines[self::plexAt($source['url'])] ?? null;
            if ($source['own'] && $machine !== null && isset($read[$machine])) {
                continue;
            }
            try {
                $one = $this->plexSharesOf($source);
            } catch (Throwable $e) {
                // The reserve not answering is only news when nothing else does.
                if (!$source['own'] || ($read === [] && $failed === [])) {
                    $failed[] = ['text' => $e->getMessage()] + $source;
                }

                continue;
            }
            if ($source['own']) {
                if (isset($read[$one['machine']])) {
                    continue;
                }
                foreach ($failed as $i => $lost) {
                    if (($machines[self::plexAt($lost['url'])] ?? null) === $one['machine'] || self::plexAt($lost['url']) === self::plexAt($source['url'])) {
                        $source = ['name' => $lost['name'], 'servers' => $lost['servers']] + $source;
                        unset($failed[$i]);
                    }
                }
            }
            $servers = array_merge($read[$one['machine']]['servers'] ?? [], $source['servers']);
            $read[$one['machine']] = $one + ['name' => $source['name'], 'servers' => $servers];
            $read[$one['machine']]['servers'] = $servers;
        }
        if ($read === [] && $failed !== []) {
            throw new RuntimeException(reset($failed)['text']);
        }

        return ['read' => $read, 'failed' => array_column($failed, 'text', 'name'), 'lost' => array_merge([], ...array_column($failed, 'servers'))];
    }

    /**
     * Plex's shares next to the Plex users of the media servers and their subscriptions.
     * Each row: who, the share (or none), the subscription (or none), and a
     * state: paying | not_paying | no_subscription | not_shared.
     *
     * @param  list<array>  $inventory  PaywarrInventory::get()
     * @return array{rows: list<array{key: string, username: string, email: string, share_id: ?string, owner: ?array, state: string, server: string}>, failed: array<string, string>}
     */
    public function plexSync(array $inventory): array
    {
        $plex = $this->plexShares();
        $known = array_merge($plex['lost'], ...array_column($plex['read'], 'servers'));
        $rows = [];
        foreach ($plex['read'] as $one) {
            // A share belongs to the users of its own server; without a media server (Plex behind Wizarr) to those of the rest.
            $mine = array_filter($inventory, fn (array $backend) => $one['servers'] !== []
                ? array_intersect(array_keys($backend['paymenter'] ?? []), $one['servers']) !== []
                : array_intersect(array_keys($backend['paymenter'] ?? []), $known) === []);
            array_push($rows, ...$this->plexRows($one['shares'], $mine, $one['name']));
        }
        $order = ['not_paying' => 0, 'no_subscription' => 1, 'not_shared' => 2, 'paying' => 3];
        usort($rows, fn ($a, $b) => [$order[$a['state']], mb_strtolower($a['username'])] <=> [$order[$b['state']], mb_strtolower($b['username'])]);

        return ['rows' => $rows, 'failed' => $plex['failed']];
    }

    private function plexRows(array $shares, array $inventory, string $name): array
    {
        $users = [];
        foreach ($inventory as $backend) {
            foreach ($backend['users'] ?? [] as $user) {
                if (($user['type'] ?? '') === 'plex') {
                    $users[] = $user + ['backend_key' => $backend['key']];
                }
            }
        }
        $same = fn (array $share, array $user) => ($share['email'] !== '' && $share['email'] === mb_strtolower((string) $user['email']))
            || ($share['username'] !== '' && mb_strtolower($share['username']) === mb_strtolower((string) $user['username']));
        $state = fn (?array $owner) => $owner === null ? 'no_subscription' : (($owner['status'] ?? '') === 'active' ? 'paying' : 'not_paying');

        $rows = [];
        $matched = [];
        foreach ($shares as $share) {
            $user = null;
            foreach ($users as $i => $candidate) {
                if (!isset($matched[$i]) && $same($share, $candidate)) {
                    $user = $candidate;
                    $matched[$i] = true;
                    break;
                }
            }
            $rows[] = ['key' => 'share:' . $share['share_id'], 'username' => $share['username'], 'email' => $share['email'], 'share_id' => $share['share_id'],
                'owner' => $user['owner'] ?? null, 'state' => $state($user['owner'] ?? null), 'server' => $name];
        }
        foreach ($users as $i => $user) {
            if (!isset($matched[$i])) {
                $rows[] = ['key' => 'user:' . $user['backend_key'] . '|' . $user['id'], 'username' => (string) $user['username'], 'email' => (string) $user['email'], 'share_id' => null,
                    'owner' => $user['owner'] ?? null, 'state' => 'not_shared', 'server' => $name];
            }
        }
        return $rows;
    }

    /** Removes a share on Plex itself; only one that is really among the server's shares. */
    public function plexRemoveShare(string $shareId, string $who): void
    {
        $on = array_filter($this->plexShares()['read'], fn (array $one) => in_array($shareId, array_column($one['shares'], 'share_id'), true));
        if (count($on) !== 1) {
            throw new RuntimeException('That share is no longer on your Plex server.');
        }
        reset($on)['client']->unshare($shareId);
        Log::info('Paywarr: Plex share of ' . $who . ' removed in Paywarr → Plex.');
    }
}
