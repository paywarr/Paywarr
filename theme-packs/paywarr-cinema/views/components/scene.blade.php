@props(['image' => null])
{{-- The big picture: a product's own, or a drawn projector beam when there is none. --}}
<div {{ $attributes->merge(['class' => 'cn-scene' . ($image ? ' has-image' : '')]) }} aria-hidden="true">
    @if($image)<img src="{{ $image }}" alt="">@else<i></i><b></b>@endif
</div>
