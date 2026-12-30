@props(['at'])
{{-- Where you are in the order. --}}
<ol class="cr-path" aria-label="{{ __('Order steps') }}">@foreach([__('Choose'), __('Configure'), __('navigation.cart'), __('Pay')] as $step)<li @class(['cr-done' => $loop->iteration < $at]) @if($loop->iteration === $at) aria-current="step" @endif>{{ $step }}</li>@endforeach</ol>
