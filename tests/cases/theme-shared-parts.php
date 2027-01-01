<?php

declare(strict_types=1);

// What the designs share for the new pages: days on a line, readable accents, light and dark, movement. docs/theme-contract.md
$parts = dirname(__DIR__, 2) . '/themes/paywarr/';
$line = require $parts . 'data/timeline.php';
$row = fn (array $more = []): array => $more + ['start' => -10, 'end' => 20, 'len' => 30, 'stops' => 22, 'late' => false, 'ends' => false];

test('timeline: what is used, left and next follow each other without a gap', function () use ($line, $row) {
    $got = $line([$row()]);
    [$used, $left, $next] = $got['rows'][0]['bars'];
    same(['used', 'left', 'next'], [$used[0], $left[0], $next[0]], 'in order');
    same($got['now'], $left[1], 'what is left starts now');
    ok(abs($used[1] + $used[2] - $left[1]) < .01 && abs($left[1] + $left[2] - $next[1]) < .01 && abs($next[1] + $next[2] - 100) < .01, 'no gap, to the edge');
    same([['renews', 20]], array_map(fn (array $pin): array => [$pin[1], $pin[2]], array_slice($got['rows'][0]['pins'], 0, 1)), 'the day it is paid again');
    same($got['to'] - $got['from'] + 1, $got['days'], 'one reading for each day');
});
test('timeline: cancelled, bought once and late are never drawn as renewing', function () use ($line, $row) {
    [$cancelled, $once, $late, $stopped, $lone] = $line([$row(['ends' => true]), $row(['len' => 0]), $row(['end' => -1, 'late' => true, 'stops' => 1]), $row(['end' => -9, 'late' => true, 'stops' => null]), $row(['start' => null, 'end' => null, 'len' => 0, 'stops' => null])])['rows'];
    foreach (['cancelled' => $cancelled, 'bought once' => $once] as $name => $one) {
        same(['used', 'left'], array_column($one['bars'], 0), $name);
        same(['ends'], array_column($one['pins'], 1), $name . ' ends');
    }
    same([['late'], ['stops']], [array_column($late['bars'], 0), array_column($late['pins'], 1)], 'late, until it stops');
    same([['late'], []], [array_column($stopped['bars'], 0), $stopped['pins']], 'already stopped: no day to come');
    same([[], []], [$lone['bars'], $lone['pins']], 'nothing invented without an end');
});
test('timeline: a year does not squeeze the weeks, and an empty list is a line too', function () use ($line, $row) {
    $got = $line([$row(['end' => 212, 'len' => 365]), $row(['end' => 4, 'len' => 7])]);
    same([92, true, false], [$got['to'], $got['rows'][0]['far'], $got['rows'][1]['far']], 'cut at the window, and marked');
    same(221, $line([$row(['end' => 212, 'len' => 365])], 400)['to'], 'its own page shows all of it');
    foreach ($got['rows'] as $one) foreach ($one['bars'] as [, $left, $width]) ok($left >= 0 && $left + $width <= 100.02, 'inside the drawing');
    same(38, $line([])['to'], 'empty');
});
test('readable: an accent gets its contrast in light and in dark, and one that has it is left alone', function () use ($parts) {
    $readable = require $parts . 'data/readable.php';
    foreach (['hsl(55, 95%, 55%)', 'hsl(229, 69%, 50%)', 'hsl(0, 0%, 50%)', 'hsl(150, 80%, 20%)'] as $accent) {
        foreach (['hsl(214, 20%, 94%)', 'hsl(215, 13%, 7%)'] as $page) {
            $made = $readable($accent, $page);
            same($made, $readable($made, $page), "$accent on $page is enough");
            same((float) explode('(', $accent)[1], (float) explode('(', $made)[1], 'the hue stays');
        }
    }
    ok(str_starts_with($readable('hsl(229, 69%, 50%)', 'hsl(0, 0%, 100%)'), 'hsl(229, 69%, 50%'), 'unchanged when it can be read');
    same('nonsense', $readable('nonsense', 'hsl(0, 0%, 0%)'), 'no color: as it came');
});
test('light and dark: only a design with two sets of colors has a switch, and the cookie is one of two words', function () use ($parts) {
    $modes = (string) file_get_contents($parts . 'data/modes.php');
    ok(str_contains($modes, "in_array(\$own, ['light', 'dark'], true)"), 'nothing else from the cookie is used');
    ok(str_contains((string) file_get_contents($parts . 'views/components/theme-toggle.blade.php'), "data/modes.php'))()"), 'the switch asks first');
    foreach (glob(dirname(__DIR__, 2) . '/theme-packs/paywarr-*/theme.php') as $file) {
        $theme = (string) file_get_contents($file);
        same(str_contains($theme, "['modes'] = true"), str_contains($theme, "'dark-background'"), basename(dirname($file)) . ': modes and dark colors go together');
    }
});
test('movement: every design gives one of three levels, and the reduced-motion wish wins in the stylesheet', function () use ($parts) {
    ok(str_contains((string) file_get_contents($parts . 'data/movement.php'), "in_array(\$chosen, ['full', 'calm', 'off'], true) ? \$chosen : 'full'"), 'a checked value');
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/theme-packs/paywarr-default/appearance.css');
    ok(str_contains($css, '@media (prefers-reduced-motion: reduce)') && str_contains($css, '[data-pd-movement="off"]'), 'off, and less');
    $outside = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{(?:[^{}]|\{[^{}]*\})*\}/s', '', $css);
    ok(preg_match('/(?<![\w-])animation\s*+:\s*+(?!none)/', (string) $outside) === 0, 'nothing moves by itself outside that wish');
});
test('states: each has a text, and none of them is a figure', function () use ($parts) {
    $texts = (require $parts . 'lang/en/overview.php')['state'];
    same(['loading', 'empty', 'old', 'away', 'partial', 'none', 'unsupported'], array_keys($texts), 'the states of components/state');
    ok(!preg_match('/\d/', implode($texts)), 'no zero');
});

