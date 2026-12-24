@props(['src' => null, 'key' => 0, 'lazy' => true])
{{-- A picture: the shop's own, or one of Nova's landscapes. The same product gets the same one on every page. --}}
@php($scenes = ['forest' => '#d8a690', 'lake' => '#86a5e2', 'north' => '#35b99a', 'orbit' => '#4a8ff0', 'snow' => '#dfa09c'])
@php($scene = isset($scenes[$key]) ? $key : array_keys($scenes)[abs((int) $key) % 5])
<span {{ $attributes->class(['nv-art', 'is-drawn' => !$src]) }} @if(!$src) style="--nv-t: {{ $scenes[$scene] }}" @endif><img src="{{ $src ?: asset("paywarr-nova/assets/$scene.webp") }}" alt="" @if($lazy) loading="lazy" @endif decoding="async"></span>
