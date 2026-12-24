@php
$lightLogo = config('settings.logo');
$darkLogo = config('settings.logo_dark');
$ownLogo = (require base_path('themes/paywarr/data/picture.php'))('art_logo');
@endphp

{{-- The Paywarr theme is dark only: the dark logo first, else the light one. --}}
@if ($ownLogo || $darkLogo || $lightLogo)
<img data-pw-logo src="{{ $ownLogo ?? Storage::url($darkLogo ?: $lightLogo) }}" alt="{{ config('app.name') }}" {{ $attributes->merge(['class' => 'w-auto inline-block']) }}>
@else
{{-- No logo uploaded under Settings: the Paywarr mark. --}}
<x-brand-mark data-pw-logo {{ $attributes->merge(['class' => 'w-auto aspect-square inline-block shrink-0 ']) }} />
@endif
