@props(['kind' => 'page'])
<div class="pw-frame sx-frame is-{{ $kind }}{{ $kind === 'auth' ? '' : ' pw-frame-page' }}">
    @if($kind === 'auth')<x-backdrop :still="2" />@endif
    @if($kind === 'account')<x-navigation.account-tabs />@endif
    <div class="sx-frame-body">{{ $slot }}</div>
</div>
