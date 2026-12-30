<div class="c-page c-hub is-gallery" x-data="{ words: '', plain: (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''), fits(el) { return this.plain(el.textContent).includes(this.plain(this.words.trim())) } }">
    @php use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Integrations; use Paymenter\Extensions\Others\PaywarrConsole\Directory; @endphp
    <header class="c-head"><div><a class="c-back" href="{{ Integrations::getUrl() }}" wire:navigate><x-filament::icon icon="ri-arrow-left-line" />{{ __('Integration Center') }}</a><h1>{{ __('Add integration') }}</h1><p>{{ __('Choose what to connect. The next pages ask only for what it needs.') }}</p></div>
        <label class="c-setup-find"><x-filament::icon icon="ri-search-line" /><span class="c-sr">{{ __('Find an integration') }}</span><input type="search" x-model="words" placeholder="{{ __('Find an integration') }}" autocomplete="off"></label></header>
    @foreach ($gallery as $key => $offers)
        <section class="c-pick" data-group="{{ $key }}" x-show="!words.trim() || [...$el.querySelectorAll('li')].some((li) => fits(li))"><h2>{{ __(Directory::GROUPS[$key]) }}</h2><ul>
            @foreach ($offers as $offer)
                <li x-show="!words.trim() || fits($el)"><a href="{{ $offer['url'] }}" wire:navigate><span class="c-hub-icon"><x-filament::icon :icon="$offer['icon']" /></span><strong>{{ $offer['name'] }}</strong><span>{{ $offer['about'] }}</span>
                    @if ($offer['have'])<small>{{ $offer['several'] ? trans_choice('{1} You have one. Add another|[2,*] You have :count. Add another', $offer['have']) : __('Already set up. Open it') }}</small>@endif</a></li>
            @endforeach</ul></section>
    @endforeach
    <p class="c-empty" x-cloak x-show="words.trim() && ![...$root.querySelectorAll('.c-pick li')].some((li) => fits(li))">{{ __('Nothing here has that name. An extension can add its own integrations.') }}</p>
</div>
