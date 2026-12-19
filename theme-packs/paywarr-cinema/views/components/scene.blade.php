@props(['image' => null, 'screen' => null])
{{-- The room: a picture, the films on the screen, or only the projector's beam, and the rows in front of it. --}}
<div {{ $attributes->merge(['class' => 'cn-scene' . ($image ? ' has-image' : '')]) }} aria-hidden="true">
    @if($image)<img src="{{ $image }}" alt="">@elseif($screen !== null)<div class="cn-screen pw-show">@foreach((array) $screen as $nr)<x-film :nr="$nr" />@endforeach</div>@endif
    <i></i>
    <svg class="cn-rows" width="100%" height="150">
        <defs>@foreach(['back' => [.72, 300, 14], 'front' => [1, 380, 48]] as $row => [$size, $wide, $down])<pattern id="cn-{{ $row }}" width="{{ $wide }}" height="150" patternUnits="userSpaceOnUse"><g transform="translate(0 {{ $down }}) scale({{ $size }})">@foreach([[46, 6, 19], [136, 20, 17], [222, 0, 20], [318, 14, 18]] as [$x, $y, $head])<path d="M{{ $x - 46 }} 160c0-58 10-76 {{ 46 - 12 }}-82h24c24 6 34 24 34 82z" transform="translate(0 {{ $y - 14 }})" /><ellipse cx="{{ $x }}" cy="{{ $y + 34 }}" rx="{{ $head }}" ry="{{ $head + 5 }}" />@endforeach</g></pattern>@endforeach</defs>
        <rect class="is-back" width="100%" height="150" fill="url(#cn-back)" /><rect class="is-front" width="100%" height="150" fill="url(#cn-front)" />
    </svg>
</div>
