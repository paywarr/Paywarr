<?php

// Standalone CPU timings for schema validation plus rendering. No HTTP, DB or provider work.
use Paywarr\Studio\Layout;

require_once __DIR__ . '/../../themes/paywarr/data/studio/Layout.php';
foreach ([1, 20, 60] as $count) {
    $design = 'paywarr-default';
    $doc = Layout::blank($design);
    $nodes = [];
    for ($i = 0; $i < $count; $i++) {
        $nodes[] = ['type' => 'core.text', 'version' => 1, 'id' => "t$i", 'props' => ['text' => str_repeat('T', 256)]];
    }
    if ($count > 12) {
        $nodes = array_map(fn ($items) => ['type' => 'core.columns', 'version' => 1, 'id' => 'c' . $items[0]['id'], 'children' => $items],
            array_chunk(array_slice($nodes, 0, $count - (int) ceil($count / 13)), 12));
    }
    $doc['pages']['home']['regions']['main'] = $nodes;
    $times = [];
    for ($i = 0; $i < 501; $i++) {
        $start = hrtime(true);
        $html = Layout::render($doc, $design, 'home.main');
        if ($i > 0) {
            $times[] = (hrtime(true) - $start) / 1e6;
        }
    }
    sort($times);
    printf("%d nodes, %d bytes, p50 %.3f ms, p95 %.3f ms\n", substr_count($html, 'data-node='), strlen($html), $times[249], $times[474]);
}
