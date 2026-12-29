{{-- Paywarr: compact streaming-service product detail. Keeps Paymenter's product data and checkout flow. --}}
@php($canBuy = $product->stock !== 0 && $product->price()->available)
<div class="hub wh-catalog hub-shop hub-product-page">
    <header class="hub-product-heading">
        <a href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate
            class="hub-eyebrow hub-product-category">{{ $category->name ?? '' }}</a>
        <h1>{{ $product->name }}</h1>
    </header>

    <div class="hub-product-detail">
        <section class="hub-tile hub-product-info">
            @if ($product->image)
            <div class="hub-product-visual">
                <img src="{{ Storage::url($product->image) }}" alt="{{ $product->name }}">
            </div>
            @endif
            @if ($product->description)
            <article class="hub-product-description prose dark:prose-invert max-w-none">
                {!! $product->description !!}
            </article>
            @endif
        </section>

        <aside class="hub-tile hub-purchase wh-price">
            <div class="hub-purchase-top">
                <span class="hub-eyebrow">Access</span>
                @if ($product->stock === 0)
                <span class="hub-product-state is-unavailable">
                    {{ __('product.out_of_stock', ['product' => $product->name]) }}
                </span>
                @elseif ($product->stock > 0)
                <span class="hub-product-state is-available">{{ __('product.in_stock') }}</span>
                @endif
            </div>

            <p class="hub-plan-price">{{ $product->price()->formatted->price }}</p>

            @if ($canBuy)
            <a href="{{ route('products.checkout', ['category' => $category, 'product' => $product->slug]) }}"
                wire:navigate class="hub-purchase-action">
                <x-button.primary class="py-3!">
                    <x-ri-arrow-right-line class="size-5" />
                    {{ __('product.add_to_cart') }}
                </x-button.primary>
            </a>
            @endif
        </aside>
    </div>
</div>
