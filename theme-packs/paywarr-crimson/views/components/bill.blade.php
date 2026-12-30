@props(['row'])
<li><a href="{{ $row['url'] }}" wire:navigate><span class="cr-soft">{{ $row['date'] }}</span><b>{{ $row['title'] }}<small>{{ Str::limit(implode(', ', $row['items']), 70) }}</small></b><span class="cr-am">{{ $row['total'] }}</span><x-state :tone="$row['tone']" :text="$row['status']" /></a></li>
