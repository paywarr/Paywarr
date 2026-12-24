@props(['row', 'level' => 3])
{{-- One of the member's subscriptions: a pass, torn along the dotted line. --}}
<a {{ $attributes->class('em-pass') }} href="{{ $row['url'] }}" wire:navigate>
    <span class="em-pass-top"><x-mark :name="$row['title']" :src="$row['image']" :key="$row['product']" /><{{ 'h' . (int) $level }}>{{ $row['title'] }}</{{ 'h' . (int) $level }}><span class="em-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></span>
    <span class="em-pass-end">
        <span class="em-line"><b>{{ $row['days'] !== null && $row['renews'] ? Str::ucfirst(trim(trans_choice('paywarr-theme::overview.in_days', $row['days'], ['count' => $row['days']]))) : $row['price'] }}</b><small>{{ $row['renews'] ?? $row['period'] }}</small></span>
        @if($row['progress'] !== null)<span class="em-bar" style="--em-v: {{ 100 - $row['progress'] * 100 }}" aria-hidden="true"></span>@endif
    </span>
</a>
