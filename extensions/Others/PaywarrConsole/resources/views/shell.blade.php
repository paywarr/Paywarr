@php
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;
    use Paymenter\Extensions\Others\PaywarrConsole\Map;
    use Paymenter\Extensions\Others\PaywarrConsole\Prefs;
    use Paymenter\Extensions\Others\PaywarrConsole\Shell;
    $makes = Map::creatable();
    $livewire ??= null;
    $scopes = $livewire?->getRenderHookScopes();
    $goals = Map::goals();
    [$goalId, $itemId, $place, $itself] = Map::current();
    $goal = $goals[$goalId] ?? null;
    $here = $goal['items'][$itemId] ?? null;
    $lone = !$goal || count($goal['items']) < 2;
    $index = [];
    foreach ($makes as $make) {
        $index[] = ['g' => __('New'), 't' => $make['label'], 'w' => mb_strtolower('new create add ' . $make['label']), 'u' => $make['url']];
    }
    foreach ($goals as $id => $entry) {
        foreach ($entry['items'] as $item) {
            foreach ($item['pages'] as $page) {
                $index[] = ['g' => implode(' / ', array_unique([$entry['label'], $item['label']])), 't' => $page['label'], 'w' => mb_strtolower($page['words'] . ' ' . $entry['label'] . ' ' . $item['label']), 'u' => $page['url']];
            }
        }
    }
    $accent = Shell::accent();
    $title = trim(strip_tags((string) ($livewire?->getTitle() ?? '')));
@endphp
@push('styles')
        {{-- After Filament's own: the page may reach the screen's edges, and console.css keeps everything off the notch and the home bar. --}}
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <link rel="stylesheet" href="{{ Shell::asset('console.css') }}">
    <script @if ($nonce = \Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ $nonce }}" @endif>
        (() => { const r = document.documentElement; r.dataset.theme = @js(Prefs::get('theme')); r.dataset.density = @js(Shell::density()); r.dataset.effects = @js(Prefs::get('effects')); const accent = @js($accent); if (accent) { r.dataset.accent = ''; r.style.setProperty('--c-pick', accent) } try { localStorage.setItem('filament:theme:mode', r.dataset.theme); if ([null, 'null'].includes(localStorage.getItem('collapsedGroups'))) localStorage.setItem('collapsedGroups', '[]') /* set up by Filament's own sidebar otherwise */ } catch (e) {} })()
    </script>
    <script defer data-navigate-track src="{{ Shell::asset('console.js') }}"></script>
