@props(['shelves', 'posters' => []])
{{-- The shop's own shelves: films facing out among spines, and the prices on the edge. The prices are also in the comparison below. --}}
@php($labels = array_slice(array_merge(...array_column($shelves, 'products')), 0, 3))
<div {{ $attributes->merge(['class' => 'mc-rack']) }} aria-hidden="true">
    @foreach([['s7', 's4', 0, 's5', 's2', 's6', 3, 's1'], [5, 's3', 's7', 's0', 1, 's2', 's4', 's6']] as $row => $films)
    <div class="mc-board">
        @foreach($films as $at => $film)
        @if(is_int($film))<x-case :nr="$film" :poster="$posters[$row * 2 + intdiv($at, 4)] ?? null" />@else<i class="mc-spine pw-film is-{{ $film[1] }}" style="--h: {{ 100 - ($at * 7 + $row * 5) % 17 }}%"></i>@endif
        @endforeach
    </div>
    <div class="mc-edge">@if($row)@foreach($labels as $label)<span>{{ $label['name'] }} <b>{{ $label['price'] }}</b></span>@endforeach @endif</div>
    @endforeach
</div>
