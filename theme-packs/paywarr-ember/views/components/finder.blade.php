@props(['links'])
{{-- Every page of the menu by name. Ctrl or Cmd + K opens it. --}}
<div class="em-find" x-data="{ q: '', open() { this.q = ''; $refs.finder.showModal() }, shown() { return [...$refs.found.querySelectorAll('li:not([hidden]) a')] }, step(by) { const all = this.shown(), next = all.indexOf(document.activeElement) + by; next < 0 ? $refs.words.focus() : all[Math.min(next, all.length - 1)]?.focus() } }"
    x-on:keydown.window="if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'k') { $event.preventDefault(); open() }">
    <button type="button" x-on:click="open()" aria-label="{{ __('Find a page') }}"><x-ri-search-line aria-hidden="true" /><span>{{ __('Find a page') }}</span><kbd aria-hidden="true">Ctrl K</kbd></button>
    <dialog x-ref="finder" aria-label="{{ __('Find a page') }}" x-on:click="if ($event.target === $el) $el.close()" x-on:keydown.down.prevent="step(1)" x-on:keydown.up.prevent="step(-1)">
        <input type="search" x-ref="words" x-model="q" autocomplete="off" placeholder="{{ __('Find a page') }}" aria-label="{{ __('Find a page') }}" x-on:keydown.enter.prevent="shown()[0]?.focus(); shown()[0]?.click()">
        <ul x-ref="found">
            @foreach(collect($links)->map(fn ($link) => ['url' => $link['url'] ?? $link['children'][0]['url'] ?? '', 'name' => $link['name'], 'spa' => $link['spa'] ?? true])->filter(fn ($link) => $link['url'] !== '')->unique('url') as $link)
            <li x-bind:hidden="q.trim() !== '' && !$el.textContent.toLowerCase().includes(q.trim().toLowerCase())"><a href="{{ $link['url'] }}" @if($link['spa']) wire:navigate @endif>{{ $link['name'] }}</a></li>
            @endforeach
        </ul>
    </dialog>
</div>
