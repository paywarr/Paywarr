@props(['items', 'label'])
{{-- A row of posters that scrolls sideways. --}}
<ul class="nv-prints" tabindex="0" aria-label="{{ $label }}">
    @foreach($items as $item)
    <li>@if($item['url'])<a href="{{ $item['url'] }}" target="_blank" rel="noopener">@else<div>@endif<x-print :src="$item['src']" /><b>{{ $item['name'] }}</b><small>{{ $item['says'] }}</small>@if($item['url'])</a>@else</div>@endif</li>
    @endforeach
</ul>
