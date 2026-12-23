@php
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;
    use Paymenter\Extensions\Others\PaywarrConsole\Map;
    use Paymenter\Extensions\Others\PaywarrConsole\Shell;
    $livewire ??= null;
    $scopes = $livewire?->getRenderHookScopes();
    $goals = Map::goals();
    [$goalId, $place] = Map::current();
    $goal = $goals[$goalId] ?? null;
    $index = [];
    foreach ($goals as $id => $entry) {
        foreach ($entry['sections'] as $section => $places) {
            foreach ($places as $item) {
                $index[] = ['g' => $entry['label'], 't' => $item['label'], 'w' => mb_strtolower($item['words'] . ' ' . $entry['label'] . ' ' . $section), 'u' => $item['url']];
            }
        }
    }
    $accent = Shell::accent();
    $title = trim(strip_tags((string) ($livewire?->getTitle() ?? '')));
@endphp
@push('styles')
        <link rel="stylesheet" href="{{ Shell::asset('console.css') }}">
    <link rel="stylesheet" href="{{ Shell::asset(Shell::look() . '.css') }}">
    <script @if ($nonce = \Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ $nonce }}" @endif>
        (() => { try { const t = localStorage.getItem('pwc-theme') || 'system'; localStorage.setItem('filament:theme:mode', t);
            document.documentElement.dataset.density = localStorage.getItem('pwc-density') || @js(Shell::density()) } catch (e) {} })()
    </script>
    <script defer data-navigate-track src="{{ Shell::asset('console.js') }}"></script>
