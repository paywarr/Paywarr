@props(['posters' => []])
{{-- The start screen of a television: films someone is watching, and what belongs to a film night. Decoration only. --}}
<div {{ $attributes->merge(['class' => 'bn-blocks']) }} aria-hidden="true">
    <x-player :nr="1" :at="62" :poster="$posters[0] ?? null" /><x-player :nr="7" :at="28" />
    <x-art kind="clap" /><x-art kind="remote" /><x-player :nr="2" :at="85" :poster="$posters[1] ?? null" /><x-player :nr="4" :at="44" /><x-art kind="reel" /><x-art kind="popcorn" /><x-player :nr="5" :at="12" :poster="$posters[2] ?? null" /><x-player :nr="6" :at="71" />
</div>
