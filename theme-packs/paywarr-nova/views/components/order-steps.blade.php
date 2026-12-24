@props(['at'])
<ol class="nv-steps" aria-label="{{ __('Order steps') }}">
    @foreach([__('Choose'), __('Configure'), __('navigation.cart'), __('Pay')] as $step)
    <li @class(['is-done' => $loop->iteration < $at]) @if($loop->iteration === $at) aria-current="step" @endif><i aria-hidden="true">@if($loop->iteration < $at)<x-ri-check-line />@else{{ $loop->iteration }}@endif</i>{{ $step }}</li>
    @endforeach
</ol>
