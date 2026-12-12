<?php

namespace Paymenter\Extensions\Servers\Wizarr;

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
        if ($host === self::host($oldHost) && ($old['machine'] ?? null) === $machine) {
            return; // ordinary credential refresh
        }
        Wizarr::storePut('plex-replacement:' . $serverId, [
            'id' => bin2hex(random_bytes(16)), 'host' => $host, 'machine' => $machine,
            'old' => $old['libraries'] ?? [], 'new' => $libraries,
            'mapping' => self::libraries($old['libraries'] ?? [], $libraries),
            'created' => time(),
        ]);
    }

    public static function staged(int $serverId): array
    {
        $value = Wizarr::storeGet('plex-replacement:' . $serverId, []);

        return is_array($value) ? $value : [];
    }

    public static function target(int $serverId, string $host, string $machine): array
    {
        $plan = self::staged($serverId);

        return ($plan['host'] ?? null) === self::host($host) && ($plan['machine'] ?? null) === $machine ? $plan : [];
    }

    public static function productReview(int $productId): array
    {
        $value = Wizarr::storeGet('plex-replacement-product:' . $productId, []);

        return is_array($value) ? $value : [];
    }

    public static function rememberProduct(int $productId, string $planId, array $before, array $after): void
    {
        Wizarr::storePut('plex-replacement-product:' . $productId, [
            'plan' => $planId, 'before' => $before, 'after' => $after, 'at' => time(),
        ]);
    }

    /** Approval belongs to this exact plan and unchanged explicit selection. */
    public static function approvedProduct(int $productId, array $plan, array $current): array
    {
        $review = self::productReview($productId);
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
        $value = Wizarr::storeGet(self::key($host), []);

        return is_array($value) ? $value : [];
    }

    public static function remember(string $host, string $machine, array $libraries): void
    {
        $value = ['machine' => $machine, 'libraries' => $libraries];
        if (self::snapshot($host) !== $value) {
            Wizarr::storePut(self::key($host), $value);
        }
    }
}
