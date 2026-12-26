{{-- The dashboard in the shop's own arrangement (theme.php's "dashboard_layout" and "dashboard_blocks") instead of the design's. --}}
@php
    $views = ['summary' => 'dashboard.account-summary', 'membership' => null, 'subscriptions' => 'dashboard.subscriptions', 'invoices' => 'dashboard.invoices', 'tickets' => 'dashboard.tickets'];
    $chosen = theme('dashboard_blocks', []);
    $blocks = array_values(array_unique(array_intersect(is_string($chosen) ? (array) json_decode($chosen, true) : (array) $chosen, array_keys($views)))) ?: array_keys($views);
    // Notices, access and other extensions' cards: they can be moved, not hidden.
    if (!in_array('membership', $blocks, true)) {
        $blocks[] = 'membership';
    }
    $blocks = array_values(array_diff($blocks, $support ? [] : ['tickets']));
    $side = array_values(array_diff($blocks, ['membership']));
    $columns = $layout !== 'rail' || !$side ? [$blocks] : ($blocks[0] === 'membership' ? [['membership'], $side] : [$side, ['membership']]);
@endphp
<div class="hub-arranged hub-arranged-{{ count($columns) === 1 && $layout === 'rail' ? 'single' : $layout }}">
    @foreach($columns as $column)
    <div class="hub-arranged-column {{ $layout === 'rail' && $column !== ['membership'] ? 'hub-arranged-side' : '' }}">
        @foreach($column as $block)
        <div class="hub-block hub-block-{{ $block }}" data-pw-block="{{ $block }}">
            @if($views[$block]) @include($views[$block]) @else @includeIf('media.board') {!! (require base_path('themes/paywarr/data/region.php'))('dashboard.main') !!}{!! hook('pages.dashboard.paywarr') !!} @endif
        </div>
        @endforeach
    </div>
    @endforeach
</div>{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.end') !!}
