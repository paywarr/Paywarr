@props(['name', 'key' => 3, 'line' => null])
{{-- A pass of metal, the one bright object in Ember. --}}
<div {{ $attributes->class('em-plate') }} data-em-metal="{{ abs((int) $key) % 4 }}"><span class="em-plate-top">{{ config('app.name') }}<x-logo class="h-8" /></span><span><strong>{{ $name }}</strong>@if($line)<small>{{ $line }}</small>@endif</span></div>
