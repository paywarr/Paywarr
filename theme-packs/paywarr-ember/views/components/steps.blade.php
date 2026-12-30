@props(['at'])
<ol class="em-steps" aria-label="{{ __('Order steps') }}">
    @foreach([__('Choose'), __('Configure'), __('navigation.cart'), __('Pay')] as $step)<li @class(['is-done' => $loop->iteration < $at]) @if($loop->iteration === $at) aria-current="step" @endif>{{ $step }}</li>@endforeach
</ol>
