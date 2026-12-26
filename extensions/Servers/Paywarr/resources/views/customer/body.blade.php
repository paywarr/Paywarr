{{-- A page whose content is still made in PHP ($body, escaped there). --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
{!! $body !!}
@endsection
