@props(['percent' => 100, 'tone' => 'gold'])
{{-- A small ring, closed as far as $percent. Beside words that say the same. --}}
<svg class="mr-ring" data-tone="{{ $tone }}" viewBox="0 0 52 52" fill="none" aria-hidden="true"><circle cx="26" cy="26" r="22" /><circle cx="26" cy="26" r="22" pathLength="100" stroke-dasharray="{{ max(0, min(100, (int) $percent)) }} 100" transform="rotate(-90 26 26)" />{{ $slot }}</svg>
