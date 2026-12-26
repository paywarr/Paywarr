@props(['row', 'media' => null])
@php($c = 'paywarr-theme::overview.calendar.')
<div class="pd-cal-name" @if($row['late']) data-late @endif>
    <x-tile :src="$row['image']" :media="(bool) $media" />
    <div class="pd-grow">
        <a class="pd-cal-link" href="{{ $row['url'] }}" wire:navigate>{{ $row['name'] }}</a>
        <p class="pd-cal-state">{{ $row['state'] }}</p>
        <p class="pd-soft">{{ $row['price'] }} {{ $row['period'] }}</p>
    </div>
</div>
