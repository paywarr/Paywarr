{{-- What is started: one title fills the room, the others wait in the strip. The words come from media-words.php. --}}
@php($w = require base_path('themes/paywarr/data/media-words.php'))
<section class="cr-film" aria-labelledby="cr-keep" x-data="{ lit: 0 }">
    <div class="cr-film-back" aria-hidden="true">@foreach($items as $i => $item)
        @if($image = ($item['backdrop'] ?? '') ?: ($item['src'] ?? ''))
            <img src="{{ $image }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="100vw" @endif alt="" @if($i) loading="lazy" @endif decoding="async" referrerpolicy="no-referrer" onerror="this.srcset ? this.removeAttribute('srcset') : this.remove()" x-bind:class="lit === {{ $i }} && 'cr-on'" @class(['cr-on' => $i === 0])>
        @endif
    @endforeach</div>
    <h2 class="sr-only" id="cr-keep">{{ $title }}</h2>
    @foreach($items as $i => $item)
    @php($now = $w['item']($item))
    <div class="cr-film-now" x-show="lit === {{ $i }}" @if($i) x-cloak @endif>
        <h3 @class(['cr-long' => mb_strlen($now['name']) > 22])>{{ $now['name'] }}</h3>
        <p>{{ implode(', ', array_filter([$now['part'], $now['left'], $item['server'] ?? ''])) }}</p>
        @if($now['button'])<a class="cr-btn cr-go" href="{{ $item['url'] }}" target="_blank" rel="noopener"><x-ri-play-fill aria-hidden="true" />{{ $now['button'] }}</a>@endif
    </div>
    @endforeach
    @if(count($items) > 1)
    <div class="cr-strip" role="group" aria-label="{{ __('All you have started') }}">
        @foreach($items as $i => $item)
        @php($now = $w['item']($item))
        <button type="button" x-on:click="lit = {{ $i }}" x-bind:aria-pressed="(lit === {{ $i }}).toString()" aria-pressed="{{ $i ? 'false' : 'true' }}" style="--cr-p: {{ $now['percent'] / 100 }}">@if($item['backdrop'] ?? $item['src'])<img src="{{ $item['backdrop'] ?? $item['src'] }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif<span class="sr-only">{{ $now['name'] }}, {{ $now['left'] }}</span></button>
        @endforeach
    </div>
    @endif
</section>
