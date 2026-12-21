@props(['image' => null, 'still' => null])
{{-- What plays behind a title: an uploaded picture or a drawn still, faded into the page. --}}
<div {{ $attributes->merge(['class' => 'sx-backdrop']) }} aria-hidden="true">
    @if($image)<img src="{{ $image }}" alt="">@elseif($still !== null)<x-still :nr="$still" />@endif
</div>
