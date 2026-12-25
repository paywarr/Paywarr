@props(['groups'])
{{-- Doors to other parts of the shop: rows of name, text and url. --}}
<ul class="cr-groups">@foreach($groups as $group)<li><a class="cr-pane" href="{{ $group['url'] }}" wire:navigate><b>{{ $group['name'] }}</b>@if($group['text'])<span>{{ Str::limit($group['text'], 110) }}</span>@endif<x-ri-arrow-right-s-line aria-hidden="true" /></a></li>@endforeach</ul>
