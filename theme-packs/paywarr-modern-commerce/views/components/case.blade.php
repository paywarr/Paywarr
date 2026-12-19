@props(['nr', 'name' => null, 'poster' => null])
{{-- A film in its case, as it stands in the shop. Decoration only. --}}
<div {{ $attributes->merge(['class' => 'mc-box']) }} aria-hidden="true"><i class="pw-film is-{{ $nr % 8 }}"></i><x-film :nr="$nr" :poster="$poster" />@if($name)<b>{{ $name }}</b>@endif</div>
