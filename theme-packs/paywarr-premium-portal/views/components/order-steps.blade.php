@props(['at'])
<ol class="pp-order-steps" aria-label="{{ __('Order steps') }}">
    @foreach([1 => __('Choose'), 2 => __('Configure'), 3 => __('Cart')] as $number => $step)
    <li @if($number === $at) aria-current="step" @endif>{{ $step }}</li>
    @endforeach
</ol>
