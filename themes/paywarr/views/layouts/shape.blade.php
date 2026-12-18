{{-- The "Shape" fields of theme.php, after the design's own stylesheet. Only values from these lists are printed. --}}
@php
    $corners = ['square' => '0px', 'small' => '6px', 'medium' => '12px', 'large' => '22px'][theme('shape_corners', 'design')] ?? null;
    $spacing = ['compact' => ['12px 14px', '.6rem'], 'roomy' => ['28px 30px', '1.6rem']][theme('shape_spacing', 'design')] ?? null;
    $headline = [
        'sans' => 'ui-sans-serif, system-ui, sans-serif; font-weight: 800',
        'display' => '"Space Grotesk", system-ui, sans-serif; font-weight: 500',
        'serif' => 'Georgia, serif; font-weight: 500',
    ][theme('shape_headline', 'design')] ?? null;
@endphp
@if($corners || $spacing || $headline)
<style>
    body.wh-v2[data-paywarr-theme] {
        @if($corners) --wh-radius: {{ $corners }}; --pw-dash-card-radius: {{ $corners }}; --pw-dash-action-radius: {{ $corners }}; --pw-dash-shortcut-radius: {{ $corners }}; @endif
        @if($spacing) --pw-dash-card-padding: {{ $spacing[0] }}; --pw-dash-card-gap: {{ $spacing[1] }}; --pw-dash-grid-gap: {{ $spacing[1] }}; @endif
    }
    @if($headline)
    body.wh-v2[data-paywarr-theme] .hub-welcome h1, body.wh-v2[data-paywarr-theme] .hub-intro h1 { font-family: {!! $headline !!}; }
    @endif
</style>
@endif
