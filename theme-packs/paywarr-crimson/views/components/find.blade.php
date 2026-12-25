{{-- Every page of the menu and every service by name. Ctrl or Cmd + K opens it. --}}
@php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
@php($pages = collect($sections)->pluck('links')->flatten(1)->concat($topLinks)->concat($accountLinks)->flatMap(fn ($link) => $link['children'] ?? [] ?: [$link])->filter(fn ($link) => !empty($link['url']) && ($link['condition'] ?? true))
    ->map(fn ($link) => ['name' => $link['name'], 'url' => $link['url'], 'spa' => $link['spa'] ?? true, 'kind' => ''])
    ->concat(collect((require base_path('themes/paywarr/data/overview.php'))()['renewals'])->map(fn ($row) => ['name' => $row['title'], 'url' => $row['url'], 'spa' => true, 'kind' => $row['status']]))->unique(fn ($link) => rtrim($link['url'], '/')))
<div x-data="{
        word: '',
        rows() { return [...$refs.list.querySelectorAll('li:not([hidden]) a')] },
        step(by) { const rows = this.rows(), next = rows.indexOf(document.activeElement) + by; (next < 0 ? $refs.word : rows[Math.min(next, rows.length - 1)])?.focus() },
        show() { if ($refs.find.open) return; this.word = ''; $refs.find.showModal() },
    }" x-on:keydown.window="if (($event.metaKey || $event.ctrlKey) && $event.key.toLowerCase() === 'k') { $event.preventDefault(); show() }">
    <button type="button" class="cr-tool" x-on:click="show()" aria-label="{{ __('Find a page') }}"><x-ri-search-line aria-hidden="true" /></button>
    <dialog class="cr-find" x-ref="find" aria-label="{{ __('Find a page') }}" x-on:click="if ($event.target === $el) $el.close()" x-on:keydown.arrow-down.prevent="step(1)" x-on:keydown.arrow-up.prevent="step(-1)">
        <input type="search" x-ref="word" x-model="word" placeholder="{{ __('Find a page or a service') }}" aria-label="{{ __('Find a page or a service') }}" autocomplete="off" x-on:keydown.enter.prevent="rows()[0]?.click()">
        <ul x-ref="list">@foreach($pages as $page)<li x-bind:hidden="!$el.textContent.toLowerCase().includes(word.trim().toLowerCase())"><a href="{{ $page['url'] }}" @if($page['spa']) wire:navigate @endif>{{ $page['name'] }}<span>{{ $page['kind'] }}</span></a></li>@endforeach</ul>
    </dialog>
</div>
