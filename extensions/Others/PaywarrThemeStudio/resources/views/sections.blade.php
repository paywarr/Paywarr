{{-- The parts of a page in their order. Dragging uses Filament's own sorting; the buttons do the same from the keyboard. --}}
@php($name = $getName())
@php($parts = $getParts())
@php($shown = array_keys(array_filter($parts, fn ($part) => $part['shown'])))
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <ul class="ts-parts" x-sortable x-on:end.stop="$wire.arrange(@js($name), $event.target.sortable.toArray().filter((part) => @js($shown).includes(part)))">
        @foreach($parts as $key => $part)
        @php($at = array_search($key, $shown, true))
        <li wire:key="{{ $name }}-{{ $key }}" x-sortable-item="{{ $key }}" data-part="{{ $key }}" @class(['ts-part', 'is-off' => !$part['shown']]) x-bind:class="{ 'is-pointed': pointed === @js($key) }">
            <span class="ts-grip" x-sortable-handle aria-hidden="true">@svg('ri-draggable')</span>
            <span class="ts-part-name">{{ __($part['label']) }}</span>
            @if($part['shown'])
            <button type="button" wire:click="arrange(@js($name), @js(\Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages\ThemeStudio::moved($shown, $at, -1)))" @disabled($at === 0) aria-label="{{ __('Move up') }}: {{ __($part['label']) }}">@svg('ri-arrow-up-line')</button>
            <button type="button" wire:click="arrange(@js($name), @js(\Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages\ThemeStudio::moved($shown, $at, 1)))" @disabled($at === count($shown) - 1) aria-label="{{ __('Move down') }}: {{ __($part['label']) }}">@svg('ri-arrow-down-line')</button>
            @endif
            @unless($part['kept'])
            <button type="button" wire:click="arrange(@js($name), @js(array_values($part['shown'] ? array_diff($shown, [$key]) : [...$shown, $key])))" aria-label="{{ __($part['shown'] ? 'Hide' : 'Show') }}: {{ __($part['label']) }}">@svg($part['shown'] ? 'ri-eye-line' : 'ri-eye-off-line')</button>
            @endunless
        </li>
        @endforeach
    </ul>
</x-dynamic-component>