@endpush
<x-filament-panels::layout.base :livewire="$livewire" class="c-body">
    <div class="c-shell {{ $lone ? '' : 'has-places' }}" data-console data-c-more="{{ __('Read more') }}" data-c-less="{{ __('Show less') }}">
        <a class="c-skip" href="#fi-main-content">{{ __('filament-panels::layout.skip_to_content.label') }}</a>

        <nav class="c-rail" aria-label="{{ __('Areas') }}">
            <a class="c-mark" href="{{ url('/admin') }}" wire:navigate aria-label="{{ config('app.name') }}">
                <svg viewBox="0 0 32 32" aria-hidden="true"><path d="M6 26V6h11a7 7 0 0 1 0 14H12"/><path d="M12 20v6" class="is-dot"/></svg>
            </a>
            <ul>
                @foreach ($goals as $id => $entry)
                    @php($waiting = collect($entry['items'])->contains(fn ($item) => $item['badge'] !== null && in_array($item['tone'], ['danger', 'warning'], true)))
                    <li @class(['is-low' => in_array($id, Map::LOW, true)])><a href="{{ head($entry['items'])['url'] }}" wire:navigate @class(['is-on' => $id === $goalId]) @if ($id === $goalId) aria-current="true" @endif>
                        <x-filament::icon :icon="$entry['icon']" /><span>{{ $entry['label'] }}</span>@if ($waiting)<i class="c-ping"><span class="c-sr">{{ __('Something waits here') }}</span></i>@endif
                    </a></li>
                @endforeach
            </ul>
        </nav>

        @unless ($lone)
            <nav class="c-places" aria-label="{{ $goal['label'] }}">
                <p class="c-places-title">{{ $goal['label'] }}</p>
                <ul>
                    @foreach ($goal['items'] as $id => $item)
                        <li><a href="{{ $item['url'] }}" wire:navigate @class(['is-on' => $id === $itemId]) @if ($id === $itemId) aria-current="{{ $itself && $place['url'] === $item['url'] ? 'page' : 'true' }}" @endif>
                            <span>{{ $item['label'] }}</span>@if ($item['badge'])<b data-tone="{{ $item['tone'] }}">{{ $item['badge'] }}</b>@endif
                        </a></li>
                    @endforeach
                </ul>
            </nav>
        @endunless

        <div class="c-main">
            <header class="c-top">
                <p class="c-crumb">
                    <button type="button" class="c-menu" data-c-sheet aria-label="{{ __('All pages') }}"><x-filament::icon icon="ri-menu-2-line" /></button>
                    @if ($goal)<span>{{ $goal['label'] }}</span>@endif
                    @if ($here && $here['label'] !== $goal['label'])<a href="{{ $here['url'] }}" wire:navigate>{{ $here['label'] }}</a>@endif
                    <button type="button" class="c-star" data-c-star data-title="{{ $place['label'] ?? $title }}" aria-pressed="false" aria-label="{{ __('Keep this page in your shortcuts') }}"><x-filament::icon icon="ri-star-line" /></button>
                </p>
                <div class="c-stars" data-c-stars role="group" aria-label="{{ __('Your shortcuts') }}"></div>
                @if ($makes)<div class="c-me c-new" x-data="{ open: false }" x-on:keydown.escape="if (open) { open = false; $root.querySelector('button').focus() }" x-on:click.outside="open = false"><button type="button" class="c-button is-main" aria-label="{{ __('New') }}" x-on:click="open = ! open" x-bind:aria-expanded="open"><x-filament::icon icon="ri-add-line" /><span>{{ __('New') }}</span></button>
                    <div class="c-pop" x-show="open" x-cloak x-transition.opacity.duration.120ms>@foreach ($makes as $make)<a href="{{ $make['url'] }}" wire:navigate><x-filament::icon :icon="$make['icon']" />{{ $make['label'] }}</a>@endforeach</div></div>@endif
                <button type="button" class="c-find" data-c-palette aria-label="{{ __('Search or jump to') }}"><x-filament::icon icon="ri-search-line" /><span>{{ __('Search or jump to') }}</span><kbd>⌘K</kbd></button>
                {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_BEFORE) }}
                <div class="c-me" x-data="{ open: false }" x-on:keydown.escape="if (open) { open = false; $root.querySelector('button').focus() }" x-on:click.outside="open = false">
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-label="{{ __('Your menu') }}">@include('paywarr-console::parts.face', ['user' => auth()->user()])</button>
                    <div class="c-pop" x-show="open" x-cloak x-transition.opacity.duration.120ms>
                        <p><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small></p>
                        <div role="group" aria-label="{{ __('Appearance') }}" class="c-seg">@foreach (['light' => __('Light'), 'dark' => __('Dark'), 'system' => __('Auto')] as $mode => $label)<button type="button" data-c-theme="{{ $mode }}">{{ $label }}</button>@endforeach</div>
                        <div role="group" aria-label="{{ __('Density') }}" class="c-seg">@foreach (['comfortable' => __('Roomy'), 'compact' => __('Compact')] as $mode => $label)<button type="button" data-c-density="{{ $mode }}">{{ $label }}</button>@endforeach</div>
                        <div role="group" aria-label="{{ __('Effects') }}" class="c-seg">@foreach (['full' => __('Light and motion'), 'calm' => __('Calm')] as $mode => $label)<button type="button" data-c-effects="{{ $mode }}">{{ $label }}</button>@endforeach</div>
                        <div role="group" aria-label="{{ __('Language') }}" class="c-seg">@foreach (\Paymenter\Extensions\Others\PaywarrConsole\Words::LANGUAGES as $code => $label)<button type="button" lang="{{ $code }}" data-c-language="{{ $code }}" aria-pressed="{{ app()->getLocale() === $code ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
                        <label class="c-tint"><span>{{ __('Accent color') }}</span><input type="color" data-c-accent value="{{ preg_match('/^#[0-9a-f]{6}$/i', (string) $accent) ? $accent : '#b9501f' }}"><button type="button" data-c-accent-clear>{{ __('Standard') }}</button></label>
                        <a href="{{ url('/') }}"><x-filament::icon icon="ri-store-2-line" />{{ __('Open the shop') }}</a>
                        <a href="?shell=classic"><x-filament::icon icon="ri-arrow-go-back-line" />{{ __('Classic admin') }}</a>
                        <form method="post" action="{{ filament()->getLogoutUrl() ?? url('/admin/logout') }}">@csrf<button type="submit"><x-filament::icon icon="ri-logout-box-r-line" />{{ __('Sign out') }}</button></form>
                    </div>
                </div>
                {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_AFTER) }}
            </header>
            @if ($itself && count($here['pages']) > 1)
                <nav class="c-tabs" aria-label="{{ $here['label'] }}">
                    @foreach ($here['pages'] as $page)
                        <a href="{{ $page['url'] }}" wire:navigate @if ($page['route'] === $place['route']) aria-current="page" @endif>{{ $page['label'] }}@if ($page['badge'])<b data-tone="{{ $page['tone'] }}">{{ $page['badge'] }}</b>@endif</a>
                    @endforeach
                </nav>
            @endif
            {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_BEFORE, scopes: $scopes) }}
            <main id="fi-main-content" tabindex="-1" aria-label="{{ $place['label'] ?? $title }}" class="c-content fi-main">
                {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_START, scopes: $scopes) }}
                {{ $slot }}
                {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_END, scopes: $scopes) }}
            </main>
            {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_AFTER, scopes: $scopes) }}
            <footer class="c-foot">{{ FilamentView::renderHook(PanelsRenderHook::FOOTER, scopes: $scopes) }}</footer>
        </div>

        {{-- Phone: the four most used areas, and everything else one tap away. --}}
        <nav class="c-bar" aria-label="{{ __('Areas') }}">
            @foreach (Map::bar() as $id)
                @php($entry = $goals[$id])
                <a href="{{ head($entry['items'])['url'] }}" wire:navigate @class(['is-on' => $id === $goalId]) @if ($id === $goalId) aria-current="true" @endif><x-filament::icon :icon="$entry['icon']" /><span>{{ $entry['label'] }}</span></a>
            @endforeach
            <button type="button" data-c-sheet><x-filament::icon icon="ri-apps-2-line" /><span>{{ __('All') }}</span></button>
        </nav>
        <dialog class="c-sheet" data-c-sheet-dialog aria-label="{{ __('All pages') }}">
            <header><strong>{{ __('All pages') }}</strong><button type="button" data-c-close aria-label="{{ __('Close') }}"><x-filament::icon icon="ri-close-line" /></button></header>
            <div>@foreach ($goals as $entry)<section><h2><x-filament::icon :icon="$entry['icon']" />{{ $entry['label'] }}</h2><ul>@foreach ($entry['items'] as $item)<li><a href="{{ $item['url'] }}" wire:navigate>{{ $item['label'] }}@if ($item['badge'])<b data-tone="{{ $item['tone'] }}">{{ $item['badge'] }}</b>@endif</a></li>@endforeach</ul></section>@endforeach</div>
        </dialog>
        <script type="application/json" data-c-prefs>{!! json_encode(['stars' => Prefs::get('stars'), 'theme' => Prefs::get('theme'), 'density' => Shell::density(), 'effects' => Prefs::get('effects'), 'accent' => $accent], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/json" data-c-index>{!! json_encode($index, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        @livewire('paywarr-console-palette')
        {{ FilamentView::renderHook(PanelsRenderHook::LAYOUT_END, scopes: $scopes) }}
    </div>
</x-filament-panels::layout.base>