test('days: what is due stands on its day, again for each period, and never after a cancellation or a stop', function () {
    $due = require __DIR__ . '/../../themes/paywarr/data/due.php';
    $row = fn (array $with) => $with + ['name' => 'A', 'end' => 3, 'len' => 7, 'late' => false, 'ends' => false, 'stops' => 5, 'amount' => 10.0];
    $kinds = fn (array $rows) => array_map(fn ($events) => array_column($events, 0), $due($rows, -7, 28));
    same([3 => ['pay'], 10 => ['pay'], 17 => ['pay'], 24 => ['pay']], $kinds([$row([])]), 'a weekly one comes four times');
    same([3 => ['ends']], $kinds([$row(['ends' => true])]), 'a cancelled one ends once');
    same([3 => ['ends']], $kinds([$row(['len' => 0])]), 'one without a new period ends once');
    same([28 => ['goes']], $kinds([$row(['end' => 28, 'len' => 30, 'amount' => 0.0])]), 'a free one goes on; the last day counts');
    same([1 => ['stops']], $kinds([$row(['end' => -1, 'late' => true, 'stops' => 1])]), 'an unpaid one shows the day it stops, not the day it ended');
    same([0 => ['stops']], $kinds([$row(['end' => -9, 'late' => true, 'stops' => -2])]), 'overdue to stop: today');
    same([], $kinds([$row(['late' => true, 'stops' => null]), $row(['end' => null]), $row(['end' => 40])]), 'stopped, endless or too far ahead: nothing');
});

test('media words: the steps of a request are one sentence, and one nobody reported says so', function () {
    $words = require __DIR__ . '/../../themes/paywarr/data/media-words.php';
    $step = fn (string $name, string $state, string $text = '') => ['name' => $name, 'state' => $state, 'text' => $text];
    $says = $words['steps']([$step('Asked for', 'done'), $step('Download', 'now', '40 %'), $step('Added', 'unknown'), $step('Ready', 'todo')]);
    same('Asked for: done. Download: 40 %. Added: Not reported. Ready: not yet', $says, 'in words');
});