@endpush
<x-filament-panels::layout.base :livewire="$livewire" class="c-body look-{{ Shell::look() }}">
    <div class="c-shell {{ $goal && collect($goal['sections'])->flatten(1)->count() > 1 ? 'has-places' : '' }}" data-console @if ($accent) style="--c-accent: {{ $accent }}" @endif>
        <a class="c-skip" href="#fi-main-content">{{ __('filament-panels::layout.skip_to_content.label') }}</a>

        <nav class="c-rail" aria-label="{{ __('Areas') }}">
            <a class="c-mark" href="{{ url('/admin') }}" wire:navigate aria-label="{{ config('app.name') }}">
                <svg viewBox="0 0 32 32" aria-hidden="true"><path d="M6 26V6h11a7 7 0 0 1 0 14H12"/><path d="M12 20v6" class="is-dot"/></svg>
            </a>
            <ul>
                @foreach ($goals as $id => $entry)
                    @php($first = collect($entry['sections'])->flatten(1)->first())
                    @php($waiting = collect($entry['sections'])->flatten(1)->contains(fn ($item) => $item['badge'] !== null && in_array($item['tone'], ['danger', 'warning'], true)))
                    <li @class(['is-low' => $id === 'integrations'])><a href="{{ $first['url'] }}" wire:navigate @class(['is-on' => $id === $goalId]) @if ($id === $goalId) aria-current="true" @endif>
                        <x-filament::icon :icon="$entry['icon']" /><span>{{ $entry['label'] }}</span>@if ($waiting)<i class="c-ping" title="{{ __('Something waits here') }}"></i>@endif
                    </a></li>
                @endforeach
            </ul>
        </nav>

        @if ($goal && collect($goal['sections'])->flatten(1)->count() > 1)
            <nav class="c-places" aria-label="{{ $goal['label'] }}">
                <p class="c-places-title">{{ $goal['label'] }}</p>
                @foreach ($goal['sections'] as $section => $places)
                    @if ($section !== '')<p class="c-places-label">{{ $section }}</p>@endif
                    <ul>
                        @foreach ($places as $item)
                            <li><a href="{{ $item['url'] }}" wire:navigate @class(['is-on' => $place && $place['route'] === $item['route']]) @if ($place && $place['route'] === $item['route']) aria-current="page" @endif>
                                <span>{{ $item['label'] }}</span>@if ($item['badge'])<b data-tone="{{ $item['tone'] }}">{{ $item['badge'] }}</b>@endif
                            </a></li>
                        @endforeach
                    </ul>
                @endforeach
            </nav>
        @endif

        <div class="c-main">
            <header class="c-top">
                <p class="c-crumb">
                    <button type="button" class="c-menu" data-c-sheet aria-label="{{ __('All pages') }}"><x-filament::icon icon="ri-menu-2-line" /></button>
                    @if ($goal)<span>{{ $goal['label'] }}</span>@endif
                    @if ($place && $place['label'] !== ($goal['label'] ?? ''))<a href="{{ $place['url'] }}" wire:navigate>{{ $place['label'] }}</a>@endif
                    <button type="button" class="c-star" data-c-star data-title="{{ $place['label'] ?? $title }}" aria-pressed="false" aria-label="{{ __('Keep this page in your shortcuts') }}"><x-filament::icon icon="ri-star-line" /></button>
                </p>
                <div class="c-stars" data-c-stars role="group" aria-label="{{ __('Your shortcuts') }}"></div>
                <button type="button" class="c-find" data-c-palette><x-filament::icon icon="ri-search-line" /><span>{{ __('Search or jump to') }}</span><kbd>⌘K</kbd></button>
                {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_BEFORE) }}
                <div class="c-me" x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-label="{{ __('Your menu') }}">@include('paywarr-console::parts.face', ['user' => auth()->user()])</button>
                    <div class="c-pop" x-show="open" x-cloak x-transition.opacity.duration.120ms>
                        <p><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small></p>
                        <div role="group" aria-label="{{ __('Appearance') }}" class="c-seg">@foreach (['light' => __('Light'), 'dark' => __('Dark'), 'system' => __('Auto')] as $mode => $label)<button type="button" data-c-theme="{{ $mode }}">{{ $label }}</button>@endforeach</div>
                        <div role="group" aria-label="{{ __('Density') }}" class="c-seg">@foreach (['comfortable' => __('Roomy'), 'compact' => __('Compact')] as $mode => $label)<button type="button" data-c-density="{{ $mode }}">{{ $label }}</button>@endforeach</div>
                        <a href="{{ url('/') }}"><x-filament::icon icon="ri-store-2-line" />{{ __('Open the shop') }}</a>
                        <a href="?shell=classic"><x-filament::icon icon="ri-arrow-go-back-line" />{{ __('Classic admin') }}</a>
                        <form method="post" action="{{ filament()->getLogoutUrl() ?? url('/admin/logout') }}">@csrf<button type="submit"><x-filament::icon icon="ri-logout-box-r-line" />{{ __('Sign out') }}</button></form>
                    </div>
                </div>
                {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_AFTER) }}
            </header>
            {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_BEFORE, scopes: $scopes) }}
            <main id="fi-main-content" tabindex="-1" class="c-content fi-main">
                {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_START, scopes: $scopes) }}
                {{ $slot }}
                {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_END, scopes: $scopes) }}
            </main>
            {{ FilamentView::renderHook(PanelsRenderHook::CONTENT_AFTER, scopes: $scopes) }}
            <footer class="c-foot">{{ FilamentView::renderHook(PanelsRenderHook::FOOTER, scopes: $scopes) }}</footer>
        </div>

        {{-- Phone: the four most used areas, and everything else one tap away. --}}
        <nav class="c-bar" aria-label="{{ __('Areas') }}">
            @foreach (array_slice(array_intersect_key($goals, array_flip(['today', 'customers', 'money', 'support'])), 0, 4) as $id => $entry)
                <a href="{{ collect($entry['sections'])->flatten(1)->first()['url'] }}" wire:navigate @class(['is-on' => $id === $goalId])><x-filament::icon :icon="$entry['icon']" /><span>{{ $entry['label'] }}</span></a>
            @endforeach
            <button type="button" data-c-sheet><x-filament::icon icon="ri-apps-2-line" /><span>{{ __('All') }}</span></button>
        </nav>
        <dialog class="c-sheet" data-c-sheet-dialog aria-label="{{ __('All pages') }}">
            <header><strong>{{ __('All pages') }}</strong><button type="button" data-c-close aria-label="{{ __('Close') }}"><x-filament::icon icon="ri-close-line" /></button></header>
            <div>@foreach ($goals as $entry)<section><h2><x-filament::icon :icon="$entry['icon']" />{{ $entry['label'] }}</h2><ul>@foreach (collect($entry['sections'])->flatten(1) as $item)<li><a href="{{ $item['url'] }}" wire:navigate>{{ $item['label'] }}@if ($item['badge'])<b data-tone="{{ $item['tone'] }}">{{ $item['badge'] }}</b>@endif</a></li>@endforeach</ul></section>@endforeach</div>
        </dialog>
        <script type="application/json" data-c-index>{!! json_encode($index, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        @livewire('paywarr-console-palette')
        {{ FilamentView::renderHook(PanelsRenderHook::LAYOUT_END, scopes: $scopes) }}
    </div>
</x-filament-panels::layout.base>
