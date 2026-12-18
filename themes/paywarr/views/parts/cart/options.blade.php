@foreach ($item->config_options as $option)
{{ $option['option_name'] }}: {{ $option['value_name'] }}<br>
@endforeach
