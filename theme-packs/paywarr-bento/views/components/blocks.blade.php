{{-- A wall of small things to watch. Decoration only. --}}
<div {{ $attributes->merge(['class' => 'bn-blocks']) }} aria-hidden="true">@foreach(['sun', 'bars', 'popcorn', 'moon', 'play', 'clap', 'reel'] as $kind)<x-art :kind="$kind" />@endforeach</div>
