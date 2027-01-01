{{-- A page whose content is still made in PHP ($body, escaped there). --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
<style>{!! file_get_contents(base_path('extensions/Servers/Paywarr/resources/customer.css')) !!}</style>
{!! $body !!}
@endsection
