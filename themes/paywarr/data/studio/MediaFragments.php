<?php

namespace Paywarr\Studio;

/** Project the dashboard's existing per-customer response into Studio placements. */
final class MediaFragments
{
    public const SOURCES = [
        'media.continue' => 'continue', 'media.added' => 'new',
        'media.requests' => 'requests', 'stats.minutes' => 'stats',
        'media.coming' => 'coming', 'media.libraries' => 'library',
    ];

    public static function content(string $type, array $media, int $limit = 5): string
    {
        if ($type === 'stats.minutes') {
            $ms = $media['stats']['windows']['last_30']['watch_time_ms'] ?? null;

            return is_numeric($ms) ? '<p>' . (int) floor($ms / 60000) . ' ' . htmlspecialchars(__('minutes in the last 30 days')) . '</p>' : htmlspecialchars(__('Unavailable'));
        }
        $items = match ($type) {
            'media.continue' => $media['shelves']['continue'] ?? null,
            'media.added' => $media['shelves']['new'] ?? null,
            'media.requests' => $media['requests']['mine'] ?? null,
            'media.coming' => $media['coming'] ?? null,
            'media.libraries' => $media['libraries'] ?? null,
            default => null,
        };
        if (!is_array($items)) {
            return htmlspecialchars(__('Unavailable'));
        }
        $html = '';
        foreach (array_slice($items, 0, $limit) as $item) {
            $title = $item['title'] ?? $item['name'] ?? null;
            if (is_string($title)) {
                $html .= '<li>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
            }
        }
        $state = $media['states'][$type === 'media.continue' ? 'plays' : self::SOURCES[$type]]['state'] ?? null;
        $notice = match ($state) {
            'stale', 'old' => __('Last known data'),
            'away' => __('Unavailable'),
            default => '',
        };

        return ($html ? "<ul>$html</ul>" : ($notice === '' ? htmlspecialchars(__('No records')) : '')) . htmlspecialchars($notice);
    }

    /** Only the authenticated dashboard response calls this. Never read data for a different account. */
    public static function render(array $doc, array $media, Audience $audience): string
    {
        if (!$media || !$audience->isLive()) {
            return '';
        }
        $allowed = null;
        $walk = static function (array $nodes) use (&$walk, $media, $audience, &$allowed): string {
            $html = '';
            foreach ($nodes as $node) {
                if (!Layout::visible($node, $audience)) {
                    continue;
                }
                $type = $node['type'];
                if (isset(self::SOURCES[$type]) && ($allowed ??= $audience->hasActiveMedia()) && config('settings.theme_' . config('settings.theme') . '_media_' . self::SOURCES[$type], true)) {
                    $html .= '<div data-place="studio-' . $node['id'] . '">' . self::content($type, $media, $node['props']['count'] ?? 5) . '</div>';
                }
                $html .= $walk($node['children'] ?? []);
            }

            return $html;
        };
        $html = '';
        foreach ($doc['pages']['dashboard']['regions'] ?? [] as $nodes) {
            $html .= $walk($nodes);
        }

        return $html;
    }
}
