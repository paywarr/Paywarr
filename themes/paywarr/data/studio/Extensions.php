<?php

namespace Paywarr\Studio;

/**
 * What other extensions add to Studio. A listener for "paywarr.studio" returns any of:
 *   widgets  type => ['name', 'category', 'fields', 'variants', 'children', 'pages', 'policy', 'capabilities', 'render' => fn (array $props, Audience $audience, string $variant): ?string]
 *   variants type => [variant => ['name', 'designs', 'render' => as above]]
 *   details  id   => ['name', 'group', 'help', 'formats', 'fallback', 'value' => fn (?User $customer, string $format): ?string, 'sample']
 *   places   key  => ['name', 'route', 'icon']
 *   effects  key  => ['name', 'css']
 *   ideas    key  => ['name', 'help', 'stages', 'page', 'region', 'nodes']
 * Names start with the extension's own word ("loyalty.stamps"); ours cannot be replaced. "render" returns HTML it has escaped itself.
 */
final class Extensions
{
    public const EVENT = 'paywarr.studio';

    private const OURS = ['core', 'shop', 'media', 'stats', 'customer', 'service', 'invoice'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $found = null;

    public static function forget(): void
    {
        self::$found = null;
    }

    /** @return array<string, mixed> */
    public static function of(string $kind): array
    {
        if (self::$found === null) {
            self::$found = [];
            foreach (function_exists('app') && app()->bound('events') ? (array) app('events')->dispatch(self::EVENT) : [] as $given) {
                foreach (is_array($given) ? $given : [] as $name => $items) {
                    foreach (is_array($items) ? $items : [] as $key => $item) {
                        $own = is_string($key) && preg_match('/^([a-z][a-z0-9]{1,30})[.-][a-z0-9_-]{1,40}$/D', $key, $m) && !in_array($m[1], self::OURS, true);
                        if (is_array($item) && ($own || $name === 'variants') && !isset(self::$found[$name][$key])) {
                            self::$found[$name][$key] = $item;
                        } elseif ($name === 'variants' && is_array($item)) {
                            self::$found[$name][$key] += $item;
                        }
                    }
                }
            }
        }

        return self::$found[$kind] ?? [];
    }
}
