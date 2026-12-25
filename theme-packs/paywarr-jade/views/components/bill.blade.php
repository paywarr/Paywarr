@props(['row'])
<li><a class="jd-bill" href="{{ $row['url'] }}" wire:navigate><span><b>{{ implode(', ', $row['items']) ?: $row['title'] }}</b><small>{{ $row['title'] }}, {{ $row['date'] }}</small></span><x-state :tone="$row['tone']" :text="$row['status']" /><span class="jd-sum">{{ $row['total'] }}</span></a></li>
