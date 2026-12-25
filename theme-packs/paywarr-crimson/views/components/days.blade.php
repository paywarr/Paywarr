@props(['row', 'most' => 31])
{{-- The period that is paid for: a cell for each day, or twelve parts of a long one. --}}
@php($span = max((int) $row['length'], (int) $row['days'], 1))
@php($n = $span > $most ? 12 : $span)
@php($left = $row['days'] ? max(1, (int) round($row['days'] / $span * $n)) : 0)
<x-cells :of="$n" :in="$n" :was="$n - $left" :now="$n - $left" />
