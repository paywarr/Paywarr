{{-- Every page of the menu by name. Ctrl or Cmd + K opens it. --}}
@php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
@php($pages = collect($sections)->flatMap(fn ($section) => $section['links'])->concat($topLinks)->concat($accountLinks)->flatMap(fn ($link) => empty($link['children']) ? [$link] : $link['children'])
    ->filter(fn ($link) => !empty($link['url']) && ($link['condition'] ?? true))->unique(fn ($link) => rtrim($link['url'], '/')))
<div class="nv-find" x-data="{ word: '', hits() { return [...$refs.pages.querySelectorAll('a')].filter((link) => !link.parentElement.hidden) }, move(by) { const all = this.hits(), at = all.indexOf(document.activeElement) + by; at < 0 ? $refs.word.focus() : all[Math.min(at, all.length - 1)]?.focus() }, open() { this.word = ''; $refs.box.showModal() } }"
    x-on:keydown.window="if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'k') { $event.preventDefault(); open() }">
    <button type="button" x-on:click="open()"><x-ri-search-line aria-hidden="true" /><span>{{ __('Find a page') }}</span><kbd aria-hidden="true">Ctrl K</kbd></button>
    <dialog x-ref="box" aria-label="{{ __('Find a page') }}" x-on:click="if ($event.target === $el) $el.close()" x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)">
        <input type="search" x-ref="word" x-model="word" autocomplete="off" aria-label="{{ __('Find a page') }}" placeholder="{{ __('Find a page') }}" x-on:keydown.enter.prevent="hits()[0]?.click()">
        <ul x-ref="pages">
            @foreach($pages as $link)
            <li x-bind:hidden="!$el.textContent.toLowerCase().includes(word.trim().toLowerCase())"><a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif>{{ $link['name'] }}</a></li>
            @endforeach
        </ul>
    </dialog>
</div>
