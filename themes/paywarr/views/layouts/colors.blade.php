{{--
    Paywarr colours. A design has one scheme, light or dark, so the same values apply
    with or without the "dark" class. Same variables as the default theme, plus
    --color-on-primary and --color-tertiary (a third tone).
--}}
@php
    $color = require base_path('themes/paywarr/data/color.php');
    $light = (require base_path('themes/paywarr/data/scheme.php'))();
    $hsl = fn (string $key, string $fallback) => str_replace(',', '', preg_replace('/^hsl\((.+)\)$/', '$1', $color($key) ?: $fallback));
@endphp
<style>
    :root, .dark {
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
</style>
