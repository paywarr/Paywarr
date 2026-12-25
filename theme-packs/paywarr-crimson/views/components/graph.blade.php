@props(['points', 'from', 'label'])
{{-- Columns on one baseline, and one place that reads out what you point at. $points: rows of [amount, words]. The field sends nothing. --}}
@php($top = max(1, ...array_column($points, 0)))
@php($n = count($points))
<div class="cr-graph cr-well" data-cr-words="{{ json_encode(array_column($points, 1)) }}">
    <div class="cr-cols">
        @foreach($points as [$amount])<i @class(['cr-bar', 'cr-on' => $loop->last]) style="--cr-v: {{ round(max(0, $amount) / $top, 3) }}" aria-hidden="true"></i>@endforeach
        <input type="range" min="0" max="{{ $n - 1 }}" value="{{ $n - 1 }}" autocomplete="off" aria-label="{{ $label }}" aria-valuetext="{{ $points[$n - 1][1] }}">
    </div>
    <p class="cr-axis" aria-hidden="true"><span>{{ $from }}</span><b>{{ $points[$n - 1][1] }}</b></p>
</div>
