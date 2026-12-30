{{-- The products of this page beside each other, only where they differ. Nothing when they do not, or there is one. Needs $products and $category. --}}
@php($pwCards = collect($products->all())->map(fn ($item) => (require base_path('themes/paywarr/data/product.php'))($item, $category))->values()->all())
@php($pwRows = count($pwCards) > 1 ? (require base_path('themes/paywarr/data/compare.php'))($pwCards) : [])
@if($pwRows)
<section class="pw-compare" aria-labelledby="pw-compare">
    <h2 id="pw-compare">{{ __('What differs') }}</h2>
    <div tabindex="0" role="region" aria-labelledby="pw-compare">
        <table>
            <thead><tr><td></td>@foreach($pwCards as $card)<th scope="col">{{ $card['name'] }}<small>{{ $card['price'] }} {{ $card['period'] }}</small></th>@endforeach</tr></thead>
            <tbody>@foreach($pwRows as [$name, $cells])<tr><th scope="row">{{ $name }}</th>@foreach($cells as $cell)<td>@if($cell === true)<x-ri-check-line aria-hidden="true" /><span class="sr-only">{{ __('Yes') }}</span>@elseif($cell === false)<span class="is-no" aria-hidden="true">–</span><span class="sr-only">{{ __('No') }}</span>@elseif($cell === null)<small>{{ __('Not stated') }}</small>@else{{ $cell }}@endif</td>@endforeach</tr>@endforeach</tbody>
        </table>
    </div>
</section>
@endif