test('scrub: the drawing in a circle reads its points by the angle, the others by the width', function () {
    $view = (string) file_get_contents(__DIR__ . '/../../themes/paywarr/views/components/scrub.blade.php');
    ok(str_contains($view, "'round' => false") && str_contains($view, 'Math.atan2(e.clientX') && substr_count($view, 'move(e)') === 2, 'one mover for each');
});
test('compare: only what differs, and a product that does not say is never a no', function () use ($parts) {
    $compare = require $parts . 'data/compare.php';
    $card = fn (array $features, array $amounts = [], int $trial = 0): array => ['features' => $features, 'trial' => $trial,
        'amounts' => array_map(fn (int $n): array => ['count' => $n, 'text' => $n . ' of them'], $amounts)];
    same([], $compare([$card(['Backups']), $card(['Backups'])]), 'nothing differs, nothing shown');
    same([], $compare([$card([]), $card([])]), 'a shop that says nothing about its products');
    $rows = $compare([$card(['Plex', '2 of them'], ['streams' => 2]), $card(['Plex', 'Ask'], [], 7)]);
    same(['Screens at once', 'Free trial', 'Ask'], array_column($rows, 0), 'the same media server is left out, a figure is not a yes');
    same(['2', null], $rows[0][1], 'not set is not a number');
    same([false, true], $rows[2][1], 'yes and no');
});
test('checkout: what is paid later is said for every plan that repeats, before the first payment', function () use ($parts) {
    $totals = (string) file_get_contents($parts . 'views/parts/checkout/totals.blade.php');
    ok(str_contains($totals, "\$plan->type == 'recurring' && \$total->price > 0") && str_contains($totals, 'product.then_after_x'), 'not only with a setup fee');
    foreach (['default', 'meridian', 'nova', 'ember', 'jade', 'crimson'] as $name) {
        $views = dirname(__DIR__, 2) . '/theme-packs/paywarr-' . $name . '/views';
        ok(str_contains((string) file_get_contents($views . '/products/index.blade.php'), "@include('parts.shop.compare')"), $views . ': compare');
        ok(str_contains((string) file_get_contents($views . '/tickets/create.blade.php'), "@include('parts.ticket.first')"), $views . ': what is known first');
    }
});
test('the shared stylesheets in public/ are built from the ones here', function () {
    $root = dirname(__DIR__, 2) . '/';
    $source = hash('sha256', file_get_contents($root . 'themes/paywarr/css/app.css') . file_get_contents($root . 'themes/paywarr/css/v2.css'));
    same($source, trim((string) file_get_contents($root . 'public/paywarr/assets/source.sha256')), 'changed since they were built: see docs/theme.md, "Changing the stylesheet"');
    foreach (json_decode((string) file_get_contents($root . 'public/paywarr/manifest.json'), true) as $entry) {
        ok(is_file($root . 'public/paywarr/' . $entry['file']), $entry['file'] . ' is there');
    }
});
test('one product alone: every design shows it with the shared card, in the shop and on the front page', function () {
    $packs = dirname(__DIR__, 2) . '/theme-packs/';
    foreach (['default', 'meridian', 'nova', 'ember', 'jade', 'crimson'] as $name) {
        foreach ($name === 'crimson' ? ['components/plans'] : ['home', 'products/index'] as $view) {
            ok(preg_match('/=== 1\)\s*<x-offer /', (string) file_get_contents($packs . "paywarr-$name/views/$view.blade.php")) === 1, "$name: $view");
        }
    }
    foreach (['offer', 'facts'] as $part) {
        ok(!preg_match('/plex|silo|jellyfin|emby/i', (string) file_get_contents($packs . "common/views/components/$part.blade.php")), "$part names no media server");
    }
});

test('sign-in, tickets, invoices and windows: what Paymenter shows a customer is in our own views too', function () {
    $views = dirname(__DIR__, 2) . '/themes/paywarr/views/';
    $has = function (string $view, array $parts) use ($views): void {
        foreach ($parts as $part) {
            ok(str_contains((string) file_get_contents($views . $view . '.blade.php'), $part), "$view has $part");
        }
    };
    $has('parts/auth/login', ["@includeWhen(Route::has('passkey.login'), 'parts.auth.passkey')", "__('auth.remember_me')", 'email webauthn']);
    $has('parts/auth/passkey', ['x-data="passkeyLogin"', 'x-on:click="signIn"', "__('auth.sign_in_with_passkey')"]);
    $has('parts/ticket/form', ["@include('parts.ticket.errors')"]);
    $has('parts/ticket/reply', ["@include('parts.ticket.errors')"]);
    $has('parts/ticket/errors', ["@error('message')", "'attachments', 'attachments.*'"]);
    $has('parts/invoice/totals', ['formattedItemsTotal', 'adjustmentNotes', "__('invoices.ledger_adjustments')", "@include('parts.invoice.notes')"]);
    $has('parts/invoice/notes', ["config('settings.notes_client_visible', false)"]);
    $has('parts/invoice/transactions', ['formattedRefundedAmount']);
    foreach (['input', 'textarea', 'select', 'checkbox'] as $field) {
        $has("components/form/$field", ['aria-invalid="true"', '-error" role="alert"', '@error($name)']);
    }
    $has('components/form/input', ["'hideRequiredIndicator' => false", "'dirty' => false", 'wire:dirty.class', "'new-password'", "__('Show password')"]);
    $has('components/notification', ['$store.notifications.notifications', 'removeNotification(notification.id)', 'role="status"']);
    $has('components/notifications', ['goToNotification(', 'markAsRead(', "__('navigation.notifications')"]);
    $has('services/cancel', ['wire:model="type"', 'wire:model="reason"', 'wire:click="cancelService"', "'end_of_period'", "'immediate'", 'maxlength="255" required']);
    $has('components/modal', ["'title' => ''", "'closable' => true", "'closeTrigger' => ''", "'open' => false", "'width' => 'max-w-3xl'", 'role="dialog"', 'aria-modal="true"']);
});

