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

    /** @return array<int, array<string, mixed>>|null rows as Audience::rows() has them; null: the source gave nothing, which is not the same as none */
    public static function rows(string $type, array $media): ?array
    {
        if ($type === 'stats.minutes') {
            $ms = $media['stats']['windows']['last_30']['watch_time_ms'] ?? null;
            if (!is_numeric($ms)) {
                return null;
            }
            $minutes = (int) floor($ms / 60000);
            $days = array_values(array_map(fn ($day): int => (int) round((is_numeric($day) ? $day : 0) / 60000), array_slice((array) ($media['stats']['days'] ?? []), -30)));

            return [['title' => $minutes < 120 ? $minutes . ' ' . __('minutes') : (int) round($minutes / 60) . ' ' . __('hours'), 'note' => __('in the last 30 days'), 'bars' => $days]];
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
            return null;
        }
        $rows = [];
        foreach ($items as $item) {
            $title = ($item['show'] ?? '') ?: ($item['title'] ?? $item['name'] ?? null);
            if (!is_string($title)) {
                continue;
            }
            $percent = isset($item['percent']) && is_numeric($item['percent']) ? max(0, min(100, (int) $item['percent'])) : null;
            $rows[] = ['title' => $title,
                'note' => match (true) {
                    $type === 'media.continue' && ($item['left'] ?? 0) > 0 => __(':count min left', ['count' => max(1, intdiv((int) $item['left'], 60000))]),
                    $type === 'media.coming' && is_numeric($item['at'] ?? null) => Details::date(now()->setTimestamp((int) $item['at']), 'long'),
                    default => (string) ($item['year'] ?? ''),
                },
                'value' => $type === 'media.requests' ? (string) ($item['text'] ?? '') : '',
                'art' => in_array($type, ['media.continue', 'media.added', 'media.coming'], true)]
                + ($percent !== null && $type === 'media.continue' ? ['percent' => $percent] : [])
                + array_filter(['src' => $item['src'] ?? $item['poster'] ?? null, 'url' => $item['url'] ?? null], 'is_string');
        }

        return $rows;
    }

    public static function content(string $type, array $media, int $limit = 5, string $variant = ''): string
    {
        $rows = self::rows($type, $media);
        $state = $media['states'][$type === 'media.continue' ? 'plays' : self::SOURCES[$type]]['state'] ?? null;
        if ($rows === null || ($rows === [] && $state === 'away')) {
            return Draw::note(__('Unavailable'));
        }

        return Draw::rows($type, array_slice($rows, 0, $limit), $variant) . (in_array($state, ['stale', 'old'], true) ? Draw::note(__('Last known data')) : ($state === 'away' ? Draw::note(__('Unavailable')) : ''));
    }

    /** Only the authenticated dashboard response calls this. Never read data for a different account. */
    public static function render(array $doc, array $media, Audience $audience): string
    {
        if (!$media || !$audience->isLive()) {
            return '';
        }
        $allowed = null;
        $walk = static function (array $nodes, string $within = '') use (&$walk, $doc, $media, $audience, &$allowed): string {
            $html = '';
            foreach ($nodes as $node) {
                $type = $node['type'];
                $widget = Layout::widgets()[$type] ?? null;
                if ($widget === null || !Layout::visible($node, $audience)) {
                    continue;
                }
                if ($type === 'core.shared') {
                    $html .= isset($doc['shared'][$node['ref']]) ? $walk([$doc['shared'][$node['ref']]['node']], $node['id'] . '.') : '';
                } elseif (isset(self::SOURCES[$type]) && ($allowed ??= $audience->hasActiveMedia()) && config('settings.theme_' . config('settings.theme') . '_media_' . self::SOURCES[$type], true)) {
                    $html .= '<div data-place="studio-' . $within . $node['id'] . '">' . self::content($type, $media, $node['props']['count'] ?? 5, $node['variant'] ?? $widget['variants'][0]) . '</div>';
                }
                $html .= $walk($node['children'] ?? [], $within);
            }

            return $html;
        };
        $html = '';
        foreach (['dashboard', 'watch'] as $page) {
            foreach ($doc['pages'][$page]['regions'] ?? [] as $nodes) {
                $html .= $walk($nodes);
            }
        }

        return $html;
    }
}
