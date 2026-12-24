@props(['at'])
<ol class="jd-rail jd-well" aria-label="{{ __('Order steps') }}">
    @foreach([__('Choose'), __('Configure'), __('navigation.cart'), __('Pay')] as $step)<li @if($loop->iteration === $at) aria-current="step" @endif>{{ $step }}</li>@endforeach
</ol>
