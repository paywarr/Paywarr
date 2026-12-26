@props(['row', 'tag' => 'h2', 'manage' => true, 'period' => true])
{{-- A service in front: what it is, how long it lasts, what is in it, and the way in. --}}
<article {{ $attributes->class('cr-unit cr-pane cr-d1') }}>
    <div class="cr-u-main">
        <p class="cr-u-st"><x-state :tone="$row['tone']" :text="$row['status']" /></p>
        <{{ $tag }} @class(['cr-u-n', 'cr-long' => mb_strlen($row['title']) > 22])>{{ $row['title'] }}</{{ $tag }}>
        @if($period && $row['progress'] !== null)
        <div class="cr-per"><p><b @class(['cr-warn' => $row['days'] <= 7])><span class="cr-num">{{ $row['days'] }}</span> {{ trans_choice('paywarr-theme::overview.days', $row['days']) }}</b>@if($row['renews'])<span>{{ __('paywarr-theme::overview.time.due', ['date' => $row['renews']]) }}</span>@endif</p><x-days :$row /></div>
        @endif
        <div class="cr-row"><x-ways-in :$row :$manage />{{ $slot }}</div>
    </div>
    <div class="cr-u-bay cr-well"><x-thumb :src="$row['image']" /><x-bays :$row /></div>
</article>
