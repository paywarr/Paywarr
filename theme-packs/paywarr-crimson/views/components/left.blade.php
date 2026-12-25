@props(['row'])
@php($o = 'paywarr-theme::overview.')
<span @class(['cr-warn' => $row['days'] <= 7])>{{ $row['days'] === 1 ? __($o . 'time.left_one') : __($o . 'time.left', ['count' => $row['days']]) }}</span>
