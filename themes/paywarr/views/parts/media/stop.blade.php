{{-- Stops a stream of the customer's own (My devices checks whose it is and how often). $stream: a row of "playing" (docs/media-experience.md). --}}
@if(Route::has('extensions.wizarr.devices') && $stream['id'] !== '')
<form method="post" action="{{ route('extensions.wizarr.devices') }}" class="pw-stop">
    @csrf
    <input type="hidden" name="stop" value="{{ $stream['id'] }}">
    <button type="submit" aria-label="{{ \Paymenter\Extensions\Servers\Paywarr\Paywarr::t('Stop') }}: {{ $stream['title'] }}, {{ $stream['device'] }}">{{ \Paymenter\Extensions\Servers\Paywarr\Paywarr::t('Stop') }}</button>
</form>
@endif
