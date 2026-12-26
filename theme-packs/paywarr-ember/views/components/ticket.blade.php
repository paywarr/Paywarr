@props(['item', 'now'])
{{-- A title that is started: a ticket, with what is left of it on the stub. --}}
@php($tag = $item['url'] ? 'a' : 'div')
<{{ $tag }} class="em-stub" @if($item['url']) href="{{ $item['url'] }}" target="_blank" rel="noopener" @endif>
    <span class="em-stub-a">@if($src = ($item['backdrop'] ?? null) ?: $item['src'])<img src="{{ $src }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="150px" @endif alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif<span><b>{{ $now['name'] }}</b>{{ implode(', ', array_filter([$now['part'], $item['server'] ?? ''])) }}@if($now['button'])<span class="sr-only">. {{ $now['button'] }}</span>@endif</span></span>
    <span class="em-stub-b">{{ $now['left'] }}</span>
</{{ $tag }}>
