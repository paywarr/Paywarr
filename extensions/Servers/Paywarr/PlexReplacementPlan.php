<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/** Read-only suggestions. Numeric Plex section IDs are not portable. */
final class PlexReplacementPlan
{
    /** @return array{matched: array<int,int>, review: array<int,string>} */
    public static function libraries(array $old, array $new): array
    {
        $names = static function (array $rows): array {
            $result = [];
            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                $name = mb_strtolower(trim((string) ($row['name'] ?? '')));
                if ($id > 0 && $name !== '') {
                    $result[$name][] = $id;
                }
            }

            return $result;
        };
        $from = $names($old);
        $to = $names($new);
        $matched = $review = [];
        foreach ($from as $name => $ids) {
            $targets = $to[$name] ?? [];
            foreach ($ids as $id) {
                if (count($ids) === 1 && count($targets) === 1) {
                    $matched[$id] = $targets[0];
                } else {
                    $review[$id] = $targets === [] ? 'missing' : 'ambiguous';
                }
            }
        }

        return ['matched' => $matched, 'review' => $review];
    }

    /** Return a suggestion only when every previously selected library has a unique match. */
    public static function suggestSelection(array $ids, array $plan): array
    {
        $result = [];
        foreach ($ids as $id) {
            if (!isset($plan['matched'][(int) $id])) {
                return [];
            }
            $result[] = (int) $plan['matched'][(int) $id];
        }

        return array_values(array_unique($result));
    }

    /** Automatic migration is restricted to complete, unique matches in the live inventory.
     * A reviewed selection is never mapped a second time (IDs may overlap).
     */
    public static function migrationSelection(array $current, array $plan, array $review): array
    {
        if (empty($plan['id'])) {
            return [];
        }
        try {
            if (($review['plan'] ?? null) === $plan['id']) {
                $ids = self::reviewSelection($current, $plan['new']);
                return $ids === ($review['after'] ?? []) ? $ids : [];
            }

            return self::reviewSelection(self::suggestSelection($current, self::libraries($plan['old'] ?? [], $plan['new'] ?? [])), $plan['new']);
        } catch (\InvalidArgumentException) {
            return [];
        }
    }

    /** Empty means all in Plex's normal invitation API; never allow that implicitly here. */
    public static function reviewSelection(array $ids, array $libraries): array
    {
        $available = array_map('intval', array_column($libraries, 'id'));
        $result = [];
        foreach ($ids as $id) {
            if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || !in_array((int) $id, $available, true)) {
                throw new \InvalidArgumentException('Choose only libraries verified on the replacement server.');
            }
            $result[] = (int) $id;
        }
        if (!$result) {
            throw new \InvalidArgumentException('Select at least one library explicitly.');
        }
        $result = array_values(array_unique($result));
        sort($result);

        return $result;
    }

    public static function stage(int $serverId, string $oldHost, string $newHost, string $machine, array $libraries): void
    {
        $old = self::snapshot($oldHost);
        $host = self::host($newHost);
        $previous = self::staged($serverId);
        if (($previous['host'] ?? null) === $host && ($previous['machine'] ?? null) === $machine) {
            return; // repeated sign-in does not discard reviewed progress
        }
        if (($old['machine'] ?? null) === $machine) {
            return; // ordinary credential refresh
        }
        // A second replacement might contain a mix of reviewed and old IDs.
        // Do not infer their source machine from numeric IDs.
        self::stageFromInventory($serverId, $host, $machine, $libraries, $previous ? [] : $old);
    }

    /** Observe the saved logical server, not a transient wizard form. */
    public static function observe(int $serverId, string $host, string $machine, array $libraries, array $previousHostSnapshot = []): void
    {
        if ($serverId <= 0 || $machine === '' || $libraries === []) {
            return;
        }
        $host = self::host($host);
        $key = 'plex-logical-inventory:' . $serverId;
        $old = Paywarr::storeGet($key, []);
        $old = is_array($old) && !empty($old['machine']) ? $old : $previousHostSnapshot;
        $plan = self::staged($serverId);
        if (!empty($old['machine']) && $old['machine'] !== $machine) {
            if (($plan['machine'] ?? null) !== $machine || ($plan['host'] ?? null) !== $host) {
                self::stageFromInventory($serverId, $host, $machine, $libraries, $plan ? [] : $old);
            }
        } elseif (($plan['machine'] ?? null) === $machine && ($plan['host'] ?? null) !== $host
            && ($old['host'] ?? null) === ($plan['host'] ?? null)) {
            // Same physical machine on a different address: keep the original
            // replacement identity and its product reviews.
            $plan['host'] = $host;
            Paywarr::storePut('plex-replacement:' . $serverId, $plan);
        }
        $current = ['host' => $host, 'machine' => $machine, 'libraries' => $libraries];
        if ($old !== $current) {
            Paywarr::storePut($key, $current);
        }
    }

    /** Explicit fallback when the administrator already saved the new connection. */
    public static function prepareSaved(int $serverId, string $host, string $machine, array $libraries, array $old): bool
    {
        if ($serverId <= 0 || $machine === '' || $libraries === []) {
            return false;
        }
        $host = self::host($host);
        $previous = self::staged($serverId);
        if (($previous['host'] ?? null) === $host && ($previous['machine'] ?? null) === $machine) {
            return true;
        }
        if (($old['machine'] ?? null) === $machine) {
            return false;
        }
        self::stageFromInventory($serverId, $host, $machine, $libraries, $previous ? [] : $old);

        return true;
    }

    private static function stageFromInventory(int $serverId, string $host, string $machine, array $libraries, array $old): void
    {
        Paywarr::storePut('plex-replacement:' . $serverId, [
            'id' => bin2hex(random_bytes(16)), 'host' => $host, 'machine' => $machine,
            'old' => $old['libraries'] ?? [], 'new' => $libraries,
            'mapping' => self::libraries($old['libraries'] ?? [], $libraries),
            'created' => time(),
        ]);
    }

    public static function staged(int $serverId): array
    {
        $value = Paywarr::storeGet('plex-replacement:' . $serverId, []);

        return is_array($value) ? $value : [];
    }

    public static function target(int $serverId, string $host, string $machine): array
    {
        $plan = self::staged($serverId);

        return ($plan['host'] ?? null) === self::host($host) && ($plan['machine'] ?? null) === $machine ? $plan : [];
    }

    public static function productReview(int $productId, int $serverId = 0): array
    {
        $value = Paywarr::storeGet(self::productKey($productId, $serverId), []);

        return is_array($value) ? $value : [];
    }

    public static function rememberProduct(int $productId, string $planId, array $before, array $after, int $serverId = 0): void
    {
        Paywarr::storePut(self::productKey($productId, $serverId), [
            'plan' => $planId, 'before' => $before, 'after' => $after, 'at' => time(),
        ]);
    }

    /** Approval belongs to this exact plan and unchanged explicit selection. */
    public static function approvedProduct(int $productId, array $plan, array $current, int $serverId = 0): array
    {
        $review = self::productReview($productId, $serverId);
        if (empty($plan['id']) || ($review['plan'] ?? null) !== $plan['id']) {
            return [];
        }
        try {
            $ids = self::reviewSelection($current, $plan['new']);
        } catch (\InvalidArgumentException) {
            return [];
        }

        return $ids === ($review['after'] ?? []) ? $ids : [];
    }

    private static function productKey(int $productId, int $serverId): string
    {
        return 'plex-replacement-product:' . $productId . ($serverId > 0 ? ':' . $serverId : '');
    }

    private static function additionalValues(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?? preg_split('/[\s,;]+/', $raw);
        }

        return array_values(array_filter(is_array($raw) ? $raw : [], fn ($value) => is_string($value) && preg_match('/^\d+:\d+$/', $value)));
    }

    public static function additionalSelection(mixed $raw, int $serverId): array
    {
        $prefix = $serverId . ':';
        $ids = [];
        foreach (self::additionalValues($raw) as $value) {
            if (str_starts_with($value, $prefix)) {
                $ids[] = (int) substr($value, strlen($prefix));
            }
        }

        return array_values(array_unique($ids));
    }

    public static function replaceAdditionalSelection(mixed $raw, int $serverId, array $ids): array
    {
        $prefix = $serverId . ':';
        $values = array_values(array_filter(self::additionalValues($raw), fn ($value) => !str_starts_with($value, $prefix)));
        foreach ($ids as $id) {
            $values[] = $prefix . $id;
        }

        return $values;
    }

    private static function host(string $host): string
    {
        return strtolower(rtrim(trim($host), '/'));
    }

    private static function key(string $host): string
    {
        return 'plex-library-inventory:' . hash('sha256', strtolower(rtrim(trim($host), '/')));
    }

    public static function snapshot(string $host): array
    {
        $value = Paywarr::storeGet(self::key($host), []);

        return is_array($value) ? $value : [];
    }

    public static function remember(string $host, string $machine, array $libraries): void
    {
        $value = ['machine' => $machine, 'libraries' => $libraries];
        if (self::snapshot($host) !== $value) {
            Paywarr::storePut(self::key($host), $value);
        }
    }
}
