{{-- A page of Paymenter's own theme inside this design: @include('parts.native', ['native' => 'auth/2fa']). --}}
{!! view()->file(base_path("themes/default/views/$native.blade.php"), \Illuminate\Support\Arr::except(get_defined_vars(), ['__env', '__data', '__path', 'native']))->render() !!}
