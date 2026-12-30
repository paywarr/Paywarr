{{-- Settings → Theme while Theme Studio is installed: where the design is changed now. --}}
<div style="display:grid;gap:.9rem;justify-items:start">
    <p><strong>{{ __('The shop\'s design is') }} {{ $name }}.</strong><br>{{ __('Choose the design and change its texts, layout, colors and pictures in Theme Studio. You see the result before your customers do.') }}</p>
    @if($url)<x-filament::button tag="a" :href="$url" icon="ri-palette-line">{{ __('Open Theme Studio') }}</x-filament::button>@endif
</div>
