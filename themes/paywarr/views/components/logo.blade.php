@php
$lightLogo = config('settings.logo');
$darkLogo = config('settings.logo_dark');
$ownLogo = (require base_path('themes/paywarr/data/picture.php'))('art_logo');
@endphp

{{-- The dark logo first, else the light one. A design that is both light and dark shows the one for each. --}}
@if (!$ownLogo && $darkLogo && $lightLogo && (require base_path('themes/paywarr/data/modes.php'))())
<img data-pw-logo src="{{ Storage::url($lightLogo) }}" alt="{{ config('app.name') }}" {{ $attributes->merge(['class' => 'w-auto inline-block dark:hidden']) }}><img data-pw-logo src="{{ Storage::url($darkLogo) }}" alt="{{ config('app.name') }}" {{ $attributes->merge(['class' => 'w-auto hidden dark:inline-block']) }}>
@elseif ($ownLogo || $darkLogo || $lightLogo)
<img data-pw-logo src="{{ $ownLogo ?? Storage::url($darkLogo ?: $lightLogo) }}" alt="{{ config('app.name') }}" {{ $attributes->merge(['class' => 'w-auto inline-block']) }}>
@else
{{-- No logo uploaded under Settings: the Paywarr mark. --}}
<x-brand-mark data-pw-logo {{ $attributes->merge(['class' => 'w-auto aspect-square inline-block shrink-0 ']) }} />
@endif
