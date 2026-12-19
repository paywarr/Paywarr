{{-- The "Shape" fields of theme.php, after the design's own stylesheet. Only values from these lists are printed. --}}
@php
    $corners = ['square' => '0px', 'small' => '6px', 'medium' => '12px', 'large' => '22px'][theme('shape_corners', 'design')] ?? null;
    $spacing = ['compact' => ['12px 14px', '.6rem'], 'roomy' => ['28px 30px', '1.6rem']][theme('shape_spacing', 'design')] ?? null;
    $headline = [
        'sans' => 'ui-sans-serif, system-ui, sans-serif; font-weight: 800',
        'display' => '"Space Grotesk", system-ui, sans-serif; font-weight: 500',
        'serif' => 'Georgia, serif; font-weight: 500',
    ][theme('shape_headline', 'design')] ?? null;
    $width = ['narrow' => '1080px', 'wide' => '1720px', 'full' => '100vw'][theme('page_width', 'design')] ?? null;
    $columns = in_array((string) theme('plan_columns', 'design'), ['1', '2', '3', '4'], true) ? (int) theme('plan_columns') : null;
    $picture = require base_path('themes/paywarr/data/picture.php');
    $pictures = array_filter(['front' => $picture('art_front'), 'door' => $picture('art_door'), 'background' => $picture('art_background')]);
@endphp
@if($corners || $spacing || $headline || $width || $columns || $pictures)
<style>
    body.wh-v2[data-paywarr-theme] {
        @if($corners) --wh-radius: {{ $corners }}; --pw-dash-card-radius: {{ $corners }}; --pw-dash-action-radius: {{ $corners }}; --pw-dash-shortcut-radius: {{ $corners }}; @endif
        @if($width) --pw-page: {{ $width }}; @endif
        @if($columns) --pw-columns: {{ $columns }}; @endif
        @foreach($pictures as $place => $url) --pw-{{ $place }}: url("{!! str_replace(['"', '\\', '<', "\n"], ['%22', '%5C', '%3C', ''], $url) !!}"); @endforeach
        --pw-shade: {{ ['light' => '.55', 'medium' => '.72'][theme('background_shade', 'strong')] ?? '.86' }};
        @if($spacing) --pw-dash-card-padding: {{ $spacing[0] }}; --pw-dash-card-gap: {{ $spacing[1] }}; --pw-dash-grid-gap: {{ $spacing[1] }}; @endif
    }
    @if($headline)
    body.wh-v2[data-paywarr-theme] [data-pw-headline] { font-family: {!! $headline !!}; }
    @endif
</style>
@endif
