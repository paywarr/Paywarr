<?php

// The words for the media servers' parts, the same in every design (docs/media-experience.md).
// In views/media/more: @php($w = require base_path('themes/paywarr/data/media-words.php'))
$time = fn (int $ms): string => $ms < 3600000 ? trans_choice(':count minute|:count minutes', max(1, intdiv($ms, 60000))) : trans_choice(':count hour|:count hours', (int) round($ms / 3600000));

return [
    'time' => $time,
    // An item of "shelves.continue": what it is called, which episode, how far, and what its button may promise.
    'item' => function (array $item) use ($time): array {
        $name = ($item['show'] ?? '') ?: (string) $item['title'];
        $percent = max(0, min(100, (int) ($item['percent'] ?? 0)));
        $server = ucfirst((string) ($item['server_type'] ?? ''));

        return [
            'name' => $name,
            'part' => trim((isset($item['season'], $item['episode']) ? sprintf('S%02dE%02d', $item['season'], $item['episode']) : '') . ' ' . ($name !== $item['title'] ? $item['title'] : '')),
            'percent' => $percent,
            'left' => ($item['left'] ?? 0) > 0 ? __(':time left', ['time' => $time((int) $item['left'])]) : __(':percent % seen', ['percent' => $percent]),
            // "Continue" only where the link opens the title itself; else the server's own start page, and it says so.
            'button' => empty($item['url']) ? null : (! empty($item['direct']) ? __('Continue in :server', ['server' => $server]) : __('Open :server', ['server' => $server])),
        ];
    },
    'days' => fn (array $days): array => collect($days)->map(fn ($ms, $day) => ['ms' => (int) $ms, 'says' => now()->parse($day)->isoFormat('D MMMM') . ': ' . ($ms ? $time((int) $ms) : __('nothing played'))])->values()->all(),
    // The stats line under a month: "47 titles played, 5 days in a row".
    'month' => fn (array $stats): string => implode(', ', array_filter([trans_choice(':count title played|:count titles played', $stats['windows']['last_30']['plays']),
        ($stats['streak'] ?? 0) > 1 ? __(':count days in a row', ['count' => $stats['streak']]) : ''])),
    // The steps of a request in one sentence, for the drawing that shows them.
    'steps' => fn (array $steps): string => implode('. ', array_map(fn (array $step): string => $step['name'] . ': ' . ($step['text'] ?: ['done' => __('done'), 'now' => __('now'), 'todo' => __('not yet')][$step['state']] ?? __('Not reported')), $steps)),
];
