<?php

// What the look fields (data/look-fields.php, data/design-fields.php) change on this page: the CSS after the design's own
// stylesheet, and whether the owner chose what is behind the page. Only values from the lists below are printed, and the
// selectors in the design's own theme.php.
return function (?string $page = null): array {
    $design = basename((string) config('settings.theme', 'paywarr'));
    $file = base_path("themes/$design/theme.php");
    $theme = is_file($file) ? require $file : [];
    $parts = $theme['parts'] ?? [];
    $page ??= (require __DIR__ . '/page.php')();
    $pick = fn (string $field, array $values) => $values[(string) theme($field, 'design')] ?? null;
    // The page's own choice first, then the one for every page.
    $here = fn (string $field, array $values, ?string $general = null) => ($page !== '' ? $pick("page_{$page}_$field", $values) : null) ?? ($general ? $pick($general, $values) : null);
    $picture = require __DIR__ . '/picture.php';
    $body = 'body.wh-v2[data-paywarr-theme]';
    $fonts = ['sans' => 'ui-sans-serif, system-ui, sans-serif', 'display' => '"Space Grotesk", system-ui, sans-serif', 'serif' => 'Georgia, serif'];
    $important = fn (string $declarations) => str_replace(';', ' !important;', $declarations);

    $vars = [];
    if ($corners = $pick('shape_corners', ['square' => '0px', 'small' => '6px', 'medium' => '12px', 'large' => '22px'])) {
        $vars += array_fill_keys(['--wh-radius', '--pw-dash-card-radius', '--pw-dash-action-radius', '--pw-dash-shortcut-radius'], $corners);
    }
    if ($width = $here('width', ['narrow' => '1080px', 'wide' => '1720px', 'full' => '100vw'], 'page_width')) {
        $vars['--pw-page'] = $width;
    }
    if ($columns = $pick('plan_columns', ['1' => 1, '2' => 2, '3' => 3, '4' => 4])) {
        $vars['--pw-columns'] = $columns;
    }
    $spacing = $pick('shape_spacing', ['compact' => ['12px 14px', '.6rem', .65], 'roomy' => ['28px 30px', '1.6rem', 1.4]]);
    if ($spacing) {
        $vars += ['--pw-dash-card-padding' => $spacing[0], '--pw-dash-card-gap' => $spacing[1], '--pw-dash-grid-gap' => $spacing[1]];
        foreach ($theme['space'] ?? [] as $name => $pixels) {
            $vars[$name] = sprintf('clamp(%dpx, %.1fvw, %dpx)', round($pixels * $spacing[2] * .7), $pixels * $spacing[2] / 9, round($pixels * $spacing[2]));
        }
    }
    foreach (['front', 'door', 'background'] as $place) {
        if ($url = $picture("art_$place")) {
            $vars["--pw-$place"] = 'url("' . str_replace(['"', '\\', '<', "\n"], ['%22', '%5C', '%3C', ''], $url) . '")';
        }
    }
    $vars['--pw-shade'] = $pick('background_shade', ['light' => '.55', 'medium' => '.72']) ?? '.86';

    [$first, $second] = $pick('background_strength', ['soft' => ['.1', '.08'], 'strong' => ['.28', '.22']]) ?? ['.18', '.14'];
    $one = "hsl(var(--color-primary) / $first)";
    $two = "hsl(var(--color-secondary) / $second)";
    $gradients = [
        'top' => "radial-gradient(110% 75% at 50% -12%, $one, transparent 72%)",
        'corner' => "radial-gradient(70% 70% at 0 0, $one, transparent 72%), radial-gradient(70% 70% at 100% 100%, $two, transparent 72%)",
        'side' => "linear-gradient(90deg, $one, transparent 42% 58%, $two)",
    ];
    // A page's own choice, the picture behind every page, the gradient behind every page.
    $behind = $here('background', $gradients + ['plain' => 'none']) ?? (isset($vars['--pw-background']) ? null : $pick('background_gradient', $gradients));
    if ($behind) {
        $vars['--pw-background'] = $behind;
        $vars['--pw-shade'] = $behind === 'none' ? '1' : '0';
    }
    $background = isset($vars['--pw-background']);

    $rules = [[$body, implode('; ', array_map(fn ($name, $value) => "$name: $value", array_keys($vars), $vars)) . ';']];
    if ($background) {
        $rules[] = ["$body > .ag-backdrop", 'display: block; position: fixed; inset: 0; z-index: -1; opacity: 1; background: linear-gradient(hsl(var(--color-background) / var(--pw-shade)) 0 0), var(--pw-background) 50% / cover no-repeat;'];
        $rules[] = ["$body > .ag-backdrop > *", 'display: none;'];
        $rules[] = [$body, 'isolation: isolate;'];
    }
    if ($size = $pick('text_size', ['small' => '93.75%', 'large' => '106.25%', 'larger' => '115%'])) {
        $rules[] = ['html', "font-size: $size;"];
    }
    if ($font = $pick('text_font', $fonts)) {
        $rules[] = ["$body, $body *:not([data-pw-headline], [data-pw-headline] *, code, pre)", "font-family: $font;"];
    }
    if ($headline = $pick('shape_headline', ['sans' => 800, 'display' => 500, 'serif' => 500])) {
        $rules[] = ["$body [data-pw-headline]", "font-family: {$fonts[theme('shape_headline')]}; font-weight: $headline;"];
    }
    $sizes = ['small' => '.82', 'large' => '1.18'];
    if ($size = $pick('headline_size', $sizes)) {
        $rules[] = ["$body [data-pw-headline]", "zoom: $size;"];
    }
    if ($size = $here('heading', $sizes)) {
        $rules[] = ["$body main h1", "zoom: $size;"];
    }
    if ($size = $pick('logo_size', ['small' => '.8', 'large' => '1.25', 'larger' => '1.5'])) {
        $rules[] = ["$body [data-pw-logo]", "zoom: $size;"];
    }

    if (isset($parts['button'])) {
        $button = array_filter([
            $pick('button_shape', ['square' => 'border-radius: 0;', 'rounded' => 'border-radius: 10px;', 'pill' => 'border-radius: 999px;']),
            $pick('button_fill', [
                'solid' => 'background: hsl(var(--color-primary)); color: hsl(var(--color-on-primary));',
                'gradient' => 'background: linear-gradient(100deg, hsl(var(--color-primary)), hsl(var(--color-secondary))); color: hsl(var(--color-on-primary));',
                // The color of the text around it: readable wherever the button stands, also on a colored card.
                'outline' => 'background: none; color: inherit; box-shadow: inset 0 0 0 1.5px currentColor;',
            ]),
            $pick('button_size', ['large' => 'min-height: 54px; padding-inline: 28px; font-size: 1.0625rem;', 'wide' => 'min-width: min(100%, 15rem);']),
        ]);
        if ($button) {
            $rules[] = ["$body :is({$parts['button']})", $important(implode(' ', $button))];
        }
    }
    if (isset($parts['card'])) {
        $card = array_filter([
            $pick('card_shadow', ['none' => 'box-shadow: none;', 'soft' => 'box-shadow: 0 10px 30px -18px rgb(0 0 0 / .45);', 'deep' => 'box-shadow: 0 26px 60px -22px rgb(0 0 0 / .7);']),
            $pick('card_border', ['none' => 'border-color: transparent;', 'thin' => 'border: 1px solid hsl(var(--color-neutral));', 'accent' => 'border: 1px solid hsl(var(--color-primary) / .55);']),
        ]);
        if ($card) {
            $rules[] = ["$body :is({$parts['card']})", $important(implode(' ', $card))];
        }
    }
    $css = '';
    foreach ($rules as [$selector, $declarations]) {
        $css .= "$selector { $declarations }\n";
    }
    $hover = $pick('hover_effect', [
        'none' => 'translate: none; scale: none; transform: none;',
        'lift' => 'translate: 0 -5px; box-shadow: 0 24px 44px -24px rgb(0 0 0 / .65);',
        'glow' => 'box-shadow: 0 0 0 1px hsl(var(--color-primary) / .6), 0 0 36px -8px hsl(var(--color-primary) / .55);',
    ]);
    if ($hover) {
        $over = "$body :is(" . ($parts['product'] ?? '[data-pw-product]') . ', a:is(' . ($parts['card'] ?? '.ag-card') . '))';
        $css .= "@media (hover: hover) { $over { transition: translate .25s ease, box-shadow .25s ease; } $over:hover { " . $important($hover) . " } }\n"
            . "@media (prefers-reduced-motion: reduce) { $over:hover { translate: none !important; } }\n";
    }
    if ($speed = $pick('transition_speed', ['none' => '.01ms', 'quick' => '.12s', 'slow' => '.55s'])) {
        $css .= '@media ' . ($speed === '.01ms' ? 'all' : '(prefers-reduced-motion: no-preference)') . " { $body *, $body *::before, $body *::after { transition-duration: $speed !important; } }\n";
    }

    return ['css' => $css, 'background' => $background, 'page' => $page];
};
