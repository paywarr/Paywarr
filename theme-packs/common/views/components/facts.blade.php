@props(['facts'])
{{-- What a product gives and what limits it, from its own configuration (themes/paywarr/data/product.php). --}}
@if($facts)<dl {{ $attributes->class('pw-facts') }}>@foreach($facts as $key => $fact)<div data-fact="{{ $key }}"><dt>{{ $fact['name'] }}</dt><dd>{{ $fact['value'] }}</dd></div>@endforeach</dl>@endif
