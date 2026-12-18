@props(['url', 'icon', 'name', 'active', 'spa' => true])
@php($shape = preg_replace('/-(line|fill)$/', '', $icon))
<a href="{{ $url }}" @if($spa) wire:navigate @endif @if($active) aria-current="page" @endif><x-dynamic-component :component="$shape . ($active ? '-fill' : '-line')" aria-hidden="true" /><span>{{ $name }}</span></a>
