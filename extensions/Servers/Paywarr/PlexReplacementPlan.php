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
