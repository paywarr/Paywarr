{{-- Theme Studio over the whole window: the bar, the design's fields, and the shop's own pages with the values in them. --}}
@php($when = fn (int $at) => \Illuminate\Support\Carbon::createFromTimestamp($at)->timezone(config('app.timezone'))->locale(app()->getLocale())->isoFormat('D. MMM, LT'))
<div class="ts" x-data="themeStudio(@js($setup))" x-on:keydown.window="keys($event)" x-on:beforeunload.window="if (dirty) $event.preventDefault()">
    @include('paywarr-theme-studio::assets')
    <header class="ts-bar">
        <a class="ts-icon" href="{{ filament()->getUrl() }}" aria-label="{{ __('Close Theme Studio') }}" title="{{ __('Close Theme Studio') }}">@svg('ri-arrow-left-line')</a>
        <h1>{{ __('Theme Studio') }}</h1>
        <label class="ts-pick"><span class="sr-only">{{ __('Design') }}</span>
            <select x-on:change="leave($event)" aria-label="{{ __('Design') }}">@foreach($designs as $directory => $name)<option value="{{ $directory }}" @selected($directory === $this->design)>{{ $name }}</option>@endforeach</select>
        </label>
        <p class="ts-state" data-state="{{ $changes ? ($draft ? 'draft' : 'new') : 'published' }}" role="status">
            <b x-show="dirty" x-cloak>{{ __('Not saved') }}</b>
            <b x-show="!dirty">{{ __($changes ? 'Draft' : ($draft ? 'Draft without changes' : 'Published')) }}</b>
            <span>{{ $changes ? trans_choice('{1} :count change customers don\'t see|[2,*] :count changes customers don\'t see', count($changes)) : __($active ? 'This is what customers see' : 'The shop uses another design') }}</span>
        </p>
        @if($this::allowsStudio('edit') && $this::allowsStudio('preview') && \Paymenter\Extensions\Others\PaywarrThemeStudio\Designs::supportsLayout($this->design))
            <a href="{{ $this::getUrl(['studio' => 'storyline', 'design' => $this->design]) }}" x-show="!dirty">{{ __('Storyline') }}</a>
        @endif
        <span class="ts-gap"></span>
        <div class="ts-set" role="group" aria-label="{{ __('Width') }}">
            @foreach([390 => ['Phone', 'ri-smartphone-line'], 820 => ['Tablet', 'ri-tablet-line'], 1440 => ['Computer', 'ri-computer-line']] as $width => [$name, $icon])
            <button type="button" x-on:click="width = {{ $width }}" x-bind:aria-pressed="width === {{ $width }}" aria-label="{{ __($name) }}" title="{{ __($name) }}">@svg($icon)</button>
            @endforeach
        </div>
        <div class="ts-set" role="group" aria-label="{{ __('Steps') }}">
            <button type="button" wire:click="undo" @disabled($this->at === 0) aria-label="{{ __('Undo') }}" title="{{ __('Undo') }} (Ctrl+Z)">@svg('ri-arrow-go-back-line')</button>
            <button type="button" wire:click="undo(1)" @disabled($this->at >= count($this->steps) - 1) aria-label="{{ __('Redo') }}" title="{{ __('Redo') }} (Ctrl+Shift+Z)">@svg('ri-arrow-go-forward-line')</button>
        </div>
        <div class="ts-actions">@foreach($this->getCachedHeaderActions() as $action){{ $action }}@endforeach</div>
    </header>

    <aside class="ts-panel" x-bind:class="{ 'is-open': !looking }" aria-label="{{ __('Settings') }}">
        <div class="ts-tabs" role="group" aria-label="{{ __('Settings') }}">
            <button type="button" x-on:click="tab = 'design'" x-bind:aria-pressed="tab === 'design'">{{ __('Design') }}</button>
            <button type="button" x-on:click="tab = 'changes'" x-bind:aria-pressed="tab === 'changes'">{{ __('Changes') }} @if($changes)<i>{{ count($changes) }}</i>@endif</button>
            <button type="button" x-on:click="tab = 'history'" x-bind:aria-pressed="tab === 'history'">{{ __('History') }}</button>
        </div>
        @if($unreadable)
        <div class="ts-warn" role="alert"><strong>{{ __('Hard to read. Change these before you publish:') }}</strong><ul>@foreach($unreadable as $pair)<li>{{ $pair }}</li>@endforeach</ul></div>
        @endif

        <div class="ts-body" x-show="tab === 'design'">
            <label class="ts-search">@svg('ri-search-line')<span class="sr-only">{{ __('Find a setting') }}</span><input type="search" x-model="search" x-on:input="group = part = null" placeholder="{{ __('Find a setting') }}"></label>
            <div x-show="!group && !part && !search">
                @foreach([true, false] as $own)
                <h2>{{ __($own ? 'One page' : 'Every page') }}</h2>
                <ul class="ts-groups">
                    @foreach($groups as $key => $group)
                    @if((bool) $group['page'] === $own)
                    <li><button type="button" data-group="{{ $key }}" x-on:click="enter(@js($key), @js($group['page']))" @if($group['page']) x-bind:data-now="page === @js($group['page'])" @endif>
                        @svg($group['page'] ? 'ri-pages-line' : $group['icon']) {{ $group['label'] }}
                        @if($count = count(array_filter($this->changed, fn ($name) => $setup['fields'][$name]['group'] === $key)))<i>{{ $count }}</i>@endif
                        @svg('ri-arrow-right-s-line', 'ts-go')
                    </button></li>
                    @endif
                    @endforeach
                </ul>
                @endforeach
            </div>
            <div class="ts-head" x-show="group || part" x-cloak>
                <button type="button" class="ts-icon" x-on:click="group = part = null" aria-label="{{ __('All settings') }}">@svg('ri-arrow-left-s-line')</button>
                <h2 x-ref="heading" tabindex="-1" x-text="part ? label(part) : groups[group]"></h2>
                <button type="button" class="ts-back" x-on:click="$wire.back(names())">{{ __('Reset these') }}</button>
            </div>
            <div class="ts-fields" x-ref="fields">{{ $this->form }}</div>
            <p class="ts-none" x-show="(search || part) && !names().length" x-cloak>{{ __('No setting has that name in this design.') }}</p>
        </div>

        <div class="ts-body" x-show="tab === 'changes'" x-cloak>
            @if($changes)
            <p>{{ __('These are not as published. Customers see them when you publish.') }}</p>
            <ul class="ts-list">
                @foreach($changes as $name => $label)
                <li wire:key="change-{{ $name }}"><button type="button" x-on:click="edit(@js($name))"><b>{{ $label }}</b><small>{{ $groups[$setup['fields'][$name]['group']]['label'] }}</small></button></li>
                @endforeach
            </ul>
            @else
            <p class="ts-none">{{ __('Nothing is changed. What you change is listed here until you publish it.') }}</p>
            @endif
            @if($draft)<p class="ts-note">{{ __('Draft saved :time', ['time' => $when($draft['at'])]) }}@if($draft['by']), {{ $draft['by'] }}@endif</p>@endif
        </div>

        <div class="ts-body" x-show="tab === 'history'" x-cloak>
            @if($versions)
            <p>{{ __('Every time the design is published, it is kept here. Using an earlier one puts it in the form; customers get it when you publish.') }}</p>
            <ol class="ts-list">
                @foreach($versions as $number => $version)
                <li wire:key="version-{{ $number }}"><span><b>{{ $version['at'] ? $when($version['at']) : __('Before the first version') }}</b><small>{{ implode(' · ', array_filter([$loop->first ? __('Published now') : '', $version['by'], $version['note']])) }}</small></span>
                    <button type="button" wire:click="useVersion(@js((string) $number))">{{ __('Use') }}</button></li>
                @endforeach
            </ol>
            @else
            <p class="ts-none">{{ __('There is no earlier version yet. The first one is kept when you publish.') }}</p>
            @endif
        </div>
    </aside>

    <section class="ts-stage" aria-label="{{ __('Preview') }}">
        <div class="ts-view">
            <label class="ts-pick"><span>{{ __('Page') }}</span>
                <select x-model="page" aria-label="{{ __('Page') }}">@foreach($pages as $key => $one)<option value="{{ $key }}">{{ $one['name'] }}</option>@endforeach</select>
            </label>
            <div class="ts-set is-words" role="group" aria-label="{{ __('What the preview shows') }}">
                <button type="button" x-on:click="compare = false" x-bind:aria-pressed="!compare">{{ __('Draft') }}</button>
                <button type="button" x-on:click="compare = true" x-bind:aria-pressed="compare">{{ __('Published') }}</button>
            </div>
            <label class="ts-check"><input type="checkbox" x-model="pointing"> {{ __('Click to edit') }}</label>
        </div>
        <div class="ts-desk" x-ref="desk" wire:ignore>
            <div class="ts-frame" x-ref="frame" x-bind:data-width="width" x-bind:style="`width:${width * scale}px;height:${height * scale}px`">
                <div class="ts-box" x-show="box" x-cloak x-bind:style="box && `left:${box.left}px;top:${box.top}px;width:${box.width}px;height:${box.height}px`">
                    <span x-bind:data-under="box?.top < 34"><b x-text="box?.label"></b>
                        <template x-if="box?.section"><span class="ts-move">
                            <button type="button" x-on:click="move(-1)" aria-label="{{ __('Move up') }}">@svg('ri-arrow-up-line')</button>
                            <button type="button" x-on:click="move(1)" aria-label="{{ __('Move down') }}">@svg('ri-arrow-down-line')</button>
                            <button type="button" x-on:click="move(0)" aria-label="{{ __('Hide') }}">@svg('ri-eye-off-line')</button>
                        </span></template>
                    </span>
                </div>
            </div>
        </div>
        <p class="ts-note">{{ __('Only you see this. Links and buttons are off in the preview.') }}</p>
    </section>
    <button type="button" class="ts-switch" x-on:click="looking = !looking" x-text="looking ? @js(__('Settings')) : @js(__('Preview'))"></button>
    <x-filament-actions::modals />
</div>
