{{--
    Paywarr colours. A design has one scheme, light or dark, so the same values apply
    with or without the "dark" class; a design that is both ('modes' in its theme.php)
    has a second set, dark-*. Same variables as the default theme, plus
    --color-on-primary and --color-tertiary (a third tone).
--}}
@php
    $color = require base_path('themes/paywarr/data/color.php');
    $both = (require base_path('themes/paywarr/data/modes.php'))() !== null;
    $readable = require base_path('themes/paywarr/data/readable.php');
    $charts = require base_path('themes/paywarr/data/charts.php');
    $schemes = $both ? [':root' => true, '.dark' => false] : [':root, .dark' => (require base_path('themes/paywarr/data/scheme.php'))()];
@endphp
<style>
    @foreach($schemes as $selector => $light)
    @php
        $prefix = $both && !$light ? 'dark-' : 'night-';
        $value = fn (string $key) => $color($prefix . substr($key, 6));
        if ($both) {
            // One accent for light and dark: it is made readable on page and panel (with some to spare: it is also laid on its own tint), and so are the words on it.
            $accent = $readable($readable($value('night-primary') ?: $color('night-primary'), $value('night-background')), $value('night-background-secondary'), 5.8);
            $value = fn (string $key) => ['night-primary' => $accent, 'night-on-primary' => $readable($color($prefix . 'on-primary') ?: ($light ? 'hsl(0, 0%, 100%)' : 'hsl(220, 20%, 12%)'), $accent)][$key] ?? $color($prefix . substr($key, 6));
        }
        $hsl = fn (string $key, string $fallback) => str_replace(',', '', preg_replace('/^hsl\((.+)\)$/', '$1', $value($key) ?: $fallback));
    @endphp
    {!! $selector !!} {
        color-scheme: {{ $light ? 'light' : 'dark' }};
        --color-primary: {{ $hsl('night-primary', '213 85% 65%') }};
        --color-secondary: {{ $hsl('night-secondary', '200 65% 60%') }};
        --color-tertiary: {{ $hsl('night-tertiary', '205 50% 50%') }};
        --color-on-primary: {{ $hsl('night-on-primary', '210 40% 10%') }};
        --color-neutral: {{ $hsl('night-neutral', '215 15% 23%') }};
        --color-base: {{ $hsl('night-base', '210 20% 96%') }};
        --color-muted: {{ $hsl('night-muted', '215 12% 72%') }};
        --color-inverted: {{ $hsl('night-inverted', '220 15% 8%') }};
        --color-background: {{ $hsl('night-background', '220 15% 8%') }};
        --color-background-secondary: {{ $hsl('night-background-secondary', '215 15% 12%') }};
        @foreach($charts($prefix) as $i => $chart)
        --color-chart-{{ $i }}: {{ $chart }};
        @endforeach

        @if($light)
        --color-success: 152 80% 24%;
        --color-error: 355 75% 40%;
        --color-warning: 30 90% 29%;
        --color-inactive: 215 12% 38%;
        --color-info: 208 90% 34%;
        @else
        --color-success: 152 65% 52%;
        --color-error: 355 85% 66%;
        --color-warning: 38 92% 60%;
        --color-inactive: 215 10% 68%;
        --color-info: 200 100% 64%;
        @endif

        /* V2's customer dashboard presentation; the extension supplies neutral defaults. */
        --pw-dash-card-radius: 22px;
        --pw-dash-card-padding: 22px 24px;
        --pw-dash-card-border: 1px solid hsl(var(--color-neutral));
        --pw-dash-watch-background: radial-gradient(ellipse at 100% 0%, color-mix(in srgb, hsl(var(--color-primary)) 18%, hsl(var(--color-background-secondary))), hsl(var(--color-background-secondary)) 70%);
        --pw-dash-shortcut-border: 1px solid hsl(var(--color-neutral));
        --pw-dash-shortcut-transition: transform .15s, border-color .15s;
        --pw-dash-shortcut-hover-border: hsl(var(--color-primary) / .6);
        --pw-dash-shortcut-hover-transform: translateY(-2px);
    }
    @endforeach
</style>