test('words: the designs replace only the English Paymenter ships with, one word for one thing', function () {
    $words = require __DIR__ . '/../../themes/paywarr/data/words.php';
    foreach ($words as $key => $word) {
        ok(preg_match('/^[a-z]+\.[a-z_.]+$/', $key) === 1 && count($word) === 2 && $word[0] !== $word[1], $key);
        ok(!preg_match('/\b(Services?|Tickets?|Suspended)\b/i', $word[1]), "$key: {$word[1]}");
    }
});

test('charts: every design has four colors of its own that are seen on its panels', function () use ($parts) {
    $readable = require $parts . 'data/readable.php';
    foreach ([$parts . 'theme.php', ...glob(dirname($parts) . '/../theme-packs/paywarr-*/theme.php')] as $file) {
        // A pack's theme.php builds on the installed Paywarr theme beside it.
        $code = str_replace(["dirname(__DIR__) . '/paywarr/", '__DIR__'], ["'" . $parts, "'" . dirname($file) . "'"], (string) file_get_contents($file));
        $theme = eval('?>' . $code);
        $field = array_column($theme['settings'], 'default', 'name');
        foreach (empty($theme['modes']) ? ['night-'] : ['night-', 'dark-'] as $set) {
            $four = array_map(fn (int $i) => $field[$set . "chart-$i"], [1, 2, 3, 4]);
            same(4, count(array_unique($four)), "$file $set: four different");
            foreach ($four as $one) {
                same($one, $readable($one, $field[$set . 'background-secondary'], 3), "$file: $one is seen as it is");
            }
        }
    }
});
test('charts: the first color follows a shop\'s own accent until one is chosen, and is made visible', function () use ($parts) {
    $charts = require $parts . 'data/charts.php';
    $was = $GLOBALS['__theme'] ?? [];
    $of = function (array $saved) use ($charts): array {
        $GLOBALS['__theme'] = $saved;

        return $charts();
    };
    same([1 => '218 70% 67%', '20 67% 55%', '168 67% 37%', '42 72% 42%'], $of([]), 'the design\'s');
    same('300 60% 60%', $of(['night-primary' => 'hsl(300, 60%, 60%)', 'night-chart-1' => 'hsl(218, 70%, 67%)'])[1], 'an accent of its own; saving the page saves the default too');
    same('120 60% 50%', $of(['night-primary' => 'hsl(300, 60%, 60%)', 'night-chart-1' => 'hsl(120, 60%, 50%)'])[1], 'a chosen color stays');
    ok((float) explode(' ', $of(['night-chart-2' => 'hsl(20, 67%, 10%)'])[2])[2] > 10, 'too dark to see: lighter');
    $GLOBALS['__theme'] = $was;
});
test('charts: no page paints a chart with a color of its own', function () {
    $root = dirname(__DIR__, 2) . '/';
    foreach (['extensions/Others/PaywarrStats/PaywarrStats.php' => '/background:[^;}]*hsl\(\d/', 'extensions/Others/PaywarrStats/resources/stats.css' => '/hsl\(\d|#[0-9a-f]{6}\b/'] as $file => $own) {
        same(0, preg_match_all($own, (string) file_get_contents($root . $file)), $file);
    }
});
