@props(['days', 'progress'])
{{-- One mark for every day that is paid for, or for a few days in a long period. The lit ones are left. --}}
@php($all = max(1, (int) $days, $progress < 1 ? (int) round($days / (1 - $progress)) : 30))
@php($unit = (int) ceil($all / 62))
@php($marks = max(1, (int) round($all / $unit)))
@php($today = min($marks - 1, (int) round(($all - $days) / $unit)))
<div class="em-days" aria-hidden="true">@for($at = 0; $at < $marks; $at++)<i style="--em-k: {{ $at }}" @class(['is-now' => $at === $today, 'is-left' => $at > $today])></i>@endfor</div>
