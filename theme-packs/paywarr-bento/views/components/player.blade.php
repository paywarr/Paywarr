@props(['nr', 'at' => 0, 'poster' => null])
{{-- A film on the television, as far as someone has watched it. Decoration only. --}}
<div {{ $attributes->merge(['class' => 'bn-player']) }} style="--at: {{ $at }}%" aria-hidden="true"><x-film :nr="$nr" :poster="$poster" /><i></i><b></b></div>
