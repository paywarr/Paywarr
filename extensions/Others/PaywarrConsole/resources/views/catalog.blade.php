<div class="c-page c-catalog">
    @php
        use App\Admin\Resources\CategoryResource; use App\Admin\Resources\ConfigOptionResource; use App\Admin\Resources\ProductResource; use Illuminate\Support\Facades\Storage; use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Catalog;
    @endphp
    <header class="c-head"><div><h1>{{ __('Catalog Studio') }}</h1><p>{{ __('What customers can buy, in the order they see it.') }}</p></div>
        <div class="c-do">
            @if ($show === 'options')
                @if (ConfigOptionResource::canCreate())<button type="button" class="c-button" wire:click="mountAction('set')"><x-filament::icon icon="ri-stack-line" />{{ __('New set') }}</button><a class="c-button is-main" href="{{ ConfigOptionResource::getUrl('create') }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('New option') }}</a>@endif
            @else
                @if (CategoryResource::canCreate())<button type="button" class="c-button" wire:click="mountAction('category')"><x-filament::icon icon="ri-folder-add-line" />{{ __('New category') }}</button>@endif
                @if (ProductResource::canCreate())<a class="c-button is-main" href="{{ ProductResource::getUrl('create') }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('New product') }}</a>@endif
            @endif
        </div></header>
    @if ($see['categories'] && $see['options'])
        <div class="c-chips" role="group" aria-label="{{ __('Show') }}">@foreach (['shop' => __('Categories and products'), 'options' => __('Options and sets')] as $key => $label)<button type="button" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
    @endif
    @if ($drafts !== [])
        <ul class="c-drafts" aria-label="{{ __('Your drafts') }}">@foreach ($drafts as $draft)<li wire:key="draft-{{ $draft['id'] }}"><x-filament::icon icon="ri-draft-line" /><span><strong>{{ $draft['name'] !== '' ? $draft['name'] : __('No name yet') }}</strong> {{ \Carbon\Carbon::createFromTimestamp($draft['at'])->diffForHumans() }}</span><a href="{{ $draft['url'] }}" wire:navigate>{{ __('Continue') }}</a></li>@endforeach</ul>
    @endif
    @if ($show === 'options')
        @if ($sets !== [])
            <section class="c-links-group"><h2>{{ __('Sets') }}</h2><ul>
                @foreach ($sets as $name => $ids)
                    <li wire:key="set-{{ md5($name) }}"><span class="c-hub-icon"><x-filament::icon icon="ri-stack-line" /></span><div class="c-link-what"><h3>{{ $name }}</h3><p>{{ $options->only($ids)->pluck('name')->join(', ') }}</p></div><div class="c-link-how"></div>
                        <div class="c-link-do">@if (ConfigOptionResource::canCreate())<button type="button" class="c-button" x-on:click="$wire.mountAction('set', { set: @js($name) })">{{ __('Edit or use') }}<span class="c-sr"> {{ $name }}</span></button><button type="button" class="c-button" x-on:click="confirm(@js(__('Delete the set? The options stay.'))) && $wire.dropSet(@js($name))">{{ __('Delete') }}<span class="c-sr"> {{ $name }}</span></button>@endif</div></li>
                @endforeach</ul></section>
        @endif
        @if ($options->isEmpty())
            <div class="c-start"><span class="c-hub-icon"><x-filament::icon icon="ri-equalizer-line" /></span><h2>{{ __('No options yet') }}</h2><p>{{ __('An option is something customers choose when they buy, such as more users or more requests. It can cost extra.') }}</p>@if (ConfigOptionResource::canCreate())<a class="c-button is-main" href="{{ ConfigOptionResource::getUrl('create') }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('New option') }}</a>@endif</div>
        @else
            <section class="c-links-group"><h2>{{ __('Options') }}</h2><ul>
                @foreach ($options as $option)
                    @php($reads = $reads[(string) $option->env_variable] ?? null)
                    <li wire:key="option-{{ $option->id }}"><span class="c-hub-icon"><x-filament::icon icon="ri-equalizer-line" /></span>
                        <div class="c-link-what"><h3><a href="{{ ConfigOptionResource::getUrl('edit', ['record' => $option]) }}" wire:navigate>{{ $option->name }}</a></h3><p>{{ $reads ? __($reads['label']) : ($option->env_variable ?: __('Read by staff only')) }}@if ($option->children_count) · {{ trans_choice('{1} One choice|[2,*] :count choices', $option->children_count) }}@endif</p></div>
                        <div class="c-link-how">@if ($option->products->isEmpty())<b class="c-word" data-tone="warn">{{ __('Not used') }}</b>@else<b class="c-word" data-tone="good">{{ trans_choice('{1} One product|[2,*] :count products', $option->products->count()) }}</b><small>{{ \Illuminate\Support\Str::limit($option->products->pluck('name')->join(', '), 40) }}</small>@endif</div>
                        <div class="c-link-do">@if (ConfigOptionResource::canEdit($option))<button type="button" class="c-button" wire:click="mountAction('use', { option: {{ $option->id }} })">{{ __('Choose products') }}<span class="c-sr"> {{ $option->name }}</span></button><a class="c-button" href="{{ ConfigOptionResource::getUrl('edit', ['record' => $option]) }}" wire:navigate>{{ __('Edit') }}<span class="c-sr"> {{ $option->name }}</span></a>@endif</div></li>
                @endforeach</ul></section>
        @endif
    @elseif ($categories->isEmpty())
        <div class="c-start"><span class="c-hub-icon"><x-filament::icon icon="ri-folder-3-line" /></span><h2>{{ __('The shop is empty') }}</h2><p>{{ __('Make a category first, such as Memberships. Then add the products customers can buy in it.') }}</p>@if (CategoryResource::canCreate())<button type="button" class="c-button is-main" wire:click="mountAction('category')"><x-filament::icon icon="ri-add-line" />{{ __('New category') }}</button>@endif</div>
    @else
        {{-- A shelf holds shelves: only its edges make room beside it, so the middle can be entered. --}}
        <div class="c-bench" x-data="{ held: null, easy(list) { queueMicrotask(() => { list.sortable.option('invertSwap', true); list.sortable.option('swapThreshold', .6) }) } }" x-bind:data-held="held" x-on:start="held = $event.item.dataset.kind">
            <div>
                @if ($priceless)<p class="c-warn"><x-filament::icon icon="ri-error-warning-line" />{{ trans_choice('{1} One product has no price, so nobody can buy it.|[2,*] :count products have no price, so nobody can buy them.', $priceless) }}</p>@endif
                <ul class="c-shelves is-top" wire:key="tree-{{ $turn }}" x-sortable x-sortable-group="shelves" x-init="easy($el)" x-on:end.stop="held = null; $wire.put($event.item.dataset.kind, +$event.item.getAttribute('x-sortable-item'), +$event.to.dataset.in || null, $event.to.sortable.toArray())">
                    @foreach ($below[0] ?? [] as $category)@include('paywarr-console::parts.shelf')@endforeach
                </ul>
            </div>
            <aside class="c-window" aria-label="{{ __('How customers see it') }}"><p>{{ __('How customers see it') }}</p>
                @php($cards = ($below[$here->id ?? 0] ?? collect())->filter(fn ($category) => $shown[$category->id])) @php($goods = ($inside[$here->id ?? -1] ?? collect())->where('hidden', false))
                <article wire:key="window-{{ $here->id ?? 0 }}">
                    @if ($here?->image)<img class="c-window-top" src="{{ Storage::disk('public')->url($here->image) }}" alt="">@endif
                    @if ($here)<button type="button" class="c-back" wire:click="look({{ $here->parent_id ?? 'null' }})"><x-filament::icon icon="ri-arrow-left-line" />{{ $here->parent_id ? $categories->firstWhere('id', $here->parent_id)?->name : __('The shop') }}</button>@endif
                    <h2>{{ $here->name ?? __('The shop') }}</h2>
                    @if ($here && ($text = trim(strip_tags((string) $here->description))) !== '')<p>{{ \Illuminate\Support\Str::limit($text, 220) }}</p>@endif
                    @if ($cards->isNotEmpty())<ul class="c-window-shelves">@foreach ($cards as $card)<li><button type="button" wire:click="look({{ $card->id }})">@if ($card->image)<img src="{{ Storage::disk('public')->url($card->image) }}" alt="" loading="lazy">@endif<strong>{{ $card->name }}</strong></button></li>@endforeach</ul>@endif
                    @if ($goods->isNotEmpty())<ul class="c-window-goods">@foreach ($goods as $product)<li><strong>{{ $product->name }}</strong><span>{{ Catalog::price($product) ?? __('No price') }}</span></li>@endforeach</ul>@endif
                    @if ($cards->isEmpty() && $goods->isEmpty())<p class="c-window-none">{{ $here ? __('Customers do not see this category until there is something to buy in it.') : __('Customers see nothing yet.') }}</p>@endif
                </article>
                @if (!$here || $shown[$here->id])<a href="{{ $here ? route('category.show', ['category' => $here]) : url('/') }}" target="_blank" rel="noopener"><x-filament::icon icon="ri-external-link-line" />{{ __('Open it in the shop') }}</a>@endif
            </aside>
        </div>
    @endif
    <x-filament-actions::modals />
</div>
