@props(['row'])
<li><a href="{{ $row['url'] }}" wire:navigate><b>{{ implode(', ', $row['items']) ?: $row['title'] }}</b><small>{{ $row['title'] }}, {{ $row['date'] }}</small><span class="em-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><span class="em-sum">{{ $row['total'] }}</span></a></li>
