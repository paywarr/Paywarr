@props(['at'])
<ol class="pd-order-steps" aria-label="{{ __('Order steps') }}">@foreach([1 => __('Choose'), 2 => __('Configure'), 3 => __('Cart'), 4 => __('Pay')] as $number => $step)<li @class(['is-past' => $number < $at]) @if($number === $at) aria-current="step" @endif>{{ $step }}</li>@endforeach</ol>
