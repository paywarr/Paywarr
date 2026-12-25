{{-- Puts the "get started" list away for good. $url: "checklistClose" of data/media.php. --}}
<form method="post" action="{{ $url }}" class="pw-dismiss">
    @csrf
    <button type="submit">{{ \Paymenter\Extensions\Servers\Paywarr\Paywarr::t('Hide') }}</button>
</form>
