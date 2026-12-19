@props(['shelves'])
{{-- The shop's prices as a till prints them. Everything on it is also in the comparison below, so it is only a picture. --}}
@php($lines = array_slice(array_merge(...array_column($shelves, 'products')), 0, 5))
@if($lines)
<div {{ $attributes->merge(['class' => 'mc-print']) }} aria-hidden="true">
    <div class="mc-paper">
        <strong>{{ config('app.name') }}</strong><span>{{ now()->translatedFormat('j F Y') }}</span>
        <ul>@foreach($lines as $line)<li><span>{{ $line['name'] }}</span><b>{{ $line['price'] }}</b></li>@endforeach</ul>
        <i class="mc-barcode"></i>
    </div>
</div>
@endif
