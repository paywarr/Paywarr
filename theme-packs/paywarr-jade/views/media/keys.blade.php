{{-- A key for each server in $servers. --}}
@php($run = fn (array $server): array => match (true) { !$server['users'] => ['inactive', __('No user yet')], $server['up'] === false => ['warning', __('Not answering')], $server['up'] === null => ['inactive', ''], default => ['success', __('Running')] })
@foreach($servers as $server)
<label class="jd-key"><input type="radio" name="jd-key" autocomplete="off" @checked($loop->first)><b>{{ $server['name'] }}<x-mark :tone="$run($server)[0]" /></b><span>{{ implode(', ', array_filter([strcasecmp($server['name'], $server['type']) ? ucfirst($server['type']) : '', Str::lcfirst($run($server)[1])])) }}</span></label>
@endforeach
