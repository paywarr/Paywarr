@props(['row'])
<li><a class="nv-bill" data-tone="{{ $row['tone'] }}" href="{{ $row['url'] }}" wire:navigate><span><b>{{ implode(', ', $row['items']) ?: $row['title'] }}</b><small>{{ $row['title'] }}, {{ $row['date'] }}</small></span><span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><span class="nv-sum">{{ $row['total'] }}</span></a></li>
