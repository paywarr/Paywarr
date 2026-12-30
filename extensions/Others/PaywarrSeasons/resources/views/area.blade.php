@php
    use Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages\SeasonsEffects as Area;
    use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;

    $may = $this->maySet();
    $names = array_map(fn ($effect) => Area::name($effect), array_combine(array_keys(PaywarrSeasons::EFFECTS), array_keys(PaywarrSeasons::EFFECTS)));
    $icon = fn (string $effect) => Area::LOOKS[$effect][0] ?? '–';
@endphp
<x-filament-panels::page>
    @include('paywarr-seasons::assets')
    <div class="se" x-data="seasonsArea(@js(['names' => $names, 'auto' => $now['auto'], 'planned' => $now['planned']['effect'] ?? null, 'none' => __('No effect'), 'todayWords' => __('Today'), 'address' => route('home')]), $wire.$entangle('tab'))" x-on:keydown.escape="look = null">
        <x-filament::tabs :label="__('Seasons')">
            @foreach (Area::TABS as $id => [$label, $sign])
                <x-filament::tabs.item :icon="$sign" :alpine-active="'tab === \'' . $id . '\''" x-on:click="tab = '{{ $id }}'">{{ __($label) }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>

        <div class="se-main">
            {{-- What shows now, and what decides it --}}
            <div class="se-panel" x-show="tab === 'overview'" @if ($tab !== 'overview') x-cloak @endif>
                <section class="se-now" data-effect="{{ $now['effect'] }}">
                    <span class="se-tile" aria-hidden="true">{{ $icon($now['effect']) }}</span>
                    <div><p>{{ __('In the shop now') }}</p><h2>{{ Area::name($now['effect']) }}</h2>
                        <p>{{ $now['planned'] ? __('Planned: :name', ['name' => ($now['planned']['name'] ?? '') ?: Area::name($now['effect'])]) . '. ' . __('Until :time.', ['time' => $now['until']]) : ($saved['effect'] === 'auto' ? __('Automatic, by date') : ($saved['effect'] === 'off' ? __('Effects are off, and nothing is planned for now.') : __('Chosen for the whole year'))) }}</p></div>
                </section>

                <section class="se-box"><h3>{{ __('What decides') }}</h3>
                    <p class="se-hint">{{ __('The first in this list that has an effect wins.') }}</p>
                    <ol class="se-order">
                        <li @class(['is-on' => $now['planned']])><div><b>{{ __('A planned effect') }}</b><span>{{ $now['planned'] ? (($now['planned']['name'] ?? '') ?: Area::name($now['planned']['effect'])) : ($next ? __('None now. Next: :name, :time', ['name' => ($next['name'] ?? '') ?: Area::name($next['effect']), 'time' => $day((int) $next['starts'], 'LL')]) : __('Nothing planned')) }}</span></div>@if ($now['planned'])<em>{{ __('Decides now') }}</em>@endif</li>
                        <li @class(['is-on' => !$now['planned'] && $now['effect'] !== ''])><div><b>{{ __('The usual effect') }}</b><span>{{ ['auto' => __('Automatic, by date'), 'off' => __('Off')][$saved['effect']] ?? __('The whole year') }}{{ $now['usual'] !== '' ? ': ' . Area::name($now['usual']) : '' }}</span></div>@if (!$now['planned'] && $now['effect'] !== '')<em>{{ __('Decides now') }}</em>@endif</li>
                    </ol>
                    <p class="se-hint">{{ __('People who turned effects off, or ask their device for less motion, never see any of them.') }}</p>
                </section>

                <section class="se-box"><h3>{{ __('Coming up') }}</h3>
                    @if ($coming)
                        <ul class="se-list">@foreach ($coming as $item)
                            <li><button type="button" x-on:click="show('{{ $item['effect'] ?: 'none' }}', @js($item['day']))"><span class="se-tile" data-effect="{{ $item['effect'] }}" aria-hidden="true">{{ $icon($item['effect']) }}</span><span><b>{{ Area::name($item['effect']) }}</b><small>{{ $item['why'] }}</small></span><time datetime="{{ $item['date'] }}">{{ $item['day'] }}</time></button></li>
                        @endforeach</ul>
                    @else<p class="se-hint">{{ __('No changes in the coming year.') }}</p>@endif
                </section>

                <section class="se-box"><h3>{{ __('More in Seasons') }}</h3>
                    <ul class="se-list">@foreach ($more as [$sign, $name, $state, $page])
                        <li><a href="{{ $page::getUrl() }}" wire:navigate><span class="se-tile" aria-hidden="true"><x-filament::icon :icon="$sign" /></span><span><b>{{ $name }}</b><small>{{ $state }}</small></span><x-filament::icon icon="ri-arrow-right-s-line" /></a></li>
                    @endforeach</ul>
                </section>
            </div>

            {{-- The usual effect: by date, one of them, or none --}}
            <div class="se-panel" x-show="tab === 'effects'" @if ($tab !== 'effects') x-cloak @endif>
                <fieldset class="se-modes" @disabled(!$may)><legend>{{ __('The usual effect') }}</legend>
                    @foreach (['auto' => ['ri-calendar-check-line', __('Automatic'), __('Follows the calendar through the year.')], 'one' => ['ri-pushpin-line', __('One effect'), __('The same one until you change it.')], 'off' => ['ri-forbid-line', __('Off'), __('Only planned effects show.')]] as $mode => [$sign, $name, $about])
                        <label><input type="radio" name="se-mode" value="{{ $mode }}" x-bind:checked="mode === '{{ $mode }}'" x-on:change="choose('{{ $mode }}')"><x-filament::icon :icon="$sign" /><b>{{ $name }}</b><small>{{ $about }}</small></label>
                    @endforeach
                </fieldset>
                <p class="se-hint" x-text="mode === 'one' ? @js(__('Choose the effect. The preview shows it at once.')) : @js(__('Look at an effect in the preview, or plan it for a period.'))"></p>
                <ul class="se-gallery">
                    @foreach (PaywarrSeasons::EFFECTS as $effect => $words)
                        <li data-effect="{{ $effect }}" x-bind:data-on="shown === '{{ $effect }}'"><button type="button" x-bind:aria-pressed="shown === '{{ $effect }}'" x-on:click="pick('{{ $effect }}')">
                            <span class="se-tile" aria-hidden="true">{{ $icon($effect) }}</span><b>{{ Area::name($effect) }}</b><span>{{ Area::falls($effect) }}</span><small>{{ __(Area::LOOKS[$effect][1]) }}</small></button></li>
                    @endforeach
                </ul>
            </div>

            {{-- Planned effects, and the year they are part of --}}
            <div class="se-panel" x-show="tab === 'schedule'" @if ($tab !== 'schedule') x-cloak @endif>
                <section class="se-box se-plain"><header><div><h3>{{ __('Planned effects') }}</h3><p class="se-hint">{{ __('An effect for a period: a birthday, a sale, a weekend with snow. It comes before the usual effect, which is back by itself afterwards. When two overlap, the one that started last shows.') }}</p></div>{{ $this->newAction }}</header>
                    {{ $this->table }}
                </section>
                <section class="se-box"><header><div><h3>{{ __('The next twelve months') }}</h3><p class="se-hint">{{ __('As it is saved now. Press a day to see it in the preview.') }}</p></div>
                    <label class="se-date"><span>{{ __('Go to a date') }}</span><input type="date" min="{{ array_key_first(reset($months)) }}" max="{{ array_key_last(end($months)) }}" x-on:change="day($event.target.value)"></label></header>
                    <div class="se-year" x-ref="year" x-on:click="$event.target.dataset.day && day($event.target.dataset.day)">
                        @foreach ($months as $days)
                            @php($first = array_key_first($days))
                            <figure><figcaption>{{ \Illuminate\Support\Str::ucfirst($day($first, 'MMMM')) }}@if ($loop->first || str_ends_with($first, '-01-01')) <small>{{ substr($first, 0, 4) }}</small>@endif</figcaption>
                                <div role="img" aria-label="{{ collect($days)->map(fn ($one) => Area::name($one['effect']) . ' (' . $one['why'] . ')')->unique()->implode(', ') }}">
                                    @foreach ($days as $date => $one)<i data-day="{{ $date }}" data-effect="{{ $one['effect'] }}" data-say="{{ $day($date, 'LL') }} · {{ $one['why'] }}" @if ($one['planned']) data-planned @endif @if ($date === $now['date']) data-today @elseif ($date < $now['date']) data-past @endif @if ($loop->first) style="grid-column-start:{{ (int) (new DateTime($date))->format('N') }}" @endif title="{{ $day($date, 'LL') }}: {{ Area::name($one['effect']) }}">{{ (int) substr($date, 8) }}</i>@endforeach
                                </div></figure>
                        @endforeach
                    </div>
                    <ul class="se-key">@foreach ($names as $effect => $name)<li><i data-effect="{{ $effect }}"></i>{{ $name }}</li>@endforeach<li><i data-planned></i>{{ __('Planned') }}</li></ul>
                </section>
            </div>

            {{-- How it looks and where --}}
            <div class="se-panel" x-show="tab === 'settings'" @if ($tab !== 'settings') x-cloak @endif>
                <section class="se-box">{{ $this->form }}</section>
                <section class="se-box se-row"><div><h3>{{ __('Turn all of Seasons off') }}</h3><p class="se-hint">{{ __('Also the Christmas calendar, event cards and votes. What you have set is kept.') }}</p></div>
                    <x-filament::button tag="a" color="gray" :href="$module" wire:navigate>{{ __('Open the module') }}</x-filament::button></section>
            </div>

            @if ($may)
                <div class="se-save" x-show="dirty" x-cloak role="status"><span>{{ __('Not saved yet. The preview shows your changes.') }}</span>
                    <x-filament::button color="gray" x-on:click="undo()">{{ __('Undo') }}</x-filament::button>
                    <x-filament::button wire:click="store">{{ __('Save') }}</x-filament::button></div>
            @endif
        </div>

        <aside class="se-look" aria-label="{{ __('Preview') }}">
            <header><div><b x-text="names[shown] ?? none">{{ Area::name($now['effect']) }}</b><small x-text="say ?? todayWords">{{ __('Today') }}</small></div>
                <button type="button" class="se-link" x-show="look !== null" x-cloak x-on:click="look = say = null">{{ __('Back to today') }}</button></header>
            <div class="se-desk" x-ref="desk" wire:ignore><iframe x-ref="frame" title="{{ __('Your shop with the effect') }}" tabindex="-1" x-bind:src="address + '?seasons-preview=' + (first || 'none')" x-bind:style="size" x-on:load="loaded = $event.target.contentWindow"></iframe></div>
            <footer>
                <x-filament::icon-button color="gray" icon="ri-pause-line" :label="__('Stop the motion')" x-show="playing" x-on:click="playing = false" />
                <x-filament::icon-button color="gray" icon="ri-play-line" :label="__('Play')" x-show="! playing" x-cloak x-on:click="playing = true" />
                <div role="group" aria-label="{{ __('Width') }}" class="se-width">@foreach (['390' => ['ri-smartphone-line', __('Phone')], '1280' => ['ri-computer-line', __('Computer')]] as $wide => [$sign, $name])<button type="button" x-bind:aria-pressed="width === {{ $wide }}" x-on:click="width = {{ $wide }}" aria-label="{{ $name }}" title="{{ $name }}"><x-filament::icon :icon="$sign" /></button>@endforeach</div>
                @if ($this->newAction->isVisible())<button type="button" class="se-link" x-show="shown" x-on:click="plan()">{{ __('Plan this effect') }}</button>@endif
            </footer>
        </aside>
    </div>
</x-filament-panels::page>
