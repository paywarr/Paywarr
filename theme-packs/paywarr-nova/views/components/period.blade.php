@props(['row'])
{{-- The period that is paid for, with today on it. --}}
@if($row['progress'] !== null)<span class="nv-period" aria-hidden="true" style="--nv-v: {{ $row['progress'] }}; --nv-n: {{ min(62, max(1, $row['length'])) }}"><i></i></span>@endif
