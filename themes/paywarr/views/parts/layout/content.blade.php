@isset($premiumStep)
    <div class="pw-native-progress">
        @include('wizarr::client.shop-progress', ['step' => $premiumStep])
    </div>
@endisset
@php($around = (require base_path('themes/paywarr/data/around.php'))())
{!! $around[0] !!}{{ $slot }}{!! $around[1] !!}
