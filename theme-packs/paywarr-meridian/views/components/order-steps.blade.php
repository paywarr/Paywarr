@props(['at'])
<ol class="mr-order-steps" aria-label="{{ __('Order steps') }}">
    @foreach([1 => __('Choose'), 2 => __('Configure'), 3 => __('Cart')] as $number => $step)
    <li @if($number === $at) aria-current="step" @endif><span aria-hidden="true">{{ $number }}</span>{{ $step }}</li>
    @endforeach
</ol>
