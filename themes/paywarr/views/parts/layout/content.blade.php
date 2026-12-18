@isset($premiumStep)
    <div class="pw-native-progress">
        @include('wizarr::client.shop-progress', ['step' => $premiumStep])
    </div>
@endisset
{{ $slot }}
