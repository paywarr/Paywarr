@props(['name'])
<div class="c-me c-extra" x-data="{ open: false }" x-on:keydown.escape="if (open) { open = false; $root.querySelector('button').focus() }" x-on:click.outside="open = false"><button type="button" class="c-button" aria-label="{{ __('More for :name', ['name' => $name]) }}" x-on:click="open = !open" x-bind:aria-expanded="open"><x-filament::icon icon="ri-more-fill" /></button>
    <div class="c-pop" x-show="open" x-cloak x-on:click="open = false" x-transition.opacity.duration.120ms>{{ $slot }}</div></div>
