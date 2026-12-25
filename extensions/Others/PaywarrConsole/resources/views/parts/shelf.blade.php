@php
    use App\Admin\Resources\CategoryResource; use App\Admin\Resources\ProductResource; use Illuminate\Support\Facades\Storage; use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Catalog;
    $goods = $inside[$category->id] ?? collect(); $edits = CategoryResource::canEdit($category); $key = "category-$category->id"; $drop = '$wire.put($event.item.dataset.kind, +$event.item.getAttribute(\'x-sortable-item\'), +$event.to.dataset.in || null, $event.to.sortable.toArray())';
@endphp
<li class="c-shelf" wire:key="{{ $key }}" x-sortable-item="{{ $category->id }}" data-kind="category" @if ($here?->id === $category->id) data-open @endif>
    <div class="c-shelf-head">
        @if ($edits)<span class="c-grip" x-sortable-handle aria-hidden="true"><x-filament::icon icon="ri-draggable" /></span>@endif
        <span class="c-shelf-pic">@if ($category->image)<img src="{{ Storage::disk('public')->url($category->image) }}" alt="" loading="lazy">@else<x-filament::icon icon="ri-folder-3-line" />@endif</span>
        <div class="c-shelf-what"><h3><button type="button" wire:click="look({{ $category->id }})" aria-pressed="{{ $here?->id === $category->id ? 'true' : 'false' }}">{{ $category->name }}</button></h3><p>@if ($see['products']){{ trans_choice('{0} No products|{1} One product|[2,*] :count products', $goods->count()) }}@endif @unless ($shown[$category->id])<b class="c-word">{{ __('Not in the shop yet') }}</b>@endunless</p></div>
        <div class="c-link-do">
            @if (ProductResource::canCreate())<a class="c-button" href="{{ ProductResource::getUrl('create', ['category_id' => $category->id]) }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('Add product') }}<span class="c-sr"> {{ $category->name }}</span></a>@endif
            <x-paywarr-console::more :name="$category->name">
                @if ($edits)<button type="button" wire:click="mountAction('category', { category: {{ $category->id }} })"><x-filament::icon icon="ri-edit-line" />{{ __('Edit') }}</button>@endif
                @if ($see['products'])<button type="button" wire:click="mountAction('fill', { category: {{ $category->id }} })"><x-filament::icon icon="ri-inbox-archive-line" />{{ __('Move products here') }}</button>@endif
                @if (CategoryResource::canCreate())<button type="button" wire:click="mountAction('category', { into: {{ $category->id }} })"><x-filament::icon icon="ri-folder-add-line" />{{ __('New category inside') }}</button>@endif
                @if ($edits)<button type="button" wire:click="nudge('category', {{ $category->id }}, -1)"><x-filament::icon icon="ri-arrow-up-line" />{{ __('Move up') }}</button>
                    <button type="button" wire:click="nudge('category', {{ $category->id }}, 1)"><x-filament::icon icon="ri-arrow-down-line" />{{ __('Move down') }}</button>
                    <button type="button" wire:click="mountAction('place', { kind: 'category', id: {{ $category->id }} })"><x-filament::icon icon="ri-folder-transfer-line" />{{ __('Move to…') }}</button>@endif
                @if (CategoryResource::canDelete($category))<button type="button" wire:click="removeCategory({{ $category->id }})" @if ($goods->isEmpty() && !isset($below[$category->id])) wire:confirm="{{ __('Delete :name?', ['name' => $category->name]) }}" @endif><x-filament::icon icon="ri-delete-bin-line" />{{ __('Delete') }}</button>@endif
            </x-paywarr-console::more>
        </div>
    </div>
    @if ($see['products'])
        <ul class="c-goods" x-sortable x-sortable-group="goods" data-in="{{ $category->id }}" data-empty="{{ __('Drop a product here') }}" x-on:end.stop="held = null; {{ $drop }}">
            @foreach ($goods as $product)
                @php($may = ProductResource::canEdit($product)) @php($price = Catalog::price($product))
                <li wire:key="product-{{ $product->id }}" x-sortable-item="{{ $product->id }}" data-kind="product" @if ($product->hidden) data-hidden @endif>
                    @if ($may)<span class="c-grip" x-sortable-handle aria-hidden="true"><x-filament::icon icon="ri-draggable" /></span>@endif
                    <a href="{{ ProductResource::getUrl('edit', ['record' => $product]) }}" wire:navigate><strong>{{ $product->name }}</strong><small>{{ $product->server ? __('Delivered by :server', ['server' => $product->server->name]) : __('You deliver it yourself') }}</small></a>
                    <span class="c-goods-price">@if ($price === null)<b class="c-word" data-tone="warn">{{ __('No price') }}</b>@else{{ $price }}@endif</span>
                    @if ($may)<button type="button" class="c-eye" wire:click="flip({{ $product->id }})" aria-pressed="{{ $product->hidden ? 'false' : 'true' }}" aria-label="{{ __('Show :name in the shop', ['name' => $product->name]) }}" title="{{ $product->hidden ? __('Hidden in the shop') : __('Visible in the shop') }}"><x-filament::icon :icon="$product->hidden ? 'ri-eye-off-line' : 'ri-eye-line'" /></button>
                        <x-paywarr-console::more :name="$product->name">
                            <a href="{{ ProductResource::getUrl('edit', ['record' => $product]) }}" wire:navigate><x-filament::icon icon="ri-edit-line" />{{ __('Edit') }}</a>
                            <button type="button" wire:click="nudge('product', {{ $product->id }}, -1)"><x-filament::icon icon="ri-arrow-up-line" />{{ __('Move up') }}</button>
                            <button type="button" wire:click="nudge('product', {{ $product->id }}, 1)"><x-filament::icon icon="ri-arrow-down-line" />{{ __('Move down') }}</button>
                            <button type="button" wire:click="mountAction('place', { kind: 'product', id: {{ $product->id }} })"><x-filament::icon icon="ri-folder-transfer-line" />{{ __('Move to…') }}</button>
                        </x-paywarr-console::more>@endif</li>
            @endforeach
        </ul>
    @endif
    <ul class="c-shelves" x-sortable x-sortable-group="shelves" x-init="easy($el)" data-in="{{ $category->id }}" data-empty="{{ __('Drop here to put it inside :name', ['name' => $category->name]) }}" x-on:end.stop="held = null; {{ $drop }}">@foreach ($below[$category->id] ?? [] as $child)@include('paywarr-console::parts.shelf', ['category' => $child])@endforeach</ul>
</li>
