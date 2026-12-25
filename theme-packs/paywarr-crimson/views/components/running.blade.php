@props(['server'])
{{-- What the monitor knows of a server, in words; the kind of server when it is not watched. --}}
@php($up = $server['uptime'] !== null ? ', ' . __(':percent % up in 30 days', ['percent' => $server['uptime']]) : '')
{{ $server['up'] === null ? ucfirst($server['type']) : ($server['up'] ? __('Running') : __('Not responding')) . $up }}
